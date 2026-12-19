<?php

namespace Tests\Feature;

use App\Enums\AiSummaryStatus;
use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\AiSummary;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiSummaryEditingTest extends TestCase
{
    use RefreshDatabase;

    private function generatedSummary(): array
    {
        config(['ai.driver' => 'mock']);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Rapat menyepakati efisiensi anggaran dan laporan mingguan.',
        ]);

        $this->actingAs($user)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertRedirect();

        $summary = AiSummary::query()->where('meeting_id', $meeting->id)->latest('id')->firstOrFail();

        return [$user, $meeting, $summary];
    }

    public function test_generated_summary_stores_original_content_and_first_revision(): void
    {
        [, , $summary] = $this->generatedSummary();

        $this->assertNotNull($summary->original_content);
        $this->assertFalse($summary->is_manually_edited);
        $this->assertDatabaseHas('ai_summary_revisions', [
            'ai_summary_id' => $summary->id,
            'version' => 1,
            'source' => 'ai',
        ]);
    }

    public function test_authorized_user_can_edit_summary_and_history_revert_to_original_ai(): void
    {
        [$user, $meeting, $summary] = $this->generatedSummary();
        $original = $summary->original_content;

        $this->actingAs($user)
            ->patch(route('ai-summaries.update', $summary), [
                'content' => [
                    'ringkasan' => 'Ringkasan suntingan manual.',
                    'poin' => ['Poin manual pertama', 'Poin manual kedua'],
                    'keputusan' => ['Keputusan manual'],
                ],
            ])
            ->assertRedirect();

        $summary->refresh();
        $this->assertSame('Ringkasan suntingan manual.', $summary->content['ringkasan']);
        $this->assertSame(['Poin manual pertama', 'Poin manual kedua'], $summary->content['poin']);
        $this->assertTrue($summary->is_manually_edited);
        $this->assertSame($user->id, $summary->edited_by);
        $this->assertNotNull($summary->edited_at);
        $this->assertSame(AiSummaryStatus::Draft, $summary->status);
        $this->assertDatabaseHas('ai_summary_revisions', [
            'ai_summary_id' => $summary->id,
            'version' => 2,
            'source' => 'manual',
            'edited_by' => $user->id,
        ]);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'ai.edited',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ai_summary.updated',
            'meeting_id' => $meeting->id,
        ]);

        $this->actingAs($user)
            ->getJson(route('ai-summaries.revisions', $summary))
            ->assertOk()
            ->assertJsonPath('revisions.0.version', 2)
            ->assertJsonPath('revisions.0.source', 'manual')
            ->assertJsonPath('revisions.1.version', 1)
            ->assertJsonPath('revisions.1.source', 'ai');

        $this->actingAs($user)
            ->post(route('ai-summaries.revert', $summary))
            ->assertRedirect();

        $summary->refresh();
        $this->assertSame($original, $summary->content);
        $this->assertFalse($summary->is_manually_edited);
        $this->assertDatabaseHas('ai_summary_revisions', [
            'ai_summary_id' => $summary->id,
            'version' => 3,
            'source' => 'revert',
            'edited_by' => $user->id,
        ]);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'ai.reverted',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ai_summary.reverted',
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_summary_edit_requires_ai_permission(): void
    {
        [, $meeting, $summary] = $this->generatedSummary();
        $member = User::factory()->create(['role' => 'member']);
        $meeting->participants()->create(['user_id' => $member->id, 'name' => $member->name]);

        $this->actingAs($member)
            ->patch(route('ai-summaries.update', $summary), [
                'content' => ['ringkasan' => 'Tidak boleh.'],
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->post(route('ai-summaries.revert', $summary))
            ->assertForbidden();
    }
}
