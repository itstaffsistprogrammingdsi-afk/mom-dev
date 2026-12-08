<?php

namespace App\Services\Ai;

use App\Enums\ActionItemPriority;
use App\Models\ActionItem;
use App\Models\AiSummary;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\ActionItemAssignedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiSummaryApplier
{
    /**
     * Terapkan keputusan dan usulan tindak lanjut dari resume AI ke notulen.
     *
     * @return array{decisions: int, action_items: int}
     */
    public function apply(AiSummary $summary, bool $onlyIfEmpty = false, bool $notify = false, ?User $actor = null): array
    {
        $meeting = $summary->meeting;

        if (! $meeting || $meeting->isLocked()) {
            return ['decisions' => 0, 'action_items' => 0];
        }

        $content = $summary->content ?? [];
        $decisions = collect($content['keputusan'] ?? [])
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->map(fn (string $item) => trim($item))
            ->unique(fn (string $item) => $this->normalizeText($item))
            ->values();

        $actionItems = collect($content['action_items'] ?? [])
            ->filter(fn ($item) => is_array($item) && filled($item['title'] ?? null))
            ->values();

        return DB::transaction(function () use ($meeting, $decisions, $actionItems, $onlyIfEmpty, $notify, $actor, $summary) {
            $created = ['decisions' => 0, 'action_items' => 0];

            if (! $onlyIfEmpty || $meeting->decisions()->doesntExist()) {
                $created['decisions'] = $this->applyDecisions($meeting, $decisions);
            }

            if (! $onlyIfEmpty || $meeting->actionItems()->doesntExist()) {
                $created['action_items'] = $this->applyActionItems(
                    $meeting,
                    $actionItems,
                    $notify,
                    $actor?->id ?? $summary->generated_by,
                    $actor,
                );
            }

            return $created;
        });
    }

    /**
     * @param  Collection<int, string>  $decisions
     */
    private function applyDecisions(Meeting $meeting, $decisions): int
    {
        $existing = $meeting->decisions()
            ->pluck('content')
            ->map(fn (string $content) => $this->normalizeText($content))
            ->all();

        $created = 0;
        $decidedAt = $meeting->scheduled_at?->toDateString();

        foreach ($decisions as $content) {
            $content = Str::limit($content, 1000, '');

            if ($content === '' || in_array($this->normalizeText($content), $existing, true)) {
                continue;
            }

            $meeting->decisions()->create([
                'content' => $content,
                'decided_at' => $decidedAt,
            ]);

            $existing[] = $this->normalizeText($content);
            $created++;
        }

        return $created;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $suggestions
     */
    private function applyActionItems(Meeting $meeting, $suggestions, bool $notify, ?int $createdBy, ?User $actor): int
    {
        $existing = $meeting->actionItems()
            ->pluck('title')
            ->map(fn (?string $title) => $this->normalizeText((string) $title))
            ->all();

        $created = 0;

        foreach ($suggestions as $suggestion) {
            $title = Str::limit(trim((string) ($suggestion['title'] ?? '')), 255, '');

            if ($title === '' || in_array($this->normalizeText($title), $existing, true)) {
                continue;
            }

            $pic = $this->resolvePic($meeting, $suggestion['pic_name'] ?? null);
            $division = $this->resolveDivision($suggestion['division_name'] ?? null);

            $item = ActionItem::create([
                'meeting_id' => $meeting->id,
                'created_by' => $createdBy,
                'title' => $title,
                'description' => filled($suggestion['description'] ?? null)
                    ? Str::limit((string) $suggestion['description'], 2000, '')
                    : null,
                'pic_id' => $pic?->id,
                'pic_name' => $pic?->name ?? $this->cleanName($suggestion['pic_name'] ?? null),
                'division_id' => $division?->id,
                'due_date' => $this->parseDueDate($suggestion['due_date'] ?? null),
                'status' => 'new',
                'priority' => $this->resolvePriority($suggestion['priority'] ?? null),
                'source' => 'ai',
                'ai_confirmed' => ! $notify,
            ]);

            if ($notify && $pic && $pic->id !== $actor?->id) {
                $pic->notify(new ActionItemAssignedNotification($item));
            }

            $existing[] = $this->normalizeText($title);
            $created++;
        }

        return $created;
    }

    private function resolvePic(Meeting $meeting, mixed $value): ?User
    {
        $name = $this->cleanName($value);

        if ($name === '') {
            return null;
        }

        $query = User::query()->where('is_active', true);

        $candidates = (clone $query)
            ->where(function ($query) use ($name) {
                $query->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->orWhereRaw('LOWER(email) = ?', [mb_strtolower($name)]);
            })
            ->limit(5)
            ->get();

        if ($candidates->isEmpty()) {
            $candidates = $query
                ->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($name).'%'])
                ->limit(5)
                ->get();
        }

        return $candidates
            ->filter(fn (User $user) => Meeting::query()->visibleTo($user)->whereKey($meeting->id)->exists())
            ->sortBy(fn (User $user) => mb_strlen($user->name))
            ->first();
    }

    private function resolveDivision(mixed $value): ?Division
    {
        $name = $this->cleanName($value);

        if ($name === '') {
            return null;
        }

        $division = Division::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        return $division ?? Division::query()
            ->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($name).'%'])
            ->orderByRaw('LENGTH(name)')
            ->first();
    }

    private function resolvePriority(mixed $value): ActionItemPriority
    {
        $normalized = mb_strtolower(trim((string) $value));

        return match (true) {
            str_contains($normalized, 'high'),
            str_contains($normalized, 'urgent'),
            str_contains($normalized, 'mendesak'),
            str_contains($normalized, 'tinggi') => ActionItemPriority::Urgent,
            str_contains($normalized, 'low'),
            str_contains($normalized, 'rendah') => ActionItemPriority::Low,
            default => ActionItemPriority::Medium,
        };
    }

    private function parseDueDate(mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || in_array(mb_strtolower($value), ['null', '-', 'n/a', 'belum ditentukan'], true)) {
            return null;
        }

        $months = [
            'januari' => 1,
            'februari' => 2,
            'maret' => 3,
            'april' => 4,
            'mei' => 5,
            'juni' => 6,
            'juli' => 7,
            'agustus' => 8,
            'september' => 9,
            'oktober' => 10,
            'november' => 11,
            'desember' => 12,
        ];

        if (preg_match('/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/u', $value, $matches)) {
            $month = $months[mb_strtolower($matches[2])] ?? null;

            if ($month !== null) {
                return Carbon::createFromDate((int) $matches[3], $month, (int) $matches[1])->toDateString();
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function cleanName(mixed $value): string
    {
        $name = trim((string) $value);

        if ($name === '') {
            return '';
        }

        $name = preg_split('/[,;]/', $name)[0] ?? $name;
        $name = preg_replace('/^@+/', '', trim($name)) ?? $name;
        $name = preg_replace('/\s*\([^)]*\)\s*$/', '', $name) ?? $name;

        return trim($name);
    }

    private function normalizeText(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? $value));
    }
}
