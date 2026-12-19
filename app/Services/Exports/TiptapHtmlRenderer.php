<?php

namespace App\Services\Exports;

class TiptapHtmlRenderer
{
    private bool $forWord = false;

    /**
     * @param  array<string, mixed>|null  $document
     */
    public function render(?array $document, bool $forWord = false): string
    {
        $this->forWord = $forWord;

        if (! $document) {
            return '';
        }

        return $this->node($document);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function node(array $node): string
    {
        $type = $node['type'] ?? null;
        $content = $type === 'table' ? '' : $this->children($node['content'] ?? []);

        return match ($type) {
            'doc' => $content,
            'paragraph' => $this->paragraph($node, $content),
            'heading' => $this->heading($node, $content),
            'text' => $this->text($node),
            'hardBreak' => '<br />',
            'horizontalRule' => '<hr />',
            'bulletList' => '<ul>'.$content.'</ul>',
            'orderedList' => '<ol>'.$content.'</ol>',
            'listItem' => '<li>'.$this->stripParagraphWrapper($content).'</li>',
            'taskList' => '<ul class="task-list">'.$content.'</ul>',
            'taskItem' => $this->taskItem($node, $content),
            'blockquote' => '<blockquote>'.$content.'</blockquote>',
            'codeBlock' => '<pre><code>'.e($this->plainText($node)).'</code></pre>',
            'table' => $this->table($node),
            'tableRow' => $this->tableRow($node, $content),
            'tableHeader' => $this->tableHeader($node),
            'tableCell' => '<td>'.$content.'</td>',
            'mention' => $this->mention($node),
            'topicMention' => $this->mention($node, '#'),
            'image' => $this->image($node),
            default => $content,
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     */
    private function children(array $nodes): string
    {
        $html = '';

        foreach ($nodes as $node) {
            if (is_array($node)) {
                $html .= $this->node($node);
            }
        }

        return $html;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function paragraph(array $node, string $content): string
    {
        $align = $node['attrs']['textAlign'] ?? null;
        $style = in_array($align, ['left', 'center', 'right', 'justify'], true) ? ' style="text-align:'.$align.'"' : '';

        return '<p'.$this->blockIdAttr($node).$style.'>'.($content === '' ? '&nbsp;' : $content).'</p>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function heading(array $node, string $content): string
    {
        $level = min(6, max(1, (int) ($node['attrs']['level'] ?? 2)));
        $align = $node['attrs']['textAlign'] ?? null;
        $style = in_array($align, ['left', 'center', 'right', 'justify'], true) ? ' style="text-align:'.$align.'"' : '';

        return "<h{$level}{$this->blockIdAttr($node)}{$style}>{$content}</h{$level}>";
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function tableRow(array $node, string $content): string
    {
        return '<tr'.$this->blockIdAttr($node).'>'.$content.'</tr>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function blockIdAttr(array $node): string
    {
        $id = $node['attrs']['blockId'] ?? null;

        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{6,80}$/', $id)) {
            return '';
        }

        return ' data-block-id="'.e($id).'"';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function text(array $node): string
    {
        $text = e((string) ($node['text'] ?? ''));

        foreach ($node['marks'] ?? [] as $mark) {
            if (! is_array($mark)) {
                continue;
            }

            $text = match ($mark['type'] ?? null) {
                'bold' => '<strong>'.$text.'</strong>',
                'italic' => '<em>'.$text.'</em>',
                'underline' => '<u>'.$text.'</u>',
                'strike' => '<s>'.$text.'</s>',
                'code' => '<code>'.$text.'</code>',
                'highlight' => '<mark>'.$text.'</mark>',
                'link' => $this->link($mark, $text),
                default => $text,
            };
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $mark
     */
    private function link(array $mark, string $text): string
    {
        $href = $this->safeUrl($mark['attrs']['href'] ?? null);

        if (! $href) {
            return $text;
        }

        return '<a href="'.e($href).'">'.$text.'</a>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function taskItem(array $node, string $content): string
    {
        $checked = (bool) ($node['attrs']['checked'] ?? false);
        $mark = $checked ? '☑' : '☐';

        return '<li class="task-item"><span class="task-mark">'.$mark.'</span> '.$this->stripParagraphWrapper($content).'</li>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function mention(array $node, ?string $prefix = null): string
    {
        $label = (string) ($node['attrs']['label'] ?? '');
        $type = (string) ($node['attrs']['type'] ?? ($node['type'] === 'topicMention' ? 'topic' : 'person'));

        if ($label === '') {
            return '';
        }

        $prefix ??= $type === 'topic' ? '#' : '@';

        return '<span class="mention mention-'.$type.'" data-mention-type="'.$type.'">'.e($prefix.$label).'</span>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function image(array $node): string
    {
        $src = $this->safeImageUrl($node['attrs']['src'] ?? null);

        if (! $src) {
            return '';
        }

        return '<img src="'.e($src).'" alt="'.e((string) ($node['attrs']['alt'] ?? '')).'" style="max-width:100%;" />';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function table(array $node): string
    {
        $rows = array_values(array_filter(
            $node['content'] ?? [],
            fn ($child) => is_array($child) && ($child['type'] ?? null) === 'tableRow',
        ));

        $header = null;
        $firstRow = $rows[0] ?? null;

        if (is_array($firstRow)) {
            $cells = $firstRow['content'] ?? [];
            $isHeaderRow = $cells !== [] && array_reduce(
                $cells,
                fn (bool $carry, $cell) => $carry && is_array($cell) && ($cell['type'] ?? null) === 'tableHeader',
                true,
            );

            if ($isHeaderRow) {
                $header = array_shift($rows);
            }
        }

        $html = $header ? '<thead>'.$this->node($header).'</thead>' : '';
        $body = '';

        foreach ($rows as $row) {
            $body .= $this->node($row);
        }

        return '<table>'.$this->colgroup($header ?? ($rows[0] ?? null)).$html.($body !== '' ? '<tbody>'.$body.'</tbody>' : '').'</table>';
    }

    /**
     * @param  array<string, mixed>|null  $row
     */
    private function colgroup(?array $row): string
    {
        $widths = $this->columnWidths($row);

        if ($widths === []) {
            return '';
        }

        $total = array_sum($widths);

        if ($total <= 0) {
            return '';
        }

        $html = '<colgroup>';

        foreach ($widths as $width) {
            $html .= '<col style="width:'.round($width / $total * 100, 4).'%" />';
        }

        return $html.'</colgroup>';
    }

    /**
     * Column widths saved by the sheet editor live on each cell's `colwidth` attribute.
     * Tables created before the preset widths existed all carry 150px, so fall back
     * to the sheet presets instead of rendering eight equally narrow columns.
     *
     * @param  array<string, mixed>|null  $row
     * @return array<int, float>
     */
    private function columnWidths(?array $row): array
    {
        $cells = $row['content'] ?? null;

        if (! is_array($cells) || $cells === []) {
            return [];
        }

        $presets = [250.0, 360.0, 250.0, 170.0, 150.0, 190.0, 150.0, 270.0];
        $widths = [];
        $usesDefaultWidths = count($cells) === count($presets);

        foreach ($cells as $cell) {
            $width = is_array($cell) ? ($cell['attrs']['colwidth'][0] ?? null) : null;
            $width = is_numeric($width) ? (float) $width : null;
            $widths[] = $width;

            if ($width !== null && $width !== 150.0) {
                $usesDefaultWidths = false;
            }
        }

        if ($usesDefaultWidths) {
            return $presets;
        }

        $legacyPresetSets = [
            [220.0, 200.0, 220.0, 160.0, 150.0, 180.0, 150.0, 200.0],
            [260.0, 280.0, 280.0, 180.0, 160.0, 210.0, 160.0, 260.0],
        ];

        foreach ($legacyPresetSets as $legacyPresets) {
            if (count($widths) === count($legacyPresets) && $widths === $legacyPresets) {
                return $presets;
            }
        }

        if (in_array(null, $widths, true)) {
            return [];
        }

        return array_map(fn (float $width): float => $width, $widths);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function tableHeader(array $node): string
    {
        $content = '';

        foreach ($node['content'] ?? [] as $index => $child) {
            if (! is_array($child)) {
                continue;
            }

            $class = $index === 0 ? 'table-heading' : 'table-subheading';
            $rendered = $this->node($child);

            $content .= $this->forWord
                ? $rendered
                : '<div class="'.$class.'">'.$rendered.'</div>';
        }

        return '<th>'.$content.'</th>';
    }

    private function stripParagraphWrapper(string $html): string
    {
        return preg_replace('/^<p>(.*)<\/p>$/s', '$1', $html) ?? $html;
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

        foreach ($node['content'] ?? [] as $child) {
            if (is_array($child)) {
                $text .= $this->plainText($child);
            }
        }

        return $text;
    }

    private function safeUrl(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        if (str_starts_with($url, '//')) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return in_array($scheme, ['http', 'https', 'mailto'], true) ? $url : null;
    }

    private function safeImageUrl(?string $url): ?string
    {
        $url = $this->safeUrl($url);

        if (! $url || str_starts_with($url, '/')) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_string($host) || ! is_string($appHost) || $host === '') {
            return null;
        }

        return hash_equals(strtolower($appHost), strtolower($host)) ? $url : null;
    }
}
