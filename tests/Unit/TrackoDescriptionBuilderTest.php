<?php

namespace Tests\Unit;

use App\Models\Meeting;
use App\Services\Tracko\TrackoDescriptionBuilder;
use Tests\TestCase;

class TrackoDescriptionBuilderTest extends TestCase
{
    public function test_tiptap_content_is_rendered_to_tracko_supported_html(): void
    {
        $meeting = new Meeting([
            'title' => 'Rapat Mingguan',
            'nomor_notulensi' => 'MOM/001/2026',
            'content' => [
                'type' => 'doc',
                'content' => [
                    [
                        'type' => 'heading',
                        'attrs' => ['level' => 2],
                        'content' => [['type' => 'text', 'text' => 'Pembahasan']],
                    ],
                    [
                        'type' => 'bulletList',
                        'content' => [[
                            'type' => 'listItem',
                            'content' => [[
                                'type' => 'paragraph',
                                'content' => [['type' => 'text', 'text' => 'Poin satu']],
                            ]],
                        ]],
                    ],
                    [
                        'type' => 'table',
                        'content' => [[
                            'type' => 'tableRow',
                            'content' => [[
                                'type' => 'tableCell',
                                'content' => [[
                                    'type' => 'paragraph',
                                    'content' => [['type' => 'text', 'text' => 'A']],
                                ]],
                            ]],
                        ]],
                    ],
                    [
                        'type' => 'paragraph',
                        'content' => [[
                            'type' => 'text',
                            'text' => 'Link',
                            'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.test']]],
                        ]],
                    ],
                ],
            ],
        ]);
        $meeting->forceFill(['id' => 42]);
        $meeting->setRelation('division', null);

        $html = (new TrackoDescriptionBuilder)->build($meeting);

        $this->assertStringContainsString('<p><strong>Pembahasan</strong></p>', $html);
        $this->assertStringContainsString('• Poin satu', $html);
        $this->assertStringContainsString('A', $html);
        $this->assertStringContainsString('Link (https://example.test)', $html);
        $this->assertStringContainsString('Sumber:', $html);
        $this->assertStringNotContainsString('<h2', $html);
        $this->assertStringNotContainsString('<ul', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public function test_table_cell_lists_and_marks_are_kept_in_tracko_description(): void
    {
        $meeting = new Meeting([
            'title' => 'Rapat',
            'content' => [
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
                                    'content' => [[
                                        'type' => 'text',
                                        'marks' => [['type' => 'bold']],
                                        'text' => 'Penting',
                                    ]],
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
            ],
        ]);
        $meeting->forceFill(['id' => 42]);
        $meeting->setRelation('division', null);

        $html = (new TrackoDescriptionBuilder)->build($meeting);

        $this->assertStringContainsString('<strong>Penting</strong>', $html);
        $this->assertStringContainsString('• Poin pertama', $html);
    }

    public function test_text_is_escaped(): void
    {
        $meeting = new Meeting([
            'title' => 'Rapat',
            'content' => [
                'type' => 'doc',
                'content' => [[
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => '<script>alert(1)</script>']],
                ]],
            ],
        ]);
        $meeting->forceFill(['id' => 42]);
        $meeting->setRelation('division', null);

        $html = (new TrackoDescriptionBuilder)->build($meeting);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_description_is_truncated_below_tracko_limit(): void
    {
        $meeting = new Meeting([
            'title' => 'Rapat',
            'content' => [
                'type' => 'doc',
                'content' => [[
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => str_repeat('a', 60000)]],
                ]],
            ],
        ]);
        $meeting->forceFill(['id' => 42]);
        $meeting->setRelation('division', null);

        $html = (new TrackoDescriptionBuilder)->build($meeting);

        $this->assertLessThanOrEqual(TrackoDescriptionBuilder::MAX_LENGTH, mb_strlen($html));
        $this->assertStringContainsString('Isi notulen dipotong', $html);
    }
}
