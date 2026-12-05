<?php

namespace Database\Seeders;

use App\Models\MeetingTemplate;
use App\Services\TemplateContentFactory;
use Illuminate\Database\Seeder;

class MeetingTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $factory = app(TemplateContentFactory::class);

        $templates = [
            [
                'name' => 'Notulen Resmi',
                'document_type' => 'meeting',
                'meeting_type' => 'weekly',
                'description' => 'Format resmi notulensi dengan tabel hasil rapat, keputusan, action plan, PIC, deadline, dan output.',
                'content' => $factory->officialMeeting(),
            ],
            [
                'name' => 'Rapat Harian (Daily Stand-up)',
                'document_type' => 'meeting',
                'meeting_type' => 'daily',
                'description' => 'Stand-up singkat: fokus hari ini, progres, blocker, keputusan cepat, dan tindak lanjut.',
                'content' => $factory->dailyMeeting(),
            ],
            [
                'name' => 'Rapat Mingguan Standar',
                'document_type' => 'meeting',
                'meeting_type' => 'weekly',
                'description' => 'Agenda, pencapaian, kendala, keputusan, rencana minggu depan, dan action plan mingguan.',
                'content' => $factory->weeklyMeeting(),
            ],
            [
                'name' => 'Rapat Divisi',
                'document_type' => 'meeting',
                'meeting_type' => 'division',
                'description' => 'Laporan progres divisi, metrik, isu utama, keputusan, kebutuhan dukungan, dan tindak lanjut.',
                'content' => $factory->divisionMeeting(),
            ],
            [
                'name' => 'Rapat Manajemen',
                'document_type' => 'meeting',
                'meeting_type' => 'management',
                'description' => 'Keputusan strategis, risiko, dampak lintas divisi, rencana komunikasi, dan tindak lanjut.',
                'content' => $factory->managementMeeting(),
            ],
            [
                'name' => 'Notulen Lintas Divisi',
                'document_type' => 'meeting',
                'meeting_type' => 'cross_division',
                'description' => 'Tujuan bersama, peran divisi, dependensi, keputusan bersama, eskalasi, dan tindak lanjut.',
                'content' => $factory->crossDivisionMeeting(),
            ],
            [
                'name' => 'Rapat Evaluasi Proyek',
                'document_type' => 'meeting',
                'meeting_type' => 'other',
                'description' => 'Evaluasi capaian versus target, deviasi, pelajaran yang dipetik, keputusan, dan perbaikan.',
                'content' => $factory->projectEvaluationMeeting(),
            ],
            [
                'name' => 'Rapat Anggaran',
                'document_type' => 'meeting',
                'meeting_type' => 'management',
                'description' => 'Pagu, realisasi, selisih, permintaan anggaran, keputusan alokasi, dan risiko anggaran.',
                'content' => $factory->budgetMeeting(),
            ],
            [
                'name' => 'Berita Acara Rapat',
                'document_type' => 'meeting',
                'meeting_type' => 'other',
                'description' => 'Dasar pelaksanaan, agenda, pembahasan, keputusan, tindak lanjut, dan penutup rapat.',
                'content' => $factory->minutesOfMeeting(),
            ],
            [
                'name' => 'Surat Undangan Rapat',
                'document_type' => 'other',
                'meeting_type' => 'other',
                'description' => 'Format undangan rapat dengan perihal, peserta, waktu, agenda, dan catatan persiapan.',
                'content' => $factory->meetingInvitation(),
            ],
            [
                'name' => 'Checklist Persiapan Rapat',
                'document_type' => 'other',
                'meeting_type' => 'other',
                'description' => 'Checklist sebelum, saat, dan setelah rapat agar tidak ada langkah yang terlewat.',
                'content' => $factory->meetingChecklist(),
            ],
            [
                'name' => 'Proposal Proyek',
                'document_type' => 'proposal',
                'meeting_type' => 'other',
                'description' => 'Usulan proyek lengkap: masalah, tujuan, ruang lingkup, tim, timeline, anggaran, risiko, dan kriteria penerimaan.',
                'content' => $factory->projectProposal(),
            ],
            [
                'name' => 'Proposal Anggaran',
                'document_type' => 'proposal',
                'meeting_type' => 'other',
                'description' => 'Permintaan anggaran dengan rincian biaya, justifikasi, dampak, jadwal penggunaan, dan mitigasi risiko.',
                'content' => $factory->budgetProposal(),
            ],
            [
                'name' => 'Laporan Bulanan',
                'document_type' => 'report',
                'meeting_type' => 'other',
                'description' => 'Laporan berkala dengan ringkasan eksekutif, kinerja utama, kendala, analisis, rekomendasi, dan rencana.',
                'content' => $factory->monthlyReport(),
            ],
            [
                'name' => 'Laporan Evaluasi Kinerja',
                'document_type' => 'report',
                'meeting_type' => 'other',
                'description' => 'Evaluasi kinerja berbasis data: metodologi, hasil, kekuatan, area pengembangan, dan rencana pengembangan.',
                'content' => $factory->performanceReport(),
            ],
            [
                'name' => 'Brosur Produk',
                'document_type' => 'brochure',
                'meeting_type' => 'other',
                'description' => 'Materi promosi lengkap: headline, masalah, solusi, keunggulan, cara kerja, bukti, dan call to action.',
                'content' => $factory->productBrochure(),
            ],
            [
                'name' => 'Materi Presentasi',
                'document_type' => 'other',
                'meeting_type' => 'other',
                'description' => 'Kerangka presentasi: tujuan, agenda, konteks, poin utama, rekomendasi, tanya jawab, dan penutup.',
                'content' => $factory->presentationOutline(),
            ],
        ];

        foreach ($templates as $data) {
            $template = MeetingTemplate::query()->firstOrNew(['name' => $data['name']]);

            $template->fill([
                'document_type' => $data['document_type'],
                'meeting_type' => $data['meeting_type'],
                'description' => $data['description'],
                'sections' => $factory->sectionTitles($data['content']),
                'content' => $data['content'],
                'is_active' => true,
            ]);

            $template->save();
        }
    }
}
