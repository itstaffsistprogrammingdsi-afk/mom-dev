<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\ActionItem;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrackoActionItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.tracko.base_url', 'https://tracko.test/api');
        config()->set('services.tracko.mcp_key', 'test-key');
        config()->set('services.tracko.frontend_url', 'https://tracko.test');
        config()->set('services.tracko.timeout', 5);
    }

    public function test_notulis_can_push_action_item_and_pic_is_matched_by_email(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis', 'email' => 'notulis@example.test']);
        $pic = User::factory()->create(['name' => 'Ayu', 'email' => 'ayu@example.test']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'title' => 'Rapat Mingguan',
            'status' => MeetingStatus::Draft,
            'confidentiality' => Confidentiality::Open,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Susun laporan',
            'description' => 'Laporan Q4',
            'pic_id' => $pic->id,
            'due_date' => '2026-12-01',
            'status' => 'new',
        ]);

        $workspaceId = (string) Str::uuid();
        $campaignId = (string) Str::uuid();
        $boardId = (string) Str::uuid();
        $cardId = (string) Str::uuid();
        $trackoUserId = (string) Str::uuid();

        Http::fake([
            '*/mcp/v1/projects' => Http::response(['data' => [[
                'id' => $workspaceId,
                'name' => 'Divisi IT',
                'campaigns' => [[
                    'id' => $campaignId,
                    'name' => 'Operasional',
                    'boards' => [['id' => $boardId, 'name' => 'Tugas Rapat', 'type' => 'todo']],
                ]],
            ]]]),
            '*/mcp/v1/users/assignment-candidates*' => Http::response(['data' => [[
                'id' => $trackoUserId,
                'name' => 'Ayu',
                'email' => 'ayu@example.test',
            ]]]),
            '*/mcp/v1/boards/'.$boardId.'/cards' => Http::response(['data' => ['id' => $cardId]], 201),
        ]);

        $this->actingAs($notulis)
            ->postJson(route('action-items.tracko.store', $item), [
                'board_id' => $boardId,
                'assign_pic' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.tracko_card_id', $cardId)
            ->assertJsonPath('data.tracko_board_name', 'Tugas Rapat')
            ->assertJsonPath('data.assignee_matched', true);

        $item->refresh();

        $this->assertSame($cardId, $item->tracko_card_id);
        $this->assertSame($boardId, $item->tracko_board_id);
        $this->assertSame($campaignId, $item->tracko_campaign_id);
        $this->assertSame($workspaceId, $item->tracko_workspace_id);
        $this->assertSame($notulis->id, $item->tracko_pushed_by);
        $this->assertSame(
            'https://tracko.test/workspaces/'.$workspaceId.'/campaigns/'.$campaignId.'/boards?card='.$cardId,
            $item->tracko_card_url,
        );

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cards')
            && $request->data()['title'] === 'Susun laporan'
            && $request->data()['due_date'] === '2026-12-01'
            && $request->data()['assignees'] === [$trackoUserId]
            && str_contains($request->data()['description'], 'Rapat Mingguan')
            && str_contains($request->data()['description'], '/notulen/'));
    }

    public function test_unrelated_member_cannot_push_action_item(): void
    {
        Http::preventStrayRequests();

        $member = User::factory()->create(['role' => 'member']);
        $item = ActionItem::factory()->create();

        $this->actingAs($member)
            ->postJson(route('action-items.tracko.store', $item), ['board_id' => (string) Str::uuid()])
            ->assertForbidden();
    }

    public function test_action_item_cannot_be_pushed_twice(): void
    {
        Http::preventStrayRequests();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft,
            'confidentiality' => Confidentiality::Open,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'tracko_card_id' => (string) Str::uuid(),
        ]);

        $this->actingAs($notulis)
            ->postJson(route('action-items.tracko.store', $item), ['board_id' => (string) Str::uuid()])
            ->assertStatus(409);
    }

    public function test_secret_meeting_action_item_cannot_be_pushed(): void
    {
        Http::preventStrayRequests();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft,
            'confidentiality' => Confidentiality::Secret,
        ]);
        $item = ActionItem::factory()->create(['meeting_id' => $meeting->id]);

        $this->actingAs($notulis)
            ->postJson(route('action-items.tracko.store', $item), ['board_id' => (string) Str::uuid()])
            ->assertForbidden();
    }

    public function test_linked_tracko_user_is_used_without_directory_lookup(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis', 'email' => 'notulis@example.test']);
        $trackoUserId = (string) Str::uuid();
        $pic = User::factory()->create([
            'name' => 'Ayu',
            'email' => 'ayu@example.test',
            'tracko_user_id' => $trackoUserId,
            'tracko_linked_at' => now(),
        ]);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'title' => 'Rapat Mingguan',
            'status' => MeetingStatus::Draft,
            'confidentiality' => Confidentiality::Open,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Susun laporan',
            'pic_id' => $pic->id,
            'status' => 'new',
        ]);

        $workspaceId = (string) Str::uuid();
        $campaignId = (string) Str::uuid();
        $boardId = (string) Str::uuid();
        $cardId = (string) Str::uuid();

        Http::fake([
            '*/mcp/v1/projects' => Http::response(['data' => [[
                'id' => $workspaceId,
                'name' => 'Divisi IT',
                'campaigns' => [[
                    'id' => $campaignId,
                    'name' => 'Operasional',
                    'boards' => [['id' => $boardId, 'name' => 'Tugas Rapat', 'type' => 'todo']],
                ]],
            ]]]),
            '*/mcp/v1/boards/'.$boardId.'/cards' => Http::response(['data' => ['id' => $cardId]], 201),
        ]);
        Http::preventStrayRequests();

        $this->actingAs($notulis)
            ->postJson(route('action-items.tracko.store', $item), [
                'board_id' => $boardId,
                'assign_pic' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignee_matched', true);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'assignment-candidates'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cards')
            && $request->data()['assignees'] === [$trackoUserId]);
    }
}
