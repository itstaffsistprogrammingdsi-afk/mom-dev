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
        $this->assertStringContainsString('width:14.5251%', $html);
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

        $this->assertStringContainsString('width:14.5251%', $html);
        $this->assertStringNotContainsString('width:14.8649%', $html);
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
}
