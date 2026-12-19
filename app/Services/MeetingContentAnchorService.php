<?php

namespace App\Services;

use App\Models\Meeting;
use Illuminate\Support\Str;

class MeetingContentAnchorService
{
    public function ensureMeeting(Meeting $meeting): void
    {
        if ($meeting->isE2eEncrypted() || ! is_array($meeting->content)) {
            return;
        }

        $normalized = $this->ensure($meeting->content);

        if ($normalized !== $meeting->content) {
            $meeting->forceFill(['content' => $normalized])->saveQuietly();
        }
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array<string, mixed>
     */
    public function ensure(?array $content): array
    {
        if (! $content) {
            return [];
        }

        return $this->walkEnsure($content, false);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function walkEnsure(array $node, bool $insideTable): array
    {
        $type = $node['type'] ?? null;
        $isTable = $type === 'table';
        $isRow = $type === 'tableRow';
        $needsId = $isRow || (! $insideTable && in_array($type, ['paragraph', 'heading'], true));

        if ($needsId) {
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $id = $attrs['blockId'] ?? null;

            if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{6,80}$/', $id)) {
                $attrs['blockId'] = (string) Str::uuid();
            }

            $node['attrs'] = $attrs;
        }

        if (isset($node['content']) && is_array($node['content'])) {
            $childInsideTable = $insideTable || $isTable;
            $node['content'] = array_map(
                fn ($child) => is_array($child) ? $this->walkEnsure($child, $childInsideTable) : $child,
                $node['content'],
            );
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array<string, array{type: string, id: string, label: string}>
     */
    public function anchors(?array $content): array
    {
        $anchors = [];

        if (! $content) {
            return $anchors;
        }

        $this->walkAnchors($content, false, $anchors);

        return $anchors;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, array{type: string, id: string, label: string}>  $anchors
     */
    private function walkAnchors(array $node, bool $insideTable, array &$anchors): void
    {
        $type = $node['type'] ?? null;

        if ($type === 'table') {
            $rowIndex = 0;

            foreach ($node['content'] ?? [] as $row) {
                if (! is_array($row) || ($row['type'] ?? null) !== 'tableRow') {
                    continue;
                }

                if ($rowIndex > 0) {
                    $id = $row['attrs']['blockId'] ?? null;

                    if (is_string($id) && $id !== '') {
                        $cellLabels = [];

                        foreach ($row['content'] ?? [] as $cell) {
                            if (! is_array($cell)) {
                                continue;
                            }

                            $text = trim($this->nodeText($cell));

                            if ($text !== '') {
                                $cellLabels[] = $text;
                            }
                        }

                        $anchors["sheet_row:{$id}"] = [
                            'type' => 'sheet_row',
                            'id' => $id,
                            'label' => Str::limit(implode(' · ', $cellLabels), 500, ''),
                        ];
                    }
                }

                $rowIndex++;
            }

            return;
        }

        if (! $insideTable && in_array($type, ['paragraph', 'heading'], true)) {
            $id = $node['attrs']['blockId'] ?? null;

            if (is_string($id) && $id !== '') {
                $anchors["doc_block:{$id}"] = [
                    'type' => 'doc_block',
                    'id' => $id,
                    'label' => Str::limit(trim($this->nodeText($node)), 500, ''),
                ];
            }
        }

        foreach ($node['content'] ?? [] as $child) {
            if (is_array($child)) {
                $this->walkAnchors($child, $insideTable, $anchors);
            }
        }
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
            return ' ';
        }

        if (in_array($type, ['mention', 'topicMention'], true)) {
            return (string) ($node['attrs']['label'] ?? '');
        }

        $parts = [];

        foreach ($node['content'] ?? [] as $child) {
            if (is_array($child)) {
                $parts[] = $this->nodeText($child);
            }
        }

        return trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)) ?? '');
    }
}
