<?php

namespace Tests\Feature;

use App\Enums\AiSummaryStatus;
use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\AiSummary;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Ai\AiSummaryApplier;
use App\Services\Ai\AiSummaryService;
use App\Services\Ai\OpenAiCompatibleClient;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_generate_mock_summary(): void
    {
        config(['ai.driver' => 'mock']);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Rapat menyepakati efisiensi anggaran. Tim akan menyusun laporan mingguan.',
        ]);

        $this->actingAs($user)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertRedirect();

        $summary = AiSummary::query()->where('meeting_id', $meeting->id)->latest('id')->firstOrFail();

        $this->assertSame('completed', $summary->generation_status);
        $this->assertSame(AiSummaryStatus::Draft, $summary->status);
        $this->assertNotEmpty($summary->content['ringkasan']);
    }

    public function test_summary_status_endpoint_returns_latest_summaries(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => ['ringkasan' => 'Ringkasan uji.'],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->getJson(route('meetings.ai.status', $meeting))
            ->assertOk()
            ->assertJsonPath('summaries.0.id', $summary->id)
            ->assertJsonPath('summaries.0.generation_status', 'completed')
            ->assertJsonPath('summaries.0.content.ringkasan', 'Ringkasan uji.');
    }

    public function test_stale_processing_summary_is_marked_failed_by_status_endpoint(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'processing',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $summary->timestamps = false;
        $summary->forceFill(['updated_at' => now()->subMinutes(15)])->save();

        $this->actingAs($user)
            ->getJson(route('meetings.ai.status', $meeting))
            ->assertOk()
            ->assertJsonPath('summaries.0.generation_status', 'failed');
    }

    public function test_generate_is_blocked_while_previous_summary_is_still_processing(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Rapat membahas efisiensi anggaran.',
        ]);

        $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'queued',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('meetings.show', $meeting))
            ->post(route('meetings.ai.generate', $meeting))
            ->assertRedirect(route('meetings.show', $meeting))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('ai_summaries', 1);
    }

    public function test_secret_meeting_ai_is_disabled_by_default(): void
    {
        config(['ai.allow_secret' => false]);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Secret->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Isi rahasia.',
        ]);

        $this->actingAs($user)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertSessionHasErrors('meeting');

        $this->assertDatabaseCount('ai_summaries', 0);
    }

    public function test_secret_meeting_requires_explicit_ai_consent(): void
    {
        config(['ai.allow_secret' => true]);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Secret->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Isi rahasia.',
        ]);

        $this->actingAs($user)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertSessionHasErrors('ai_consent');

        $this->assertDatabaseCount('ai_summaries', 0);
    }

    public function test_summary_can_be_approved_and_action_items_applied(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [
                'ringkasan' => 'Ringkasan uji.',
                'poin' => ['Poin uji.'],
                'keputusan' => [],
                'action_items' => [[
                    'title' => 'Tindak lanjut uji',
                    'description' => 'Detail.',
                    'pic_name' => null,
                    'division_name' => null,
                    'due_date' => now()->addDays(3)->toDateString(),
                ]],
            ],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('ai-summaries.approve', $summary))
            ->assertRedirect();

        $this->assertSame(AiSummaryStatus::Approved, $summary->fresh()->status);

        $this->actingAs($user)
            ->post(route('ai-summaries.apply', $summary))
            ->assertRedirect();

        $this->assertDatabaseHas('action_items', [
            'meeting_id' => $meeting->id,
            'title' => 'Tindak lanjut uji',
            'source' => 'ai',
        ]);
    }

    public function test_generated_summary_auto_fills_decisions_and_action_items_when_empty(): void
    {
        config(['ai.driver' => 'mock', 'ai.auto_apply' => true]);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Rapat menyepakati efisiensi anggaran. Tim akan menyusun laporan mingguan.',
        ]);

        $service = app(AiSummaryService::class);
        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'queued',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $service->generate($summary);

        $this->assertDatabaseHas('decisions', [
            'meeting_id' => $meeting->id,
            'content' => 'Rapat menyepakati efisiensi anggaran.',
        ]);

        $this->assertDatabaseHas('action_items', [
            'meeting_id' => $meeting->id,
            'source' => 'ai',
        ]);

        $this->assertSame(1, $summary->fresh()->usage['auto_applied']['decisions']);
        $this->assertGreaterThanOrEqual(1, $summary->fresh()->usage['auto_applied']['action_items']);
    }

    public function test_apply_endpoint_also_creates_decisions_from_approved_summary(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [
                'ringkasan' => 'Ringkasan uji.',
                'keputusan' => ['Anggaran disetujui.'],
                'action_items' => [],
            ],
            'version' => 1,
            'status' => AiSummaryStatus::Approved,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('ai-summaries.apply', $summary))
            ->assertRedirect();

        $this->assertDatabaseHas('decisions', [
            'meeting_id' => $meeting->id,
            'content' => 'Anggaran disetujui.',
        ]);
    }

    public function test_ai_summary_applier_resolves_mention_pic_division_deadline_and_priority(): void
    {
        $division = Division::factory()->create(['name' => 'IT']);
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create([
            'name' => 'Budi Manajer',
            'role' => 'member',
            'division_id' => $division->id,
            'is_active' => true,
        ]);

        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'division_id' => $division->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);
        $meeting->participants()->create(['user_id' => $pic->id, 'name' => $pic->name]);

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [
                'ringkasan' => 'Ringkasan uji.',
                'keputusan' => [],
                'action_items' => [[
                    'title' => 'Siapkan laporan',
                    'description' => null,
                    'pic_name' => '@Budi Manajer',
                    'division_name' => 'it',
                    'due_date' => '20 Desember 2026',
                    'priority' => 'High Priority',
                ]],
            ],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $creator->id,
        ]);

        $applied = app(AiSummaryApplier::class)->apply($summary);

        $this->assertSame(1, $applied['action_items']);
        $this->assertDatabaseHas('action_items', [
            'meeting_id' => $meeting->id,
            'title' => 'Siapkan laporan',
            'pic_id' => $pic->id,
            'division_id' => $division->id,
            'due_date' => '2026-12-20',
            'priority' => 'urgent',
            'source' => 'ai',
        ]);
    }

    public function test_ai_client_retries_empty_content_with_larger_token_budget(): void
    {
        Http::fake([
            'ai.test/*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['content' => ''],
                        'finish_reason' => 'length',
                    ]],
                    'usage' => ['completion_tokens' => 4096],
                ])
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'ringkasan' => 'Ringkasan setelah percobaan ulang.',
                                'poin' => [],
                                'keputusan' => [],
                                'action_items' => [],
                            ]),
                        ],
                        'finish_reason' => 'stop',
                    ]],
                ]),
        ]);

        $client = new OpenAiCompatibleClient('https://ai.test/v1', 'test-key', 'test-model', 30, 2000);
        $result = $client->summarizeMeeting(['title' => 'Rapat uji', 'content_text' => 'Isi rapat.']);

        Http::assertSentCount(2);
        $this->assertSame('Ringkasan setelah percobaan ulang.', $result['ringkasan']);
    }

    public function test_action_items_cannot_be_applied_before_approval(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [
                'ringkasan' => 'Ringkasan uji.',
                'action_items' => [[
                    'title' => 'Belum disetujui',
                    'description' => null,
                    'pic_name' => null,
                    'division_name' => null,
                    'due_date' => null,
                ]],
            ],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('ai-summaries.apply', $summary))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('action_items', [
            'meeting_id' => $meeting->id,
            'title' => 'Belum disetujui',
        ]);
    }

    public function test_unrelated_member_cannot_generate_summary(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $other = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'confidentiality' => Confidentiality::Restricted->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Isi rapat.',
        ]);

        $this->actingAs($other)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertForbidden();
    }

    public function test_daily_generation_quota_blocks_further_requests(): void
    {
        config(['ai.driver' => 'mock', 'ai.daily_generations' => 1]);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Rapat membahas anggaran.',
        ]);

        $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => ['ringkasan' => 'Ringkasan sebelumnya.'],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertSessionHasErrors('meeting');

        $this->assertDatabaseCount('ai_summaries', 1);
    }

    public function test_meeting_scope_versions_are_unique_at_database_level(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $attributes = [
            'scope' => 'meeting',
            'content' => [],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $user->id,
        ];

        $meeting->summaries()->create($attributes);

        $this->expectException(QueryException::class);

        $meeting->summaries()->create($attributes);
    }

    public function test_identical_meeting_content_reuses_cached_ai_response(): void
    {
        config([
            'ai.driver' => 'openai',
            'ai.api_key' => 'test-key',
            'ai.base_url' => 'https://ai.test/v1',
            'ai.daily_generations' => 0,
        ]);

        Http::fake([
            'ai.test/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'ringkasan' => 'Ringkasan dari cache.',
                            'poin' => ['Poin penting.'],
                            'keputusan' => [],
                            'action_items' => [],
                        ]),
                    ],
                ]],
            ]),
        ]);

        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'status' => MeetingStatus::Draft->value,
            'content_text' => 'Isi rapat yang sama untuk dua versi resume.',
        ]);

        $service = app(AiSummaryService::class);
        $first = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [],
            'version' => 1,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'queued',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);
        $second = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [],
            'version' => 2,
            'status' => AiSummaryStatus::Draft,
            'generation_status' => 'queued',
            'language' => 'id',
            'generated_by' => $user->id,
        ]);

        $service->generate($first);
        $service->generate($second);

        Http::assertSentCount(1);
        $this->assertSame('Ringkasan dari cache.', $second->fresh()->content['ringkasan']);
        $this->assertSame(route('meetings.show', $meeting->id), $second->fresh()->sources[0]['url']);
        $this->assertSame(mb_strlen($meeting->content_text), $second->fresh()->usage['input_chars']);
    }
}
