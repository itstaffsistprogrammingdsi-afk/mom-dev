<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\ActionItem;
use App\Models\Decision;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_presentation_page_and_data_return_structured_slides_and_preserve_revision(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $content = [
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [
                    [
                        'type' => 'tableRow',
                        'content' => [
                            ['type' => 'tableHeader', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Point Diskusi']]]]],
                            ['type' => 'tableHeader', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Action Plan']]]]],
                        ],
                    ],
                    [
                        'type' => 'tableRow',
                        'attrs' => ['blockId' => 'row-efisiensi-1'],
                        'content' => [
                            ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Efisiensi anggaran']]]]],
                            ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Susun laporan bulanan']]]]],
                        ],
                    ],
                ],
            ]],
        ];

        $meeting = Meeting::factory()->create([
            'title' => 'Rapat Presentasi',
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'agenda' => "Agenda satu\nAgenda dua",
            'content' => $content,
            'content_text' => Meeting::contentToText($content),
            'content_revision' => 4,
        ]);
        $meeting->participants()->create(['user_id' => $notulis->id, 'name' => $notulis->name]);

        Decision::query()->create([
            'meeting_id' => $meeting->id,
            'content' => 'Anggaran disetujui.',
            'decided_at' => now()->toDateString(),
        ]);
        ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Susun laporan',
            'pic_id' => $notulis->id,
            'due_date' => now()->addWeek()->toDateString(),
        ]);

        $this->actingAs($notulis)
            ->get(route('meetings.present', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Present')
                ->where('meeting.id', $meeting->id)
                ->where('presentation.revision', 4)
                ->where('presentation.slides.0.id', 'title')
                ->where('presentation.slides.1.id', 'agenda')
                ->where('presentation.slides.2.id', 'row-row-efisiensi-1')
                ->where('presentation.slides.2.columns.0.value', 'Efisiensi anggaran')
                ->where('presentation.slides.3.id', 'decisions')
                ->where('presentation.slides.4.id', 'action-items')
            );

        $this->actingAs($notulis)
            ->getJson(route('meetings.present.data', $meeting))
            ->assertOk()
            ->assertJsonPath('presentation.revision', 4)
            ->assertJsonPath('presentation.slides.2.id', 'row-row-efisiensi-1')
            ->assertJsonPath('presentation.slides.2.columns.1.value', 'Susun laporan bulanan');

        $newContent = $content;
        $newContent['content'][0]['content'][1]['content'][0]['content'][0]['content'][0]['text'] = 'Efisiensi anggaran revisi';

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $newContent,
                'content_revision' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('content_revision', 5);

        $this->actingAs($notulis)
            ->getJson(route('meetings.present.data', $meeting))
            ->assertOk()
            ->assertJsonPath('presentation.revision', 5)
            ->assertJsonPath('presentation.slides.2.id', 'row-row-efisiensi-1')
            ->assertJsonPath('presentation.slides.2.columns.0.value', 'Efisiensi anggaran revisi');
    }

    public function test_presentation_hides_encrypted_content_and_requires_view_access(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Final->value,
            'confidentiality' => Confidentiality::Restricted->value,
            'is_e2e_encrypted' => true,
            'content' => ['__mom_e2e' => 1],
        ]);

        $this->actingAs($owner)
            ->getJson(route('meetings.present.data', $meeting))
            ->assertOk()
            ->assertJsonPath('presentation.encrypted', true)
            ->assertJsonPath('presentation.slides', []);

        $this->actingAs($outsider)
            ->get(route('meetings.present', $meeting))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->getJson(route('meetings.present.data', $meeting))
            ->assertForbidden();
    }
}
