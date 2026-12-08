<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_division_and_user_inherit_branch_from_relation(): void
    {
        $branch = Branch::factory()->create();
        $division = Division::factory()->create(['branch_id' => $branch->id]);
        $user = User::factory()->create(['division_id' => $division->id]);

        $this->assertSame($branch->id, $division->fresh()->branch_id);
        $this->assertSame($branch->id, $user->fresh()->branch_id);
    }

    public function test_moving_division_updates_user_branch(): void
    {
        $firstBranch = Branch::factory()->create();
        $secondBranch = Branch::factory()->create();
        $division = Division::factory()->create(['branch_id' => $firstBranch->id]);
        $user = User::factory()->create(['division_id' => $division->id]);

        $division->update(['branch_id' => $secondBranch->id]);
        $user->update(['job_title' => 'Staf']);

        $this->assertSame($secondBranch->id, $user->fresh()->branch_id);
    }

    public function test_default_branch_is_created_by_migration(): void
    {
        $this->assertDatabaseHas('branches', ['slug' => 'dsi']);
    }
}
