<?php

namespace App\Services\Ai;

use App\Enums\AiSummaryStatus;
use App\Models\AiSummary;
use App\Models\AiSummaryRevision;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MeetingTimelineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiSummaryEditingService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MeetingTimelineService $timeline,
    ) {}

    /**
     * @param  array<string, mixed>  $content
     */
    public function update(AiSummary $summary, array $content, User $editor): AiSummary
    {
        $current = $summary->content ?? [];
        $original = $summary->original_content ?? $current;

        $next = [
            ...$current,
            'ringkasan' => $content['ringkasan'] ?? ($current['ringkasan'] ?? ''),
            'poin' => array_values($content['poin'] ?? ($current['poin'] ?? [])),
            'keputusan' => array_values($content['keputusan'] ?? ($current['keputusan'] ?? [])),
        ];

        if (array_key_exists('action_items', $content)) {
            $next['action_items'] = array_values($content['action_items']);
        }

        if ($next == $current) {
            return $summary;
        }

        return DB::transaction(function () use ($summary, $next, $original, $editor, $current) {
            $locked = AiSummary::query()->lockForUpdate()->findOrFail($summary->id);

            if ($locked->revisions()->doesntExist()) {
                $locked->revisions()->create([
                    'version' => 1,
                    'content' => $original,
                    'source' => 'ai',
                    'edited_by' => null,
                ]);
            }

            $nextVersion = ((int) $locked->revisions()->max('version')) + 1;

            $locked->revisions()->create([
                'version' => $nextVersion,
                'content' => $next,
                'source' => 'manual',
                'edited_by' => $editor->id,
            ]);

            $locked->update([
                'content' => $next,
                'original_content' => $original,
                'is_manually_edited' => true,
                'edited_by' => $editor->id,
                'edited_at' => now(),
                'status' => AiSummaryStatus::Draft,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            $this->audit->log(
                'ai_summary.updated',
                $locked,
                'Menyunting resume AI secara manual',
                [
                    'summary_id' => $locked->id,
                    'version' => $locked->version,
                    'revision' => $nextVersion,
                    'edited_by' => $editor->id,
                ],
                $locked->meeting_id,
            );

            if ($locked->meeting) {
                $this->timeline->log(
                    $locked->meeting,
                    'ai.edited',
                    $editor,
                    $locked,
                    "Resume AI versi {$locked->version} disunting manual.",
                    [
                        'summary_id' => $locked->id,
                        'version' => $locked->version,
                        'revision' => $nextVersion,
                        'edited_by' => $editor->name,
                        'edited_at' => $locked->edited_at?->toIso8601String(),
                    ],
                );
            }

            return $locked->fresh(['editor:id,name']);
        });
    }

    public function revertToOriginal(AiSummary $summary, User $editor): AiSummary
    {
        $original = $summary->original_content;

        if (! is_array($original)) {
            throw ValidationException::withMessages(['content' => 'Versi AI asli tidak tersedia untuk resume ini.']);
        }

        $current = $summary->content ?? [];

        if ($current == $original && ! $summary->is_manually_edited) {
            return $summary;
        }

        return DB::transaction(function () use ($summary, $original, $editor) {
            $locked = AiSummary::query()->lockForUpdate()->findOrFail($summary->id);

            if ($locked->revisions()->doesntExist()) {
                $locked->revisions()->create([
                    'version' => 1,
                    'content' => $original,
                    'source' => 'ai',
                    'edited_by' => null,
                ]);
            }

            $nextVersion = ((int) $locked->revisions()->max('version')) + 1;

            $locked->revisions()->create([
                'version' => $nextVersion,
                'content' => $original,
                'source' => 'revert',
                'edited_by' => $editor->id,
            ]);

            $locked->update([
                'content' => $original,
                'is_manually_edited' => false,
                'edited_by' => $editor->id,
                'edited_at' => now(),
                'status' => AiSummaryStatus::Draft,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            $this->audit->log(
                'ai_summary.reverted',
                $locked,
                'Mengembalikan resume AI ke versi AI asli',
                [
                    'summary_id' => $locked->id,
                    'version' => $locked->version,
                    'revision' => $nextVersion,
                    'reverted_by' => $editor->id,
                ],
                $locked->meeting_id,
            );

            if ($locked->meeting) {
                $this->timeline->log(
                    $locked->meeting,
                    'ai.reverted',
                    $editor,
                    $locked,
                    "Resume AI versi {$locked->version} dikembalikan ke versi AI asli.",
                    [
                        'summary_id' => $locked->id,
                        'version' => $locked->version,
                        'revision' => $nextVersion,
                        'reverted_by' => $editor->name,
                    ],
                );
            }

            return $locked->fresh(['editor:id,name']);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function revisions(AiSummary $summary): array
    {
        return $summary->revisions()
            ->with('editor:id,name')
            ->reorder()
            ->orderByDesc('version')
            ->get()
            ->map(fn (AiSummaryRevision $revision) => [
                'id' => $revision->id,
                'version' => $revision->version,
                'source' => $revision->source,
                'content' => $revision->content ?? [],
                'editor' => $revision->editor ? ['id' => $revision->editor->id, 'name' => $revision->editor->name] : null,
                'created_at' => $revision->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
