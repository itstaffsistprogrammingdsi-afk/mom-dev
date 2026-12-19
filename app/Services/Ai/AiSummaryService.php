<?php

namespace App\Services\Ai;

use App\Enums\AiSummaryStatus;
use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\AiSummary;
use App\Models\Division;
use App\Models\Meeting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiSummaryService
{
    public function __construct(private readonly AiSummaryApplier $applier) {}

    public function generate(AiSummary $summary, string $tier = 'auto'): AiSummary
    {
        $meeting = $summary->meeting;
        $user = $summary->generator;

        if (! $meeting || ! $user || ! Meeting::query()->visibleTo($user)->whereKey($meeting->id)->exists()) {
            throw new AiException('Pengguna tidak berhak memproses notulen ini.');
        }

        if ($meeting->isE2eEncrypted()) {
            throw new AiException('AI tidak tersedia untuk dokumen terenkripsi.');
        }

        if ($meeting->confidentiality === Confidentiality::Secret && ! config('ai.allow_secret')) {
            throw new AiException('AI dinonaktifkan untuk notulen rahasia.');
        }

        $summary->update([
            'generation_status' => 'processing',
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $model = $this->model($tier);
            $payload = $this->payload($meeting);
            $contentText = (string) ($payload['content_text'] ?? '');
            $contentHash = hash('sha256', $contentText);
            $promptHash = hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE));
            $cacheKey = 'ai-summary:'.hash('sha256', $tier.'|'.$model.'|'.$promptHash);
            $raw = config('ai.driver') === 'mock' ? null : Cache::get($cacheKey);

            if (! is_array($raw)) {
                $raw = $this->client($tier)->summarizeMeeting($payload);

                if (config('ai.driver') !== 'mock') {
                    Cache::put($cacheKey, $raw, now()->addHours(6));
                }
            }

            $content = $this->normalize($raw);

            $summary->update([
                'content' => $content,
                'original_content' => $content,
                'is_manually_edited' => false,
                'edited_by' => null,
                'edited_at' => null,
                'sources' => [['meeting_id' => $meeting->id, 'title' => $meeting->title, 'url' => route('meetings.show', $meeting->id)]],
                'usage' => [
                    'content_hash' => $contentHash,
                    'prompt_hash' => $promptHash,
                    'input_chars' => mb_strlen($contentText),
                    'estimated_input_tokens' => (int) ceil(mb_strlen($contentText) / 4),
                    'tier' => $tier,
                ],
                'model' => config('ai.driver') === 'mock' ? 'mock' : $model,
                'status' => AiSummaryStatus::Draft,
                'generation_status' => 'completed',
                'error_message' => null,
                'completed_at' => now(),
            ]);

            $summary->revisions()->create([
                'version' => ((int) $summary->revisions()->max('version')) + 1,
                'content' => $content,
                'source' => 'ai',
                'edited_by' => null,
            ]);

            if (config('ai.auto_apply', true) && $meeting->status === MeetingStatus::Draft) {
                try {
                    $applied = $this->applier->apply($summary, onlyIfEmpty: true);

                    $summary->update([
                        'usage' => [
                            ...($summary->usage ?? []),
                            'auto_applied' => $applied,
                        ],
                    ]);
                } catch (\Throwable $applyException) {
                    Log::warning('Gagal mengisi keputusan/tindak lanjut otomatis dari resume AI', [
                        'summary_id' => $summary->id,
                        'meeting_id' => $summary->meeting_id,
                        'error' => $applyException->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $exception) {
            $summary->update([
                'generation_status' => 'failed',
                'error_message' => Str::limit($exception->getMessage(), 1000),
                'completed_at' => now(),
            ]);

            throw $exception;
        }

        return $summary->fresh();
    }

    private function client(string $tier): AiClient
    {
        if (config('ai.driver') === 'mock' || blank(config('ai.api_key'))) {
            return new MockAiClient;
        }

        return new OpenAiCompatibleClient(
            (string) config('ai.base_url'),
            config('ai.api_key'),
            $this->model($tier),
            (int) config('ai.timeout'),
            (int) config('ai.max_tokens'),
        );
    }

    private function model(string $tier): string
    {
        $model = config("ai.models.$tier");

        return (string) ($model ?: config('ai.model'));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Meeting $meeting): array
    {
        $meeting->loadMissing(['participants.user:id,name', 'tags', 'division:id,name']);

        $divisions = Division::query()
            ->orderBy('name')
            ->limit(100)
            ->pluck('name')
            ->values()
            ->all();

        return [
            'title' => $meeting->title,
            'meeting_type' => $meeting->meeting_type?->value,
            'scheduled_at' => $meeting->scheduled_at?->toIso8601String(),
            'today' => now()->toDateString(),
            'division' => $meeting->division?->name,
            'divisions' => $divisions,
            'agenda' => $meeting->agenda,
            'content_text' => Str::limit((string) $meeting->content_text, (int) config('ai.max_input_chars', 12000), ''),
            'content_table' => $this->contentTable($meeting->content),
            'participants' => $meeting->participants->map(fn ($participant) => $participant->user?->name ?? $participant->name)->filter()->values()->all(),
            'tags' => $meeting->tags->map(fn ($tag) => ['type' => $tag->type, 'name' => $tag->target_name])->values()->all(),
        ];
    }

    /**
     * Ubah tabel notulen menjadi baris terstruktur agar AI memahami kolom
     * PIC, deadline, prioritas, dan action plan tanpa menebak dari teks bebas.
     *
     * @return array<int, array<string, string>>
     */
    private function contentTable(?array $content): array
    {
        if (! is_array($content)) {
            return [];
        }

        $table = collect($content['content'] ?? [])->firstWhere('type', 'table');

        if (! is_array($table)) {
            return [];
        }

        $rows = $table['content'] ?? [];
        $headerRow = $rows[0]['content'] ?? [];
        $headers = collect($headerRow)
            ->map(fn (array $cell) => $this->cellText($cell, true))
            ->map(fn (string $header) => trim($header))
            ->all();

        if (collect($headers)->filter()->isEmpty()) {
            return [];
        }

        $result = [];

        foreach (array_slice($rows, 1) as $row) {
            $cells = $row['content'] ?? [];
            $values = collect($cells)
                ->map(fn (array $cell) => $this->cellText($cell))
                ->all();

            $entry = [];

            foreach ($headers as $index => $header) {
                if ($header === '') {
                    continue;
                }

                $value = trim((string) ($values[$index] ?? ''));

                if ($value !== '') {
                    $entry[Str::limit($header, 80, '')] = Str::limit($value, 1000, '');
                }
            }

            if ($entry !== []) {
                $result[] = $entry;
            }

            if (count($result) >= 30) {
                break;
            }
        }

        return $result;
    }

    private function cellText(array $cell, bool $firstParagraphOnly = false): string
    {
        $blocks = $cell['content'] ?? [];

        if ($firstParagraphOnly) {
            $blocks = array_slice($blocks, 0, 1);
        }

        return collect($blocks)
            ->map(fn ($block) => $this->blockText($block))
            ->filter(fn (string $line) => trim($line) !== '')
            ->implode("\n");
    }

    private function blockText(mixed $node): string
    {
        if (! is_array($node)) {
            return '';
        }

        $type = $node['type'] ?? null;

        if (isset($node['text']) && is_string($node['text'])) {
            return $node['text'];
        }

        if ($type === 'hardBreak') {
            return "\n";
        }

        if (in_array($type, ['mention', 'topicMention'], true)) {
            $label = trim((string) ($node['attrs']['label'] ?? ''));

            if ($label === '') {
                return '';
            }

            return ($type === 'topicMention' || ($node['attrs']['type'] ?? null) === 'topic' ? '#' : '@').$label;
        }

        if (in_array($type, ['bulletList', 'orderedList', 'taskList'], true)) {
            return collect($node['content'] ?? [])
                ->values()
                ->map(function ($item, int $index) use ($type) {
                    if (! is_array($item)) {
                        return '';
                    }

                    $text = trim($this->blockText($item));

                    if ($text === '') {
                        return '';
                    }

                    if ($type === 'orderedList') {
                        $prefix = ($index + 1).'. ';
                    } elseif ($type === 'taskList') {
                        $prefix = ($item['attrs']['checked'] ?? false) ? '☑ ' : '☐ ';
                    } else {
                        $prefix = '• ';
                    }

                    return $prefix.$text;
                })
                ->filter(fn (string $line) => $line !== '')
                ->implode("\n");
        }

        $separator = in_array($type, ['paragraph', 'heading', 'codeBlock'], true) ? '' : "\n";

        return collect($node['content'] ?? [])
            ->map(fn ($child) => $this->blockText($child))
            ->filter(fn (string $line) => $line !== '')
            ->implode($separator);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalize(array $raw): array
    {
        $this->assertValid($raw);

        $points = Arr::get($raw, 'poin') ?? Arr::get($raw, 'poin_penting') ?? [];
        $decisions = Arr::get($raw, 'keputusan') ?? [];
        $actions = Arr::get($raw, 'action_items') ?? Arr::get($raw, 'usulan_action_item') ?? [];

        return [
            'ringkasan' => (string) (Arr::get($raw, 'ringkasan') ?? ''),
            'poin' => array_values(array_filter((array) $points, 'is_string')),
            'keputusan' => array_values(array_filter((array) $decisions, 'is_string')),
            'action_items' => collect((array) $actions)
                ->filter(fn ($item) => is_array($item) && filled($item['title'] ?? null))
                ->map(fn (array $item) => [
                    'title' => (string) $item['title'],
                    'description' => $item['description'] ?? null,
                    'pic_name' => $item['pic_name'] ?? null,
                    'division_name' => $item['division_name'] ?? null,
                    'due_date' => $item['due_date'] ?? null,
                ])
                ->values()
                ->all(),
            'saran_tag' => (array) (Arr::get($raw, 'saran_tag') ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function assertValid(array $raw): void
    {
        if (isset($raw['ringkasan']) && ! is_string($raw['ringkasan'])) {
            throw new AiException('Respons AI tidak valid: ringkasan bukan teks.');
        }

        foreach (['poin', 'poin_penting', 'keputusan'] as $key) {
            if (! isset($raw[$key])) {
                continue;
            }

            if (! is_array($raw[$key])) {
                throw new AiException('Respons AI tidak valid: '.$key.' bukan array.');
            }

            foreach ($raw[$key] as $item) {
                if (! is_string($item)) {
                    throw new AiException('Respons AI tidak valid: '.$key.' berisi item bukan teks.');
                }
            }
        }

        if (isset($raw['action_items']) && ! is_array($raw['action_items'])) {
            throw new AiException('Respons AI tidak valid: action_items bukan array.');
        }

        foreach ((array) ($raw['action_items'] ?? []) as $item) {
            if (! is_array($item)) {
                throw new AiException('Respons AI tidak valid: action item bukan objek.');
            }

            if (isset($item['title']) && ! is_string($item['title'])) {
                throw new AiException('Respons AI tidak valid: judul action item bukan teks.');
            }
        }

        if (blank($raw['ringkasan'] ?? null)
            && empty($raw['poin'])
            && empty($raw['poin_penting'])
            && empty($raw['keputusan'])
            && empty($raw['action_items'])) {
            throw new AiException('Respons AI tidak memuat ringkasan, poin, keputusan, atau action item.');
        }
    }
}
