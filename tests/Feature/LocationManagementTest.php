<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\LocationType;
use App\Enums\MeetingStatus;
use App\Models\Branch;
use App\Models\Location;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocationManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_crud_business_locations_and_it_is_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $branch = Branch::factory()->create(['name' => 'Cabang Utama']);

        $this->actingAs($admin)
            ->get(route('admin.locations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Locations/Index')
                ->has('branches', 2)
                ->has('locationTypes', 4)
            );

        $this->actingAs($admin)
            ->post(route('admin.locations.store'), [
                'name' => 'Klinik Utama',
                'code' => 'klu',
                'type' => LocationType::Clinic->value,
                'branch_id' => $branch->id,
                'city' => 'Semarang',
                'address' => 'Jl. Contoh No. 1',
                'is_active' => true,
            ])
            ->assertRedirect();

        $location = Location::query()->where('name', 'Klinik Utama')->firstOrFail();
        $this->assertSame(LocationType::Clinic, $location->type);
        $this->assertSame('KLU', $location->code);
        $this->assertSame($branch->id, $location->branch_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'location.created', 'auditable_id' => $location->id]);

        $this->actingAs($admin)
            ->patch(route('admin.locations.update', $location), [
                'name' => 'Klinik Utama Baru',
                'code' => 'KUB',
                'type' => LocationType::Office->value,
                'branch_id' => $branch->id,
                'is_active' => false,
            ])
            ->assertRedirect();

        $location->refresh();
        $this->assertSame('Klinik Utama Baru', $location->name);
        $this->assertSame(LocationType::Office, $location->type);
        $this->assertFalse($location->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'location.updated', 'auditable_id' => $location->id]);
    }

    public function test_location_in_use_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $location = Location::query()->create([
            'name' => 'Kantor Pusat',
            'slug' => 'kantor-pusat',
            'type' => LocationType::Office,
            'is_active' => true,
        ]);

        Meeting::factory()->create([
            'created_by' => $admin->id,
            'location_id' => $location->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.locations.destroy', $location))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('locations', ['id' => $location->id]);
    }

    public function test_member_cannot_manage_locations(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($member)->get(route('admin.locations.index'))->assertForbidden();
        $this->actingAs($member)->post(route('admin.locations.store'), [
            'name' => 'Lokasi Liar',
            'type' => 'office',
            'is_active' => true,
        ])->assertForbidden();
    }

    public function test_location_can_be_selected_in_meeting_and_filtered(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $locationA = Location::query()->create(['name' => 'Lokasi A', 'slug' => 'lokasi-a', 'type' => 'office', 'is_active' => true]);
        $locationB = Location::query()->create(['name' => 'Lokasi B', 'slug' => 'lokasi-b', 'type' => 'clinic', 'is_active' => true]);

        $this->actingAs($notulis)
            ->get(route('meetings.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Create')
                ->has('locations', 2)
            );

        $this->actingAs($notulis)
            ->post(route('meetings.store'), [
                'title' => 'Rapat di Lokasi A',
                'meeting_type' => 'weekly',
                'confidentiality' => 'open',
                'location_id' => $locationA->id,
                'participant_ids' => [],
            ])
            ->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Rapat di Lokasi A')->firstOrFail();
        $this->assertSame($locationA->id, $meeting->location_id);

        Meeting::factory()->create([
            'title' => 'Rapat di Lokasi B',
            'created_by' => $notulis->id,
            'location_id' => $locationB->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($notulis)
            ->get(route('meetings.index', ['location_id' => $locationA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.location_id', (string) $locationA->id)
                ->has('meetings.data', 1)
                ->where('meetings.data.0.id', $meeting->id)
                ->where('meetings.data.0.business_location.id', $locationA->id)
            );
    }

    public function test_branch_head_can_only_be_set_to_active_kepala_cabang(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $branch = Branch::factory()->create();
        $head = User::factory()->create(['role' => 'kepala_cabang', 'branch_id' => $branch->id]);
        $member = User::factory()->create(['role' => 'member', 'branch_id' => $branch->id]);

        $this->actingAs($superAdmin)
            ->post(route('admin.branches.store'), [
                'name' => 'Cabang Dengan Kepala',
                'code' => 'CDK',
                'head_id' => $member->id,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('head_id');

        $this->actingAs($superAdmin)
            ->post(route('admin.branches.store'), [
                'name' => 'Cabang Dengan Kepala',
                'code' => 'CDK',
                'head_id' => $head->id,
                'is_active' => true,
            ])
            ->assertRedirect();

        $created = Branch::query()->where('name', 'Cabang Dengan Kepala')->firstOrFail();
        $this->assertSame($head->id, $created->head_id);
    }
}
