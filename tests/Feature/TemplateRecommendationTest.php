<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\MeetingTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateRecommendationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_receives_relevant_template_by_title_type_and_division(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $division = Division::factory()->create(['name' => 'Keuangan']);
        $otherDivision = Division::factory()->create(['name' => 'Teknologi Informasi']);

        $budget = MeetingTemplate::create([
            'name' => 'Rapat Anggaran',
            'document_type' => 'meeting',
            'meeting_type' => 'management',
            'description' => 'Pagu, realisasi, dan keputusan alokasi anggaran.',
            'sections' => ['Ringkasan Anggaran', 'Keputusan Alokasi'],
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);
        $budget->divisions()->sync([$division->id]);

        MeetingTemplate::create([
            'name' => 'Rapat Harian',
            'document_type' => 'meeting',
            'meeting_type' => 'daily',
            'description' => 'Stand-up singkat.',
            'sections' => ['Fokus Hari Ini'],
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);

        $it = MeetingTemplate::create([
            'name' => 'Rapat Divisi IT',
            'document_type' => 'meeting',
            'meeting_type' => 'division',
            'description' => 'Progres divisi teknologi informasi.',
            'sections' => ['Ringkasan Divisi'],
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);
        $it->divisions()->sync([$otherDivision->id]);

        $this->actingAs($user)
            ->getJson(route('meetings.templates.suggest', [
                'title' => 'Rapat Anggaran Kuartal',
                'meeting_type' => 'management',
                'division_id' => $division->id,
            ]))
            ->assertOk()
            ->assertJsonPath('templates.0.id', $budget->id)
            ->assertJsonPath('templates.0.division_ids', [$division->id])
            ->assertJsonFragment(['meeting_type_match'])
            ->assertJsonFragment(['division_match']);
    }

    public function test_manual_query_filters_templates_and_excluded_ids_are_ignored(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);

        $report = MeetingTemplate::create([
            'name' => 'Laporan Bulanan',
            'document_type' => 'report',
            'meeting_type' => 'other',
            'description' => 'Laporan berkala dengan ringkasan eksekutif.',
            'sections' => ['Ringkasan Eksekutif'],
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);
        $brochure = MeetingTemplate::create([
            'name' => 'Brosur Produk',
            'document_type' => 'brochure',
            'meeting_type' => 'other',
            'description' => 'Materi promosi singkat.',
            'sections' => ['Headline'],
            'content' => ['type' => 'doc', 'content' => []],
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->getJson(route('meetings.templates.suggest', ['q' => 'laporan']))
            ->assertOk()
            ->assertJsonCount(1, 'templates')
            ->assertJsonPath('templates.0.id', $report->id)
            ->assertJsonPath('templates.0.reasons.0', 'search_match');

        $this->actingAs($user)
            ->getJson(route('meetings.templates.suggest', [
                'q' => 'laporan',
                'exclude_ids' => [$report->id],
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'templates');

        $report->delete();

        $this->actingAs($user)
            ->getJson(route('meetings.templates.suggest', [
                'q' => 'laporan',
                'exclude_ids' => [$brochure->id],
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'templates');
    }
}
