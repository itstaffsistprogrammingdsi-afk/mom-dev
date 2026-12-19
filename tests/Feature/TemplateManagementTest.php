<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\MeetingTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_used_template_soft_deletes_it_and_keeps_document_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $division = Division::factory()->create();
        $template = MeetingTemplate::create([
            'name' => 'Template Terpakai',
            'document_type' => 'meeting',
            'meeting_type' => 'weekly',
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);

        $meeting = Meeting::factory()->create([
            'meeting_template_id' => $template->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.templates.destroy', $template))
            ->assertRedirect();

        $this->assertSoftDeleted('meeting_templates', ['id' => $template->id]);
        $this->assertSame('Template Terpakai', $meeting->fresh()->template?->name);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'template.soft_deleted',
            'auditable_id' => $template->id,
        ]);
    }

    public function test_deleting_an_unused_template_removes_it_permanently(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = MeetingTemplate::create([
            'name' => 'Template Tidak Terpakai',
            'document_type' => 'meeting',
            'meeting_type' => 'weekly',
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.templates.destroy', $template))
            ->assertRedirect();

        $this->assertDatabaseMissing('meeting_templates', ['id' => $template->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'template.deleted',
            'description' => 'Menghapus template dokumen',
        ]);
    }

    public function test_template_index_exposes_usage_count_and_divisions_payload(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $division = Division::factory()->create(['name' => 'Divisi Uji']);
        $template = MeetingTemplate::create([
            'name' => 'Template Dengan Divisi',
            'document_type' => 'meeting',
            'meeting_type' => 'weekly',
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);
        $template->divisions()->sync([$division->id]);

        Meeting::factory()->create([
            'meeting_template_id' => $template->id,
            'division_id' => $division->id,
            'created_by' => $admin->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.templates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Templates/Index')
                ->has('templates', 1)
                ->where('templates.0.meetings_count', 1)
                ->where('templates.0.divisions.0.id', $division->id)
                ->has('divisions', 1)
            );
    }

    public function test_admin_can_sync_divisions_when_creating_and_updating_a_template(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $first = Division::factory()->create();
        $second = Division::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.templates.store'), [
                'name' => 'Template Divisi',
                'document_type' => 'meeting',
                'meeting_type' => 'division',
                'description' => 'Template untuk divisi.',
                'is_active' => true,
                'division_ids' => [$first->id],
            ])
            ->assertRedirect();

        $template = MeetingTemplate::query()->where('name', 'Template Divisi')->firstOrFail();
        $this->assertSame([$first->id], $template->divisions()->pluck('divisions.id')->all());

        $this->actingAs($admin)
            ->patch(route('admin.templates.update', $template), [
                'name' => 'Template Divisi',
                'document_type' => 'meeting',
                'meeting_type' => 'division',
                'description' => 'Template untuk divisi.',
                'is_active' => true,
                'division_ids' => [$second->id],
                'content' => $template->content,
            ])
            ->assertRedirect();

        $this->assertSame([$second->id], $template->fresh()->divisions()->pluck('divisions.id')->all());
    }
}
