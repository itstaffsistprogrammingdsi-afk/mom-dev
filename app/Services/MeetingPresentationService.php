<?php

namespace App\Services;

use App\Enums\MeetingStatus;
use App\Models\Decision;
use App\Models\Meeting;
use App\Services\Exports\TiptapHtmlRenderer;
use Illuminate\Support\Collection;

class MeetingPresentationService
{
    public function __construct(private readonly TiptapHtmlRenderer $renderer) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(Meeting $meeting): array
    {
        $meeting->loadMissing([
            'division:id,name',
            'businessLocation:id,name,type',
            'decisions.topic:id,name',
            'actionItems.pic:id,name',
            'summaries' => fn ($query) => $query
                ->with('editor:id,name')
                ->where('generation_status', 'completed')
                ->latest('version')
                ->limit(1),
        ]);

        $base = [
            'revision' => (int) $meeting->content_revision,
            'updated_at' => $meeting->content_updated_at?->toIso8601String(),
            'title' => $meeting->title,
            'encrypted' => $meeting->isE2eEncrypted(),
            'meta' => [
                'number' => $meeting->nomor_notulensi,
                'date' => $meeting->scheduled_at?->toIso8601String(),
                'division' => $meeting->division?->name,
                'location' => $meeting->businessLocation?->name ?? $meeting->location,
                'status' => $meeting->status?->value,
                'confidentiality' => $meeting->confidentiality?->value,
            ],
            'slides' => [],
        ];

        if ($meeting->isE2eEncrypted()) {
            return $base;
        }

        $slides = [];
        $slides[] = [
            'id' => 'title',
            'type' => 'title',
            'title' => $meeting->title,
            'subtitle' => collect([
                $meeting->division?->name,
                $meeting->businessLocation?->name ?? $meeting->location,
            ])->filter()->implode(' · '),
            'meta' => [
                'number' => $meeting->nomor_notulensi,
                'date' => $meeting->scheduled_at?->toIso8601String(),
            ],
        ];

        $agendaLines = collect(preg_split('/\r?\n/', (string) $meeting->agenda) ?: [])
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        if ($agendaLines !== []) {
            $slides[] = [
                'id' => 'agenda',
                'type' => 'list',
                'title' => 'Agenda',
                'items' => array_map(fn (string $line) => ['text' => $line], $agendaLines),
            ];
        }

        foreach ($this->contentSlides($meeting->content) as $slide) {
            $slides[] = $slide;
        }

        if ($meeting->decisions->isNotEmpty()) {
            $slides[] = [
                'id' => 'decisions',
                'type' => 'list',
                'title' => 'Keputusan',
                'items' => $meeting->decisions->map(fn (Decision $decision) => [
                    'text' => $decision->content,
                    'meta' => $decision->topic?->name,
                ])->values()->all(),
            ];
        }

        if ($meeting->actionItems->isNotEmpty()) {
            $slides[] = [
                'id' => 'action-items',
                'type' => 'actions',
                'title' => 'Tindak Lanjut',
                'items' => $meeting->actionItems->map(fn ($item) => [
                    'title' => $item->title,
                    'pic' => $item->pic?->name ?? $item->pic_name,
                    'division' => $item->division?->name,
                    'due_date' => $item->due_date?->format('Y-m-d'),
                    'status' => $item->status?->value ?? (string) $item->status,
                    'priority' => $item->priority?->value ?? (string) $item->priority,
                ])->values()->all(),
            ];
        }

        $summary = $meeting->summaries->first();

        if ($summary && is_array($summary->content)) {
            $slides[] = [
                'id' => 'ai-summary-'.$summary->id,
                'type' => 'summary',
                'title' => 'Resume AI',
                'summary' => (string) ($summary->content['ringkasan'] ?? ''),
                'points' => array_values($summary->content['poin'] ?? []),
                'decisions' => array_values($summary->content['keputusan'] ?? []),
                'edited' => (bool) $summary->is_manually_edited,
            ];
        }

        $base['slides'] = $slides;

        return $base;
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array<int, array<string, mixed>>
     */
    private function contentSlides(?array $content): array
    {
        if (! $content) {
            return [];
        }

        $blocks = $content['content'] ?? [];

        if (! is_array($blocks)) {
            return [];
        }

        $table = collect($blocks)->firstWhere('type', 'table');

        if (is_array($table) && count($table['content'] ?? []) > 1) {
            return $this->tableRowSlides($table);
        }

        return $this->documentSectionSlides($blocks);
    }

    /**
     * @param  array<string, mixed>  $table
     * @return array<int, array<string, mixed>>
     */
    private function tableRowSlides(array $table): array
    {
        $rows = array_values(array_filter($table['content'] ?? [], fn ($row) => is_array($row) && ($row['type'] ?? null) === 'tableRow'));

        if ($rows === []) {
            return [];
        }

        $headers = collect($rows[0]['content'] ?? [])
            ->map(fn ($cell) => is_array($cell) ? $this->nodeText($cell) : '')
            ->all();

        $slides = [];

        foreach (array_slice($rows, 1) as $rowIndex => $row) {
            $cells = $row['content'] ?? [];
            $columns = [];

            foreach ($cells as $cellIndex => $cell) {
                if (! is_array($cell)) {
                    continue;
                }

                $value = $this->nodeText($cell);
                $header = trim((string) ($headers[$cellIndex] ?? ''));

                if ($value === '' && $header === '') {
                    continue;
                }

                $columns[] = [
                    'header' => $header !== '' ? $header : 'Kolom '.($cellIndex + 1),
                    'value' => $value,
                ];
            }

            $hasValue = collect($columns)->contains(fn (array $column) => $column['value'] !== '');

            if (! $hasValue) {
                continue;
            }

            $firstValue = collect($columns)->pluck('value')->first(fn (string $value) => $value !== '');
            $id = $row['attrs']['blockId'] ?? ('row-'.$rowIndex);

            $slides[] = [
                'id' => 'row-'.$id,
                'type' => 'columns',
                'title' => mb_strimwidth((string) $firstValue, 0, 90, '…'),
                'columns' => $columns,
            ];
        }

        return $slides;
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @return array<int, array<string, mixed>>
     */
    private function documentSectionSlides(array $blocks): array
    {
        $slides = [];
        $currentTitle = 'Ringkasan';
        $currentId = 'section-0';
        $currentBlocks = [];
        $sectionIndex = 0;

        $flush = function () use (&$slides, &$currentTitle, &$currentId, &$currentBlocks) {
            if ($currentBlocks === []) {
                return;
            }

            $html = $this->renderer->render(['type' => 'doc', 'content' => $currentBlocks]);
            $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($text !== '') {
                $slides[] = [
                    'id' => $currentId,
                    'type' => 'content',
                    'title' => $currentTitle !== '' ? $currentTitle : 'Ringkasan',
                    'html' => $html,
                ];
            }

            $currentBlocks = [];
        };

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = $block['type'] ?? null;
            $isHeading = $type === 'heading' && (int) ($block['attrs']['level'] ?? 2) <= 2;

            if ($isHeading) {
                $flush();
                $sectionIndex++;
                $currentTitle = $this->nodeText($block) ?: 'Bagian '.$sectionIndex;
                $currentId = 'section-'.($block['attrs']['blockId'] ?? $sectionIndex);
                continue;
            }

            if ($type === 'table') {
                $flush();

                foreach ($this->tableRowSlides($block) as $slide) {
                    $slides[] = $slide;
                }

                $currentTitle = 'Ringkasan';
                $currentId = 'section-'.$sectionIndex;
                continue;
            }

            $currentBlocks[] = $block;
        }

        $flush();

        return $slides;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function nodeText(array $node): string
    {
        $type = $node['type'] ?? null;

        if ($type === 'text') {
            return (string) ($node['text'] ?? '');
        }

        if ($type === 'hardBreak') {
            return "\n";
        }

        if (in_array($type, ['mention', 'topicMention'], true)) {
            return (string) ($node['attrs']['label'] ?? '');
        }

        $parts = [];

        foreach ($node['content'] ?? [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            $childType = $child['type'] ?? null;
            $text = $this->nodeText($child);

            if (in_array($childType, ['paragraph', 'listItem', 'taskItem'], true)) {
                $parts[] = $text."\n";
            } elseif (in_array($childType, ['bulletList', 'orderedList', 'taskList'], true)) {
                $parts[] = $text;
            } else {
                $parts[] = $text;
            }
        }

        $text = implode($type === 'paragraph' ? '' : ' ', $parts);

        if (in_array($type, ['paragraph', 'tableCell', 'tableHeader'], true)) {
            $text = trim(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);
        }

        return trim($text);
    }
}
