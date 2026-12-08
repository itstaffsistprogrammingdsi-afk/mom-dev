<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Services\Tracko\TrackoClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class TrackoUserLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_link_users_to_tracko_by_email(): void
    {
        config()->set('services.tracko.base_url', 'https://tracko.test/api');
        config()->set('services.tracko.mcp_key', 'test-key');

        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);
        $matched = User::factory()->create(['email' => 'matched@example.test']);
        $unmatched = User::factory()->create(['email' => 'unmatched@example.test']);
        $trackoUserId = (string) Str::uuid();
        $newTrackoUserId = (string) Str::uuid();

        $this->mock(TrackoClient::class, function (MockInterface $mock) use ($trackoUserId, $newTrackoUserId) {
            $mock->shouldReceive('configured')->andReturnTrue();
            $mock->shouldReceive('assignmentDirectory')->once()->andReturn([
                ['id' => $trackoUserId, 'name' => 'Matched User', 'email' => 'MATCHED@example.test'],
                [
                    'id' => $newTrackoUserId,
                    'name' => 'Imported Manager',
                    'email' => 'imported@example.test',
                    'roles' => ['manager'],
                    'division_names' => ['HC'],
                ],
            ]);
        });

        $this->actingAs($admin)
            ->post(route('admin.users.tracko-sync'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $matched->refresh();
        $unmatched->refresh();

        $this->assertSame($trackoUserId, $matched->tracko_user_id);
        $this->assertNotNull($matched->tracko_linked_at);
        $this->assertNull($unmatched->tracko_user_id);

        $imported = User::query()->where('email', 'imported@example.test')->firstOrFail();

        $this->assertSame($newTrackoUserId, $imported->tracko_user_id);
        $this->assertSame('member', $imported->role->value);
        $this->assertSame('Manager', $imported->job_title);
        $this->assertSame('HC', $imported->division?->name);
        $this->assertSame(Branch::query()->where('slug', 'dsi')->value('id'), $imported->branch_id);
        $this->assertSame(Branch::query()->where('slug', 'dsi')->value('id'), $imported->division?->branch_id);
        $this->assertNotNull($imported->email_verified_at);
        $this->assertTrue($imported->is_active);
    }

    public function test_member_cannot_sync_tracko_users(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($member)
            ->post(route('admin.users.tracko-sync'))
            ->assertForbidden();
    }
}
