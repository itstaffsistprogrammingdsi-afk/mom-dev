<?php

namespace Tests\Unit;

use App\Services\Exports\TiptapHtmlRenderer;
use Tests\TestCase;

class TiptapHtmlRendererTest extends TestCase
{
    public function test_relative_images_are_rendered(): void
    {
        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'image',
                'attrs' => ['src' => '/images/company-logo.png', 'alt' => 'Logo'],
            ]],
        ]);

        $this->assertStringContainsString('/images/company-logo.png', $html);
    }

    public function test_table_header_marks_title_and_subheading(): void
    {
        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [[
                    'type' => 'tableRow',
                    'content' => [[
                        'type' => 'tableHeader',
                        'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'PIC']]],
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Wajib diisi.']]],
                        ],
                    ]],
                ]],
            ]],
        ]);

        $this->assertStringContainsString('<thead>', $html);
        $this->assertStringContainsString('class="table-heading"', $html);
        $this->assertStringContainsString('class="table-subheading"', $html);
    }

    public function test_external_images_are_not_rendered_for_export(): void
    {
        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'image',
                'attrs' => ['src' => 'http://169.254.169.254/latest/meta-data', 'alt' => 'metadata'],
            ]],
        ]);

        $this->assertStringNotContainsString('169.254.169.254', $html);
    }

    public function test_eight_column_meeting_table_uses_keterangan_as_widest_column(): void
    {
        $headers = [
            'Point Diskusi',
            'Keterangan',
            'Action Plan',
            'Skala Prioritas',
            'Divisi',
            'PIC',
            'Deadline',
            'Output',
        ];

        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [[
                    'type' => 'tableRow',
                    'content' => array_map(fn (string $title) => [
                        'type' => 'tableHeader',
                        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $title]]]],
                    ], $headers),
                ]],
            ]],
        ]);

        preg_match_all('/<col style="width:([0-9.]+)%">/', $html, $matches);
        $widths = array_map('floatval', $matches[1]);

        $this->assertCount(8, $widths);
        $this->assertSame(max($widths), $widths[1]);
    }

    public function test_table_colgroup_uses_stored_colwidths(): void
    {
        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [[
                    'type' => 'tableRow',
                    'content' => [
                        [
                            'type' => 'tableHeader',
                            'attrs' => ['colwidth' => [100]],
                            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A']]]],
                        ],
                        [
                            'type' => 'tableHeader',
                            'attrs' => ['colwidth' => [300]],
                            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'B']]]],
                        ],
                    ],
                ]],
            ]],
        ]);

        $this->assertStringContainsString('<col style="width:25%"><col style="width:75%">', $html);
    }

    public function test_table_cell_renders_rich_text_lists_and_marks(): void
    {
        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [[
                    'type' => 'tableRow',
                    'content' => [[
                        'type' => 'tableCell',
                        'content' => [
                            [
                                'type' => 'paragraph',
                                'content' => [
                                    ['type' => 'text', 'marks' => [['type' => 'bold']], 'text' => 'Penting'],
                                    ['type' => 'text', 'text' => ' dan '],
                                    ['type' => 'text', 'marks' => [['type' => 'italic']], 'text' => 'catatan'],
                                ],
                            ],
                            [
                                'type' => 'bulletList',
                                'content' => [[
                                    'type' => 'listItem',
                                    'content' => [[
                                        'type' => 'paragraph',
                                        'content' => [['type' => 'text', 'text' => 'Poin pertama']],
                                    ]],
                                ]],
                            ],
                        ],
                    ]],
                ]],
            ]],
        ]);

        $this->assertStringContainsString('<strong>Penting</strong>', $html);
        $this->assertStringContainsString('<em>catatan</em>', $html);
        $this->assertStringContainsString('<ul><li>Poin pertama</li></ul>', $html);
    }
}
