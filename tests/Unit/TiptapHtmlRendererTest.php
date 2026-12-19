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

    public function test_sheet_table_uses_saved_column_widths(): void
    {
        $headers = [];

        foreach ([100, 250, 150, 150, 150, 150, 150, 400] as $width) {
            $headers[] = [
                'type' => 'tableHeader',
                'attrs' => ['colwidth' => [$width]],
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kolom']]]],
            ];
        }

        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [
                    ['type' => 'tableRow', 'content' => $headers],
                    ['type' => 'tableRow', 'content' => array_map(
                        fn () => ['type' => 'tableCell', 'content' => []],
                        $headers,
                    )],
                ],
            ]],
        ]);

        $this->assertStringContainsString('<colgroup>', $html);
        $this->assertStringContainsString('width:6.6667%', $html);
    }

    public function test_sheet_table_without_saved_widths_falls_back_to_presets(): void
    {
        $headers = array_map(
            fn () => [
                'type' => 'tableHeader',
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kolom']]]],
            ],
            range(1, 8),
        );

        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [['type' => 'tableRow', 'content' => $headers]],
            ]],
        ]);

        $this->assertStringContainsString('<colgroup>', $html);
        $this->assertStringContainsString('width:13.9665%', $html);
    }

    public function test_sheet_table_with_legacy_preset_widths_uses_current_presets(): void
    {
        $headers = [];

        foreach ([220, 200, 220, 160, 150, 180, 150, 200] as $width) {
            $headers[] = [
                'type' => 'tableHeader',
                'attrs' => ['colwidth' => [$width]],
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kolom']]]],
            ];
        }

        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [['type' => 'tableRow', 'content' => $headers]],
            ]],
        ]);

        $this->assertStringContainsString('width:13.9665%', $html);
        $this->assertStringNotContainsString('width:14.8649%', $html);
    }

    public function test_sheet_table_with_intermediate_preset_widths_uses_current_presets(): void
    {
        $headers = [];

        foreach ([260, 280, 280, 180, 160, 210, 160, 260] as $width) {
            $headers[] = [
                'type' => 'tableHeader',
                'attrs' => ['colwidth' => [$width]],
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kolom']]]],
            ];
        }

        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [['type' => 'tableRow', 'content' => $headers]],
            ]],
        ]);

        $this->assertStringContainsString('width:13.9665%', $html);
        $this->assertStringContainsString('width:20.1117%', $html);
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

        preg_match_all('/<col style="width:([0-9.]+)%" \/>/', $html, $matches);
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

        $this->assertStringContainsString('<col style="width:25%" /><col style="width:75%" />', $html);
    }

    public function test_rendered_void_elements_are_well_formed_xml_for_word_export(): void
    {
        $html = (new TiptapHtmlRenderer)->render([
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [
                    ['type' => 'text', 'text' => 'Baris pertama'],
                    ['type' => 'hardBreak'],
                    ['type' => 'text', 'text' => 'Baris kedua'],
                ]],
                ['type' => 'horizontalRule'],
                ['type' => 'image', 'attrs' => ['src' => '/images/company-logo.png', 'alt' => 'Logo']],
                ['type' => 'table', 'content' => [
                    ['type' => 'tableRow', 'content' => [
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
                    ]],
                ]],
            ],
        ]);

        $this->assertStringContainsString('<br />', $html);
        $this->assertStringContainsString('<hr />', $html);
        $this->assertStringContainsString('/>', $html);
        $this->assertStringContainsString('<col style="width:25%" />', $html);

        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML('<body>'.$html.'</body>'));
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
