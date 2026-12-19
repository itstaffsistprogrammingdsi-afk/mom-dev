<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_meeting_number_is_generated_automatically_on_create(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($notulis)->post(route('meetings.store'), [
            'title' => 'Rapat Nomor Otomatis',
            'meeting_type' => 'weekly',
            'confidentiality' => 'open',
            'scheduled_at' => '2026-11-13 10:00',
            'agenda' => 'Agenda rapat',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Rapat Nomor Otomatis')->firstOrFail();

        $this->assertSame('13/XI/UMUM/2026', $meeting->nomor_notulensi);
        $this->assertSame('sheet', $meeting->editor_mode);
    }

    public function test_meeting_number_uses_notetaker_division_on_create(): void
    {
        $it = Division::factory()->create(['name' => 'Information Technology']);
        $hc = Division::factory()->create(['name' => 'Human Capital']);
        $creator = User::factory()->create(['role' => 'notulis', 'division_id' => $it->id]);
        $notetaker = User::factory()->create([
            'name' => 'Nadia Putri',
            'role' => 'member',
            'division_id' => $hc->id,
        ]);

        $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Lintas Divisi',
            'meeting_type' => 'weekly',
            'division_id' => $it->id,
            'confidentiality' => 'division',
            'notetaker_name' => $notetaker->name,
            'scheduled_at' => '2026-11-13 10:00',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Rapat Lintas Divisi')->firstOrFail();

        $this->assertSame($it->id, $meeting->division_id);
        $this->assertSame('13/XI/HC/2026', $meeting->nomor_notulensi);
    }

    public function test_meeting_number_falls_back_to_creator_then_meeting_division_for_unknown_notetaker(): void
    {
        $it = Division::factory()->create(['name' => 'Information Technology']);
        $hc = Division::factory()->create(['name' => 'Human Capital']);
        $creatorWithDivision = User::factory()->create(['role' => 'notulis', 'division_id' => $hc->id]);

        $this->actingAs($creatorWithDivision)->post(route('meetings.store'), [
            'title' => 'Rapat Notulis Eksternal',
            'meeting_type' => 'weekly',
            'division_id' => $it->id,
            'confidentiality' => 'division',
            'notetaker_name' => 'Tika Eksternal',
            'scheduled_at' => '2026-11-13 10:00',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertRedirect();

        $this->assertSame(
            '13/XI/HC/2026',
            Meeting::query()->where('title', 'Rapat Notulis Eksternal')->firstOrFail()->nomor_notulensi,
        );

        $creatorWithoutDivision = User::factory()->create(['role' => 'notulis', 'division_id' => null]);

        $this->actingAs($creatorWithoutDivision)->post(route('meetings.store'), [
            'title' => 'Rapat Tanpa Divisi Pembuat',
            'meeting_type' => 'weekly',
            'division_id' => $it->id,
            'confidentiality' => 'division',
            'notetaker_name' => 'Tika Eksternal',
            'scheduled_at' => '2026-11-13 10:00',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertRedirect();

        $this->assertSame(
            '13/XI/IT/2026',
            Meeting::query()->where('title', 'Rapat Tanpa Divisi Pembuat')->firstOrFail()->nomor_notulensi,
        );
    }

    public function test_autosave_updates_generated_number_when_notetaker_changes_division(): void
    {
        $it = Division::factory()->create(['name' => 'Information Technology']);
        $hc = Division::factory()->create(['name' => 'Human Capital']);
        $creator = User::factory()->create(['role' => 'notulis', 'division_id' => $it->id]);
        $notetaker = User::factory()->create(['name' => 'Nadia Putri', 'division_id' => $hc->id]);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'division_id' => $it->id,
            'notetaker_name' => $creator->name,
            'nomor_notulensi' => '14/XII/IT/2026',
            'scheduled_at' => '2026-12-14 14:01:00',
            'status' => 'draft',
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), [
                'notetaker_name' => $notetaker->name,
                'nomor_notulensi' => '14/XII/IT/2026',
            ])
            ->assertOk()
            ->assertJsonPath('nomor_notulensi', '14/XII/HC/2026');

        $meeting->refresh();

        $this->assertSame($notetaker->name, $meeting->notetaker_name);
        $this->assertSame('14/XII/HC/2026', $meeting->nomor_notulensi);
    }

    public function test_custom_number_is_preserved_when_notetaker_changes(): void
    {
        $it = Division::factory()->create(['name' => 'Information Technology']);
        $hc = Division::factory()->create(['name' => 'Human Capital']);
        $creator = User::factory()->create(['role' => 'notulis', 'division_id' => $it->id]);
        $notetaker = User::factory()->create(['name' => 'Nadia Putri', 'division_id' => $hc->id]);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'division_id' => $it->id,
            'notetaker_name' => $creator->name,
            'nomor_notulensi' => 'Khusus/01/2026',
            'scheduled_at' => '2026-12-14 14:01:00',
            'status' => 'draft',
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), [
                'notetaker_name' => $notetaker->name,
                'nomor_notulensi' => 'Khusus/01/2026',
            ])
            ->assertOk()
            ->assertJsonPath('nomor_notulensi', 'Khusus/01/2026');

        $this->assertSame('Khusus/01/2026', $meeting->fresh()->nomor_notulensi);
    }

    public function test_update_generates_number_from_notetaker_division_when_number_is_blank(): void
    {
        $it = Division::factory()->create(['name' => 'Information Technology']);
        $hc = Division::factory()->create(['name' => 'Human Capital']);
        $creator = User::factory()->create(['role' => 'notulis', 'division_id' => $it->id]);
        $notetaker = User::factory()->create(['name' => 'Nadia Putri', 'division_id' => $hc->id]);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'division_id' => $it->id,
            'notetaker_name' => $creator->name,
            'nomor_notulensi' => '14/XII/IT/2026',
            'scheduled_at' => '2026-12-14 14:01:00',
            'status' => 'draft',
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($creator)
            ->patch(route('meetings.update', $meeting), [
                'title' => $meeting->title,
                'notetaker_name' => $notetaker->name,
                'nomor_notulensi' => '',
                'confidentiality' => Confidentiality::Open->value,
            ])
            ->assertRedirect(route('meetings.show', $meeting));

        $this->assertSame('14/XII/HC/2026', $meeting->fresh()->nomor_notulensi);
    }

    public function test_export_fallback_number_uses_notetaker_division(): void
    {
        $it = Division::factory()->create(['name' => 'Information Technology']);
        $hc = Division::factory()->create(['name' => 'Human Capital']);
        $creator = User::factory()->create(['role' => 'notulis', 'division_id' => $it->id]);
        $notetaker = User::factory()->create(['name' => 'Nadia Putri', 'division_id' => $hc->id]);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'division_id' => $it->id,
            'notetaker_name' => $notetaker->name,
            'nomor_notulensi' => null,
            'scheduled_at' => '2026-12-14 14:01:00',
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $response = $this->actingAs($creator)->get(route('meetings.export.word', $meeting));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'mom_number_docx_');
        file_put_contents($path, $response->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $documentXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('Nomor Notulensi: 14/XII/HC/2026', $documentXml);
    }

    public function test_custom_number_and_sheet_mode_are_preserved(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($notulis)->post(route('meetings.store'), [
            'title' => 'Rapat Nomor Khusus',
            'nomor_notulensi' => 'Khusus/01/2026',
            'editor_mode' => 'sheet',
            'meeting_type' => 'weekly',
            'confidentiality' => 'open',
            'scheduled_at' => '2026-11-13 10:00',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertRedirect();

        $meeting = Meeting::query()->where('title', 'Rapat Nomor Khusus')->firstOrFail();

        $this->assertSame('Khusus/01/2026', $meeting->nomor_notulensi);
        $this->assertSame('sheet', $meeting->editor_mode);
    }
}
