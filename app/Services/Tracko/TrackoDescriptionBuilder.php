<?php

namespace App\Services\Tracko;

use App\Models\Meeting;
use Illuminate\Support\Str;

class TrackoDescriptionBuilder
{
    public const MAX_LENGTH = 49000;

    public function build(Meeting $meeting): string
    {
        $meeting->loadMissing('division');

        $blocks = [];
        $meta = $this->metadata($meeting);

        if ($meta !== '') {
            $blocks[] = '<p>'.$meta.'</p>';
        }

        $content = $meeting->content;

        if (is_array($content) && isset($content['type'])) {
            $blocks = array_merge($blocks, $this->renderNodes($content['content'] ?? []));
        } elseif (filled($meeting->content_text)) {
            foreach (preg_split('/\R{2,}/', trim((string) $meeting->content_text)) ?: [] as $paragraph) {
                if (trim($paragraph) !== '') {
                    $blocks[] = '<p>'.nl2br(e(trim($paragraph))).'</p>';
                }
            }
        }

        $sourceUrl = route('meetings.show', $meeting);
        $blocks[] = '<p><strong>Sumber:</strong> '.e($sourceUrl).'</p>';

        return $this->truncate($blocks, $sourceUrl);
    }

    private function metadata(Meeting $meeting): string
    {
        $parts = [];

        if (filled($meeting->nomor_notulensi)) {
            $parts[] = 'Nomor: '.$meeting->nomor_notulensi;
        }

        if ($meeting->scheduled_at) {
            $parts[] = 'Tanggal: '.$meeting->scheduled_at->translatedFormat('d F Y');
        }

        if ($meeting->division?->name) {
            $parts[] = 'Divisi: '.$meeting->division->name;
        }

        if (filled($meeting->location)) {
            $parts[] = 'Lokasi: '.$meeting->location;
        }

        return implode(' · ', array_map(fn (string $part) => e($part), $parts));
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @return array<int, string>
     */
    private function renderNodes(array $nodes): array
    {
        $blocks = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $blocks = array_merge($blocks, $this->renderNode($node));
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, string>
     */
    private function renderNode(array $node): array
    {
        $content = is_array($node['content'] ?? null) ? $node['content'] : [];

        return match ($node['type'] ?? null) {
            'paragraph' => ['<p>'.$this->inline($content).'</p>'],
            'heading' => ['<p><strong>'.$this->inline($content).'</strong></p>'],
            'bulletList' => $this->listBlocks($content, false),
            'orderedList' => $this->listBlocks($content, true),
            'taskList' => $this->taskListBlocks($content),
            'blockquote' => ['<p><em>'.$this->inline($content).'</em></p>'],
            'codeBlock' => ['<p>'.nl2br(e($this->plainText($node))).'</p>'],
            'horizontalRule' => ['<p>---</p>'],
            'image' => ['<p>[Gambar: '.e((string) ($node['attrs']['alt'] ?? 'tanpa judul')).']</p>'],
            'table' => $this->tableBlocks($content),
            'text' => ['<p>'.$this->text($node).'</p>'],
            default => $this->renderNodes($content),
        };
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private function inline(array $nodes): string
    {
        $html = '';

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $html .= match ($node['type'] ?? null) {
                'text' => $this->text($node),
                'hardBreak' => '<br>',
                'mention' => $this->mention($node, '@'),
                'topicMention' => $this->mention($node, '#'),
                default => $this->inline(is_array($node['content'] ?? null) ? $node['content'] : []),
            };
        }

        return $html === '' ? '<br>' : $html;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function text(array $node): string
    {
        $text = e((string) ($node['text'] ?? ''));

        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            if (! is_array($mark)) {
                continue;
            }

            $text = match ($mark['type'] ?? null) {
                'bold' => '<strong>'.$text.'</strong>',
                'italic' => '<em>'.$text.'</em>',
                'link' => $this->linkText($mark, $text),
                default => $text,
            };
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $mark
     */
    private function linkText(array $mark, string $text): string
    {
        $href = $this->safeUrl($mark['attrs']['href'] ?? null);

        return $href === null ? $text : $text.' ('.e($href).')';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function mention(array $node, string $prefix): string
    {
        $label = trim((string) ($node['attrs']['label'] ?? ''));

        return $label === '' ? '' : e($prefix.$label);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, string>
     */
    private function listBlocks(array $items, bool $ordered): array
    {
        $blocks = [];
        $number = 1;

        foreach ($items as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'listItem') {
                continue;
            }

            $prefix = $ordered ? ($number++).'. ' : '• ';
            $blocks[] = '<p>'.$prefix.$this->inline($this->inlineContent($item)).'</p>';
        }

        return $blocks;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, string>
     */
    private function taskListBlocks(array $items): array
    {
        $blocks = [];

        foreach ($items as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'taskItem') {
                continue;
            }

            $mark = (bool) ($item['attrs']['checked'] ?? false) ? '☑' : '☐';
            $blocks[] = '<p>'.$mark.' '.$this->inline($this->inlineContent($item)).'</p>';
        }

        return $blocks;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, string>
     */
    private function tableBlocks(array $rows): array
    {
        $blocks = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ($row['type'] ?? null) !== 'tableRow') {
                continue;
            }

            $cells = [];

            foreach (is_array($row['content'] ?? null) ? $row['content'] : [] as $cell) {
                if (! is_array($cell)) {
                    continue;
                }

                $value = $this->tableCellInline($cell);
                $cells[] = ($cell['type'] ?? null) === 'tableHeader' ? '<strong>'.$value.'</strong>' : $value;
            }

            if ($cells !== []) {
                $blocks[] = '<p>'.implode(' | ', $cells).'</p>';
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function tableCellInline(array $node): string
    {
        $parts = [];

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            $type = $child['type'] ?? null;

            if ($type === 'paragraph' || $type === 'heading') {
                $content = is_array($child['content'] ?? null) ? $child['content'] : [];

                if ($content !== []) {
                    $parts[] = $type === 'heading' ? '<strong>'.$this->inline($content).'</strong>' : $this->inline($content);
                }

                continue;
            }

            if ($type === 'bulletList' || $type === 'orderedList' || $type === 'taskList') {
                $items = [];

                foreach (is_array($child['content'] ?? null) ? $child['content'] : [] as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $text = $this->tableCellInline($item);

                    if ($text === '' || $text === '<br>') {
                        continue;
                    }

                    if ($type === 'orderedList') {
                        $prefix = ($index + 1).'. ';
                    } elseif ($type === 'taskList') {
                        $prefix = ($item['attrs']['checked'] ?? false) ? '☑ ' : '☐ ';
                    } else {
                        $prefix = '• ';
                    }

                    $items[] = $prefix.$text;
                }

                if ($items !== []) {
                    $parts[] = implode('<br>', $items);
                }

                continue;
            }

            $content = is_array($child['content'] ?? null) ? $child['content'] : [];

            if ($content !== []) {
                $parts[] = $this->inline($content);
            }
        }

        $html = implode('<br>', array_filter($parts, fn (string $part) => $part !== '' && $part !== '<br>'));

        return $html === '' ? '<br>' : $html;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, mixed>
     */
    private function inlineContent(array $node): array
    {
        $inline = [];

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            $type = $child['type'] ?? null;

            if (in_array($type, ['bulletList', 'orderedList', 'taskList', 'table', 'codeBlock'], true)) {
                continue;
            }

            if ($type === 'paragraph' || $type === 'heading') {
                $inline = array_merge($inline, is_array($child['content'] ?? null) ? $child['content'] : []);

                continue;
            }

            $inline[] = $child;
        }

        return $inline;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function plainText(array $node): string
    {
        if (isset($node['text'])) {
            return (string) $node['text'];
        }

        $text = '';

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) {
                $text .= $this->plainText($child)."\n";
            }
        }

        return rtrim($text);
    }

    private function safeUrl(mixed $value): ?string
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $value : null;
    }

    /**
     * @param  array<int, string>  $blocks
     */
    private function truncate(array $blocks, string $sourceUrl): string
    {
        $notice = '<p><em>Isi notulen dipotong karena melebihi batas Tracko. Buka notulen lengkap: '.e($sourceUrl).'</em></p>';
        $limit = self::MAX_LENGTH - mb_strlen($notice);
        $html = '';

        foreach ($blocks as $block) {
            if (mb_strlen($html) + mb_strlen($block) <= $limit) {
                $html .= $block;

                continue;
            }

            $remaining = $limit - mb_strlen($html);

            if ($remaining > 100) {
                $plain = trim(html_entity_decode(strip_tags($block), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $html .= '<p>'.e(Str::limit($plain, $remaining - 20, '…')).'</p>';
            }

            return $html.$notice;
        }

        return $html;
    }
}
