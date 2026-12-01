<?php

namespace Tests\Feature;

use App\Models\MeetingTemplate;
use Database\Seeders\MeetingTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingTemplateSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_builds_a_complete_supported_template_set(): void
    {
        $this->seed(MeetingTemplateSeeder::class);

        $supportingTemplates = [
            'Rapat Harian (Daily Stand-up)',
            'Rapat Mingguan Standar',
            'Rapat Divisi',
            'Rapat Manajemen',
            'Notulen Lintas Divisi',
            'Rapat Evaluasi Proyek',
            'Rapat Anggaran',
            'Berita Acara Rapat',
            'Surat Undangan Rapat',
            'Checklist Persiapan Rapat',
            'Proposal Proyek',
            'Proposal Anggaran',
            'Laporan Bulanan',
            'Laporan Evaluasi Kinerja',
            'Brosur Produk',
            'Materi Presentasi',
        ];

        $this->assertSame(count($supportingTemplates) + 1, MeetingTemplate::query()->count());

        foreach ($supportingTemplates as $name) {
            $template = MeetingTemplate::query()->where('name', $name)->firstOrFail();

            $this->assertTrue($template->is_active, "Template {$name} harus aktif.");
            $this->assertNotNull($template->content, "Template {$name} harus memiliki konten.");
            $this->assertNotEmpty($template->content['content'] ?? [], "Template {$name} tidak boleh kosong.");
            $this->assertNotEmpty($template->sections, "Template {$name} harus memiliki bagian yang terdeteksi.");
        }

        $official = MeetingTemplate::query()->where('name', 'Notulen Resmi')->firstOrFail();
        $this->assertSame('meeting', $official->document_type->value);
        $this->assertStringContainsString('"table"', json_encode($official->content));
        $this->assertDatabaseHas('meeting_templates', [
            'name' => 'Notulen Resmi',
            'is_active' => true,
        ]);
    }
}
