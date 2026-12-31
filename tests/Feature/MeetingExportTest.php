<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_export_pdf_and_docx(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
            'content_text' => 'Rapat membahas peningkatan layanan.',
        ]);

        $pdf = $this->actingAs($notulis)->get(route('meetings.export.pdf', $meeting));
        $pdf->assertOk();
        $pdf->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $docx = $this->actingAs($notulis)->get(route('meetings.export.word', $meeting));
        $docx->assertOk();
        $docx->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringStartsWith('PK', $docx->getContent());
    }

    public function test_word_export_handles_sheet_table_and_void_elements(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $content = [
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [
                    ['type' => 'text', 'text' => 'Baris pertama'],
                    ['type' => 'hardBreak'],
                    ['type' => 'text', 'text' => 'Baris kedua'],
                ]],
                ['type' => 'horizontalRule'],
                ['type' => 'table', 'content' => [
                    ['type' => 'tableRow', 'content' => [
                        ['type' => 'tableHeader', 'attrs' => ['colwidth' => [250]], 'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Point Diskusi']]],
                        ]],
                        ['type' => 'tableHeader', 'attrs' => ['colwidth' => [360]], 'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Keterangan']]],
                        ]],
                    ]],
                    ['type' => 'tableRow', 'content' => [
                        ['type' => 'tableCell', 'attrs' => ['colwidth' => [250]], 'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Syarat Daftar']]],
                        ]],
                        ['type' => 'tableCell', 'attrs' => ['colwidth' => [360]], 'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Daftar DFO']]],
                            ['type' => 'bulletList', 'content' => [
                                ['type' => 'listItem', 'content' => [
                                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Item pertama']]],
                                ]],
                            ]],
                        ]],
                    ]],
                ]],
            ],
        ];

        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
            'content' => $content,
            'content_text' => Meeting::contentToText($content),
        ]);

        $docx = $this->actingAs($notulis)->get(route('meetings.export.word', $meeting));

        $docx->assertOk();
        $docx->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringStartsWith('PK', $docx->getContent());
    }

    public function test_word_export_uses_landscape_for_wide_meeting_table(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $headers = array_map(fn (string $title) => [
            'type' => 'tableHeader',
            'attrs' => ['colwidth' => [150]],
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $title]]]],
        ], ['Point Diskusi', 'Keterangan', 'Action Plan', 'Skala Prioritas', 'Divisi', 'PIC', 'Deadline', 'Output']);
        $content = [
            'type' => 'doc',
            'content' => [[
                'type' => 'table',
                'content' => [[
                    'type' => 'tableRow',
                    'content' => $headers,
                ]],
            ]],
        ];

        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
            'content' => $content,
            'content_text' => Meeting::contentToText($content),
        ]);

        $response = $this->actingAs($notulis)->get(route('meetings.export.word', $meeting));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'mom_docx_test_');
        file_put_contents($path, $response->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $documentXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('w:orient="landscape"', $documentXml);
    }

    public function test_word_export_keeps_portrait_for_narrow_content(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
            'content_text' => 'Rapat membahas peningkatan layanan.',
        ]);

        $response = $this->actingAs($notulis)->get(route('meetings.export.word', $meeting));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'mom_docx_test_');
        file_put_contents($path, $response->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $documentXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('w:orient="portrait"', $documentXml);
    }

    public function test_word_export_lists_only_present_attendees_grouped_by_division(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $division = Division::factory()->create(['name' => 'Information Technology']);
        $present = User::factory()->create(['name' => 'Peserta Hadir', 'division_id' => $division->id]);
        $absent = User::factory()->create(['name' => 'Peserta Tidak Hadir', 'division_id' => $division->id]);
        $invited = User::factory()->create(['name' => 'Peserta Belum Diabsen', 'division_id' => $division->id]);

        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        foreach ([[$present, 'present'], [$absent, 'absent'], [$invited, 'invited']] as [$user, $attendance]) {
            $meeting->participants()->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'attendance' => $attendance,
            ]);
        }

        $response = $this->actingAs($notulis)->get(route('meetings.export.word', $meeting));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'mom_docx_test_');
        file_put_contents($path, $response->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $documentXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('Information Technology (Peserta Hadir)', $documentXml);
        $this->assertStringNotContainsString('Peserta Tidak Hadir', $documentXml);
        $this->assertStringNotContainsString('Peserta Belum Diabsen', $documentXml);
    }

    public function test_manual_approver_name_is_saved_and_used_in_edit_prop_and_exports(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => 'draft',
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), ['approver_name' => 'dr. Ayu Dwinanti'])
            ->assertOk();

        $meeting->refresh();
        $this->assertSame('dr. Ayu Dwinanti', $meeting->approver_name);

        $this->actingAs($notulis)
            ->get(route('meetings.edit', $meeting))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Edit')
                ->where('meeting.approver_name', 'dr. Ayu Dwinanti')
                ->where('approverName', 'dr. Ayu Dwinanti')
            );

        $response = $this->actingAs($notulis)->get(route('meetings.export.word', $meeting));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'mom_docx_test_');
        file_put_contents($path, $response->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $documentXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('dr. Ayu Dwinanti', $documentXml);

        $meeting->load(['creator:id,name', 'approvedBy:id,name', 'participants.user:id,name,job_title', 'actionItems']);
        $html = view('exports.meeting-minutes-pdf', [
            'meeting' => $meeting,
            'contentHtml' => '',
            'nomor' => '01/I/TI/2026',
            'logoPath' => public_path('company-logo.png'),
            'hasTable' => false,
            'hasResultHeading' => false,
            'hasAgendaHeading' => false,
        ])->render();

        $this->assertStringContainsString('dr. Ayu Dwinanti', $html);
    }

    public function test_unrelated_user_cannot_export_restricted_meeting(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($outsider)
            ->get(route('meetings.export.pdf', $meeting))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->get(route('meetings.export.word', $meeting))
            ->assertForbidden();
    }

    public function test_official_meeting_pdf_view_contains_company_format_sections(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $meeting->load(['creator:id,name', 'approvedBy:id,name', 'participants.user:id,name,job_title', 'actionItems']);

        $html = view('exports.meeting-minutes-pdf', [
            'meeting' => $meeting,
            'contentHtml' => '<h2>Agenda Pembahasan</h2><ol><li>Agenda</li></ol><h2>Hasil Rapat</h2><table><tr><td>Contoh</td></tr></table>',
            'nomor' => '01/I/TI/2026',
            'logoPath' => public_path('company-logo.png'),
            'hasTable' => true,
            'hasResultHeading' => true,
            'hasAgendaHeading' => true,
        ])->render();

        $this->assertStringContainsString('NOTULENSI RAPAT', $html);
        $this->assertStringContainsString('Nomor Notulensi: 01/I/TI/2026', $html);
        $this->assertStringContainsString('Agenda Pembahasan', $html);
        $this->assertStringContainsString('Dibuat Oleh:', $html);
        $this->assertStringContainsString('Disetujui Oleh:', $html);
        $this->assertStringContainsString('Dilarang mengubah format notulensi', $html);
    }

    public function test_official_meeting_pdf_uses_the_selected_notetaker_name(): void
    {
        $creator = User::factory()->create(['role' => 'notulis', 'name' => 'Admin Sistem']);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'notetaker_name' => 'Tika',
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $meeting->load(['creator:id,name', 'approvedBy:id,name', 'participants.user:id,name,job_title', 'actionItems']);

        $html = view('exports.meeting-minutes-pdf', [
            'meeting' => $meeting,
            'contentHtml' => '',
            'nomor' => '01/I/TI/2026',
            'logoPath' => public_path('company-logo.png'),
            'hasTable' => false,
            'hasResultHeading' => false,
            'hasAgendaHeading' => false,
        ])->render();

        $this->assertStringContainsString('Tika', $html);
        $this->assertStringNotContainsString('Admin Sistem', $html);
    }

    public function test_official_meeting_pdf_includes_notetaker_and_approver_job_titles(): void
    {
        $creator = User::factory()->create(['role' => 'notulis', 'name' => 'Admin Sistem']);
        $notetaker = User::factory()->create(['role' => 'notulis', 'name' => 'Tika', 'job_title' => 'Notulis Senior']);
        $approver = User::factory()->create(['role' => 'manager', 'name' => 'Budi', 'job_title' => 'Manajer Operasional']);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'notetaker_id' => $notetaker->id,
            'notetaker_name' => $notetaker->name,
            'approver_id' => $approver->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $meeting->load([
            'creator:id,name,job_title',
            'notetaker:id,name,job_title',
            'approver:id,name,job_title',
            'approvedBy:id,name,job_title',
            'participants.user:id,name,job_title',
            'actionItems',
        ]);

        $html = view('exports.meeting-minutes-pdf', [
            'meeting' => $meeting,
            'contentHtml' => '',
            'nomor' => '01/I/TI/2026',
            'logoPath' => public_path('company-logo.png'),
            'hasTable' => false,
            'hasResultHeading' => false,
            'hasAgendaHeading' => false,
        ])->render();

        $this->assertStringContainsString('Tika', $html);
        $this->assertStringContainsString('Notulis Senior', $html);
        $this->assertStringContainsString('Budi', $html);
        $this->assertStringContainsString('Manajer Operasional', $html);
    }

    public function test_pdf_can_be_opened_inline_for_printing(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $response = $this->actingAs($notulis)->get(route('meetings.export.pdf', [
            'meeting' => $meeting->id,
            'inline' => 1,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('inline', (string) $response->headers->get('content-disposition'));
    }

    public function test_official_pdf_view_renders_agenda_from_meeting_field(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open->value,
            'agenda' => "Agenda pertama\nAgenda kedua",
        ]);
        $meeting->load(['creator:id,name', 'approvedBy:id,name', 'participants.user:id,name,job_title', 'actionItems', 'division.head:id,name']);

        $html = view('exports.meeting-minutes-pdf', [
            'meeting' => $meeting,
            'contentHtml' => '<table><tr><td>Contoh</td></tr></table>',
            'nomor' => '01/I/TI/2026',
            'logoPath' => public_path('company-logo.png'),
            'hasTable' => true,
            'hasResultHeading' => false,
            'hasAgendaHeading' => false,
        ])->render();

        $this->assertStringContainsString('AGENDA PEMBAHASAN', $html);
        $this->assertStringContainsString('Agenda pertama', $html);
        $this->assertStringContainsString('Agenda kedua', $html);
        $this->assertStringContainsString('HASIL RAPAT', $html);
    }
}
