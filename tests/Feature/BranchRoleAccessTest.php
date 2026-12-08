<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_roles_can_write_minutes_and_are_labelled(): void
    {
        $this->assertSame('Kepala Cabang', UserRole::KepalaCabang->label());
        $this->assertSame('SPV', UserRole::Spv->label());
        $this->assertSame('Manager', UserRole::Manager->label());

        $this->assertTrue(User::factory()->make(['role' => UserRole::KepalaCabang])->canWriteMinutes());
        $this->assertTrue(User::factory()->make(['role' => UserRole::Spv])->canWriteMinutes());
    }

    public function test_branch_head_sees_division_documents_in_own_branch_only(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $divisionA = Division::factory()->create(['branch_id' => $branchA->id]);
        $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);
        $head = User::factory()->create([
            'role' => UserRole::KepalaCabang,
            'branch_id' => $branchA->id,
            'division_id' => null,
        ]);

        $own = Meeting::factory()->create([
            'division_id' => $divisionA->id,
            'confidentiality' => Confidentiality::Division->value,
            'status' => MeetingStatus::Draft->value,
        ]);
        $other = Meeting::factory()->create([
            'division_id' => $divisionB->id,
            'confidentiality' => Confidentiality::Division->value,
            'status' => MeetingStatus::Draft->value,
        ]);

        $this->actingAs($head)->get(route('meetings.show', $own))->assertOk();
        $this->actingAs($head)->get(route('meetings.show', $other))->assertForbidden();
    }

    public function test_supervisor_sees_only_own_division_documents(): void
    {
        $branch = Branch::factory()->create();
        $ownDivision = Division::factory()->create(['branch_id' => $branch->id]);
        $otherDivision = Division::factory()->create(['branch_id' => $branch->id]);
        $spv = User::factory()->create([
            'role' => UserRole::Spv,
            'division_id' => $ownDivision->id,
        ]);

        $own = Meeting::factory()->create([
            'division_id' => $ownDivision->id,
            'confidentiality' => Confidentiality::Division->value,
        ]);
        $other = Meeting::factory()->create([
            'division_id' => $otherDivision->id,
            'confidentiality' => Confidentiality::Division->value,
        ]);

        $this->actingAs($spv)->get(route('meetings.show', $own))->assertOk();
        $this->actingAs($spv)->get(route('meetings.show', $other))->assertForbidden();
    }

    public function test_branch_head_cannot_see_document_from_other_branch_tagged_to_own_division(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $divisionA = Division::factory()->create(['branch_id' => $branchA->id]);
        $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);
        $head = User::factory()->create([
            'role' => UserRole::KepalaCabang,
            'branch_id' => $branchA->id,
            'division_id' => null,
        ]);

        $meeting = Meeting::factory()->create([
            'division_id' => $divisionB->id,
            'confidentiality' => Confidentiality::Division->value,
        ]);
        $meeting->tags()->create([
            'type' => 'division',
            'target_id' => $divisionA->id,
            'target_name' => $divisionA->name,
        ]);

        $this->actingAs($head)->get(route('meetings.show', $meeting))->assertForbidden();
    }

    public function test_branch_head_cannot_create_document_for_other_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);
        $head = User::factory()->create([
            'role' => UserRole::KepalaCabang,
            'branch_id' => $branchA->id,
            'division_id' => null,
        ]);

        $this->actingAs($head)
            ->post(route('meetings.store'), [
                'title' => 'Dokumen cabang lain',
                'meeting_type' => 'weekly',
                'confidentiality' => 'open',
                'division_id' => $divisionB->id,
            ])
            ->assertSessionHasErrors('division_id');
    }

    public function test_branch_head_can_assign_task_only_to_user_in_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $divisionA = Division::factory()->create(['branch_id' => $branchA->id]);
        $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);
        $head = User::factory()->create([
            'role' => UserRole::KepalaCabang,
            'branch_id' => $branchA->id,
            'division_id' => null,
        ]);
        $memberA = User::factory()->create(['division_id' => $divisionA->id]);
        $memberB = User::factory()->create(['division_id' => $divisionB->id]);
        $meeting = Meeting::factory()->create([
            'division_id' => $divisionA->id,
            'created_by' => $head->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($head)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas lintas cabang',
                'pic_id' => $memberB->id,
            ])
            ->assertSessionHasErrors('pic_id');

        $this->actingAs($head)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas cabang sendiri',
                'pic_id' => $memberA->id,
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_branch_head_cannot_see_secret_document_without_explicit_access(): void
    {
        $branch = Branch::factory()->create();
        $division = Division::factory()->create(['branch_id' => $branch->id]);
        $head = User::factory()->create([
            'role' => UserRole::KepalaCabang,
            'branch_id' => $branch->id,
            'division_id' => null,
        ]);
        $secret = Meeting::factory()->create([
            'division_id' => $division->id,
            'confidentiality' => Confidentiality::Secret->value,
            'created_by' => User::factory()->create()->id,
        ]);

        $this->actingAs($head)->get(route('meetings.show', $secret))->assertForbidden();
    }

    public function test_inactive_branch_user_can_read_but_cannot_create_new_meeting(): void
    {
        $branch = Branch::factory()->create(['is_active' => false]);
        $division = Division::factory()->create(['branch_id' => $branch->id]);
        $user = User::factory()->create([
            'role' => UserRole::Notulis,
            'division_id' => $division->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($user)->get(route('meetings.show', $meeting))->assertOk();

        $this->actingAs($user)
            ->post(route('meetings.store'), [
                'title' => 'Dokumen baru cabang nonaktif',
                'meeting_type' => 'weekly',
                'confidentiality' => 'open',
                'division_id' => $division->id,
            ])
            ->assertForbidden();
    }
}
