<?php

namespace App\Services;

use App\Enums\DocumentType;

class TemplateContentFactory
{
    /**
     * @return array<string, mixed>
     */
    public function default(DocumentType $type): array
    {
        $blocks = match ($type) {
            DocumentType::Meeting => $this->officialMeetingBlocks(),
            DocumentType::Proposal => $this->projectProposalBlocks(),
            DocumentType::Report => $this->monthlyReportBlocks(),
            DocumentType::Brochure => $this->productBrochureBlocks(),
            DocumentType::Other => $this->presentationOutlineBlocks(),
        };

        return [
            'type' => 'doc',
            'content' => $blocks,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function officialMeeting(): array
    {
        return $this->document($this->officialMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function dailyMeeting(): array
    {
        return $this->document($this->dailyMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function weeklyMeeting(): array
    {
        return $this->document($this->weeklyMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function divisionMeeting(): array
    {
        return $this->document($this->divisionMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function managementMeeting(): array
    {
        return $this->document($this->managementMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function crossDivisionMeeting(): array
    {
        return $this->document($this->crossDivisionMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function projectEvaluationMeeting(): array
    {
        return $this->document($this->projectEvaluationMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function budgetMeeting(): array
    {
        return $this->document($this->budgetMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function minutesOfMeeting(): array
    {
        return $this->document($this->minutesOfMeetingBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function meetingInvitation(): array
    {
        return $this->document($this->meetingInvitationBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function meetingChecklist(): array
    {
        return $this->document($this->meetingChecklistBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function projectProposal(): array
    {
        return $this->document($this->projectProposalBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function budgetProposal(): array
    {
        return $this->document($this->budgetProposalBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function monthlyReport(): array
    {
        return $this->document($this->monthlyReportBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function performanceReport(): array
    {
        return $this->document($this->performanceReportBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function productBrochure(): array
    {
        return $this->document($this->productBrochureBlocks());
    }

    /**
     * @return array<string, mixed>
     */
    public function presentationOutline(): array
    {
        return $this->document($this->presentationOutlineBlocks());
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    private function document(array $blocks): array
    {
        return [
            'type' => 'doc',
            'content' => $blocks,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dailyMeetingBlocks(): array
    {
        return [
            $this->note('Stand-up singkat: fokus pada progres, kendala, dan langkah berikutnya. Jaga agar tetap ringkas.'),
            $this->heading('Fokus Hari Ini'),
            $this->paragraph('Tuliskan tujuan utama yang harus selesai hari ini.'),
            $this->heading('Progres Sejak Stand-up Terakhir'),
            $this->bullets(['Pekerjaan yang selesai', 'Pekerjaan yang sedang berjalan', 'Pekerjaan yang tertunda']),
            $this->heading('Kendala dan Blocker'),
            $this->bullets(['Blocker pertama beserta dampaknya', 'Bantuan atau keputusan yang dibutuhkan']),
            $this->heading('Keputusan Cepat'),
            $this->orderedList(['Keputusan pertama', 'Keputusan kedua']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status'], [], 3),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function weeklyMeetingBlocks(): array
    {
        return [
            $this->note('Rangkum progres minggu ini, keputusan penting, risiko, dan rencana minggu depan.'),
            $this->heading('Ringkasan Minggu Ini'),
            $this->paragraph('Tuliskan tiga sampai lima poin utama yang perlu diketahui peserta.'),
            $this->heading('Pencapaian'),
            $this->bullets(['Pencapaian pertama', 'Pencapaian kedua', 'Pencapaian ketiga']),
            $this->heading('Kendala dan Risiko'),
            $this->bullets(['Kendala yang masih terbuka', 'Risiko yang perlu dipantau', 'Dampak bila tidak ditangani']),
            $this->heading('Keputusan'),
            $this->orderedList(['Keputusan pertama beserta alasannya', 'Keputusan kedua beserta alasannya']),
            $this->heading('Rencana Minggu Depan'),
            $this->bullets(['Prioritas pertama', 'Prioritas kedua', 'Kebutuhan dukungan']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status', 'Catatan'], [], 4),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function divisionMeetingBlocks(): array
    {
        return [
            $this->note('Gunakan template ini untuk rapat rutin divisi: progres, metrik, kendala, dan kebutuhan dukungan.'),
            $this->heading('Ringkasan Divisi'),
            $this->paragraph('Konteks singkat kondisi divisi saat ini.'),
            $this->heading('Metrik dan Pencapaian'),
            $this->table(['Indikator', 'Target', 'Realisasi', 'Status', 'Catatan'], [], 3),
            $this->heading('Isu Utama'),
            $this->bullets(['Isu pertama beserta dampaknya', 'Isu kedua beserta dampaknya']),
            $this->heading('Keputusan Divisi'),
            $this->orderedList(['Keputusan pertama', 'Keputusan kedua']),
            $this->heading('Kebutuhan Dukungan'),
            $this->bullets(['Dukungan dari divisi lain', 'Kebutuhan sumber daya', 'Keputusan yang menunggu manajemen']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status'], [], 4),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function managementMeetingBlocks(): array
    {
        return [
            $this->note('Rapat manajemen berfokus pada keputusan strategis, risiko, dan dampak lintas divisi.'),
            $this->heading('Konteks Strategis'),
            $this->paragraph('Jelaskan kondisi bisnis, tujuan rapat, dan keputusan yang perlu diambil.'),
            $this->heading('Agenda Manajemen'),
            $this->orderedList(['Agenda pertama', 'Agenda kedua', 'Agenda ketiga']),
            $this->heading('Keputusan Manajemen'),
            $this->orderedList(['Keputusan pertama beserta dasar pertimbangannya', 'Keputusan kedua beserta dasar pertimbangannya']),
            $this->heading('Risiko dan Mitigasi'),
            $this->table(['Risiko', 'Dampak', 'Mitigasi', 'PIC'], [], 3),
            $this->heading('Dampak Lintas Divisi'),
            $this->bullets(['Divisi yang terdampak', 'Perubahan proses atau kebijakan', 'Kebutuhan komunikasi']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status'], [], 4),
            $this->heading('Rencana Komunikasi'),
            $this->paragraph('Siapa yang perlu diberi tahu, melalui kanal apa, dan kapan.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function crossDivisionMeetingBlocks(): array
    {
        return [
            $this->note('Rapat lintas divisi perlu menegaskan tujuan bersama, dependensi, dan pemilik tindak lanjut.'),
            $this->heading('Tujuan Bersama'),
            $this->paragraph('Tuliskan hasil yang ingin dicapai bersama oleh seluruh divisi.'),
            $this->heading('Peran dan Kontribusi'),
            $this->table(['Divisi', 'Peran', 'Kontribusi'], [], 3),
            $this->heading('Dependensi Antar Divisi'),
            $this->table(['Dependensi', 'Pemilik', 'Dibutuhkan Oleh', 'Tenggat'], [], 3),
            $this->heading('Keputusan Bersama'),
            $this->orderedList(['Keputusan pertama', 'Keputusan kedua']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Divisi', 'Tenggat', 'Status'], [], 4),
            $this->heading('Eskalasi'),
            $this->bullets(['Hal yang perlu dieskalasi', 'Pihak yang perlu mengambil keputusan', 'Batas waktu eskalasi']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function projectEvaluationMeetingBlocks(): array
    {
        return [
            $this->note('Evaluasi proyek membandingkan target dengan realisasi, lalu menyepakati perbaikan.'),
            $this->heading('Status Proyek'),
            $this->paragraph('Tuliskan fase proyek saat ini, persentase penyelesaian, dan kondisi keseluruhan.'),
            $this->heading('Capaian dan Deviasi'),
            $this->table(['Aspek', 'Target', 'Realisasi', 'Deviasi', 'Penyebab'], [], 4),
            $this->heading('Pelajaran yang Dipetik'),
            $this->bullets(['Pelajaran pertama', 'Pelajaran kedua', 'Pelajaran ketiga']),
            $this->heading('Keputusan'),
            $this->orderedList(['Keputusan pertama', 'Keputusan kedua']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status'], [], 4),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function budgetMeetingBlocks(): array
    {
        return [
            $this->note('Gunakan template ini untuk membahas pagu, realisasi, permintaan anggaran, dan keputusan alokasi.'),
            $this->heading('Ringkasan Anggaran'),
            $this->paragraph('Tuliskan periode anggaran, pagu total, realisasi, dan posisi saldo.'),
            $this->heading('Realisasi dan Selisih'),
            $this->table(['Kategori', 'Pagu', 'Realisasi', 'Selisih', 'Catatan'], [], 4),
            $this->heading('Permintaan Anggaran'),
            $this->bullets(['Permintaan pertama beserta justifikasinya', 'Permintaan kedua beserta justifikasinya']),
            $this->heading('Keputusan Alokasi'),
            $this->orderedList(['Keputusan pertama', 'Keputusan kedua']),
            $this->heading('Risiko Anggaran'),
            $this->bullets(['Risiko kekurangan anggaran', 'Risiko keterlambatan realisasi']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status'], [], 4),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function minutesOfMeetingBlocks(): array
    {
        return [
            $this->heading('Dasar Pelaksanaan'),
            $this->paragraph('Tuliskan dasar, tujuan, dan ruang lingkup rapat.'),
            $this->heading('Agenda'),
            $this->orderedList(['Agenda pertama', 'Agenda kedua', 'Agenda ketiga']),
            $this->heading('Pembahasan'),
            $this->paragraph('Ringkas pembahasan utama dan pertimbangan yang muncul.'),
            $this->heading('Keputusan'),
            $this->orderedList(['Keputusan pertama', 'Keputusan kedua']),
            $this->heading('Tindak Lanjut'),
            $this->table(['Action Plan', 'PIC', 'Tenggat', 'Status'], [], 4),
            $this->heading('Penutup'),
            $this->paragraph('Tuliskan penutup dan hal yang perlu dilakukan setelah rapat.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function meetingInvitationBlocks(): array
    {
        return [
            $this->heading('Perihal'),
            $this->paragraph('Undangan rapat: tuliskan tujuan rapat dalam satu kalimat.'),
            $this->heading('Kepada'),
            $this->paragraph('Daftar peserta atau divisi yang diundang.'),
            $this->heading('Waktu dan Tempat'),
            $this->bullets(['Hari dan tanggal', 'Waktu mulai dan selesai', 'Lokasi atau tautan rapat']),
            $this->heading('Agenda'),
            $this->orderedList(['Agenda pertama', 'Agenda kedua', 'Agenda ketiga']),
            $this->heading('Catatan Persiapan'),
            $this->paragraph('Dokumen, data, atau hal yang perlu disiapkan sebelum rapat.'),
            $this->heading('Penutup'),
            $this->paragraph('Tuliskan penutup dan kontak narahubung.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function meetingChecklistBlocks(): array
    {
        return [
            $this->note('Centang setiap butir saat persiapan rapat berjalan.'),
            $this->heading('Sebelum Rapat'),
            $this->taskList(['Tentukan tujuan dan agenda rapat', 'Pilih peserta dan konfirmasi kehadiran', 'Siapkan materi dan data pendukung', 'Kirim undangan dan tautan rapat']),
            $this->heading('Saat Rapat'),
            $this->taskList(['Catat peserta yang hadir', 'Catat keputusan dan pertanyaan terbuka', 'Tentukan PIC dan tenggat tindak lanjut']),
            $this->heading('Setelah Rapat'),
            $this->taskList(['Bagikan notulen ke peserta', 'Simpan keputusan di dokumen resmi', 'Pantau tindak lanjut hingga selesai']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function projectProposalBlocks(): array
    {
        return [
            $this->note('Susun proposal secara ringkas: masalah, solusi, ruang lingkup, kebutuhan sumber daya, dan ukuran keberhasilan.'),
            $this->heading('Ringkasan Eksekutif'),
            $this->paragraph('Jelaskan proyek dalam dua sampai empat kalimat, termasuk manfaat utamanya.'),
            $this->heading('Latar Belakang dan Masalah'),
            $this->paragraph('Tuliskan konteks, masalah, dan alasan proyek ini diperlukan.'),
            $this->heading('Tujuan dan Indikator Keberhasilan'),
            $this->table(['Tujuan', 'Indikator', 'Target'], [], 3),
            $this->heading('Ruang Lingkup dan Deliverable'),
            $this->bullets(['Deliverable pertama', 'Deliverable kedua', 'Hal yang tidak termasuk dalam ruang lingkup']),
            $this->heading('Pendekatan dan Tahapan'),
            $this->orderedList(['Fase persiapan', 'Fase pelaksanaan', 'Fase evaluasi dan serah terima']),
            $this->heading('Tim dan Tanggung Jawab'),
            $this->table(['Peran', 'Nama', 'Tanggung Jawab'], [], 3),
            $this->heading('Timeline'),
            $this->table(['Fase', 'Aktivitas', 'Output', 'Tenggat'], [], 4),
            $this->heading('Anggaran'),
            $this->table(['Komponen', 'Volume', 'Satuan', 'Biaya', 'Catatan'], [], 4),
            $this->heading('Risiko dan Mitigasi'),
            $this->table(['Risiko', 'Dampak', 'Mitigasi', 'PIC'], [], 3),
            $this->heading('Kriteria Penerimaan'),
            $this->bullets(['Kriteria pertama', 'Kriteria kedua', 'Kriteria ketiga']),
            $this->heading('Penutup'),
            $this->paragraph('Ringkasan permintaan persetujuan atau langkah berikutnya.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function budgetProposalBlocks(): array
    {
        return [
            $this->note('Proposal anggaran harus menjelaskan kebutuhan, justifikasi, dampak, dan jadwal penggunaan.'),
            $this->heading('Ringkasan Permintaan'),
            $this->paragraph('Tuliskan total anggaran yang diminta dan tujuan penggunaannya.'),
            $this->heading('Latar Belakang'),
            $this->paragraph('Konteks kebutuhan, kondisi saat ini, dan alasan anggaran diperlukan.'),
            $this->heading('Rincian Anggaran'),
            $this->table(['Komponen', 'Volume', 'Satuan', 'Biaya', 'Justifikasi'], [], 5),
            $this->heading('Dampak dan Manfaat'),
            $this->bullets(['Manfaat pertama', 'Manfaat kedua', 'Dampak bila tidak dibiayai']),
            $this->heading('Jadwal Penggunaan'),
            $this->table(['Tahap', 'Kegiatan', 'Periode', 'Nominal'], [], 3),
            $this->heading('Risiko dan Mitigasi'),
            $this->table(['Risiko', 'Dampak', 'Mitigasi', 'PIC'], [], 3),
            $this->heading('Penutup'),
            $this->paragraph('Ringkasan permintaan persetujuan dan langkah berikutnya.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function monthlyReportBlocks(): array
    {
        return [
            $this->note('Laporan harus dapat dibaca cepat: ringkasan di depan, detail di belakang.'),
            $this->heading('Ringkasan Eksekutif'),
            $this->paragraph('Tuliskan inti laporan, pencapaian utama, dan keputusan yang perlu diambil.'),
            $this->heading('Cakupan dan Periode'),
            $this->paragraph('Konteks, periode, dan cakupan laporan.'),
            $this->heading('Kinerja Utama'),
            $this->table(['Indikator', 'Target', 'Realisasi', 'Status', 'Catatan'], [], 4),
            $this->heading('Pencapaian'),
            $this->bullets(['Pencapaian pertama', 'Pencapaian kedua', 'Pencapaian ketiga']),
            $this->heading('Kendala'),
            $this->bullets(['Kendala pertama beserta dampaknya', 'Kendala kedua beserta dampaknya']),
            $this->heading('Analisis'),
            $this->paragraph('Interpretasi data, penyebab, dan dampak terhadap tujuan.'),
            $this->heading('Rekomendasi'),
            $this->table(['Rekomendasi', 'PIC', 'Tenggat', 'Status'], [], 3),
            $this->heading('Rencana Bulan Depan'),
            $this->bullets(['Prioritas pertama', 'Prioritas kedua', 'Kebutuhan dukungan']),
            $this->heading('Lampiran'),
            $this->paragraph('Daftar data pendukung, tabel, atau tautan referensi.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function performanceReportBlocks(): array
    {
        return [
            $this->note('Gunakan laporan ini untuk evaluasi kinerja periodik yang berbasis data dan rencana pengembangan.'),
            $this->heading('Ringkasan Evaluasi'),
            $this->paragraph('Tuliskan kesimpulan utama evaluasi dan rekomendasi tindak lanjut.'),
            $this->heading('Metodologi'),
            $this->bullets(['Sumber data', 'Periode evaluasi', 'Kriteria penilaian']),
            $this->heading('Hasil Evaluasi'),
            $this->table(['Aspek', 'Target', 'Realisasi', 'Nilai', 'Catatan'], [], 4),
            $this->heading('Kekuatan'),
            $this->bullets(['Kekuatan pertama', 'Kekuatan kedua']),
            $this->heading('Area Pengembangan'),
            $this->bullets(['Area pertama beserta rencana perbaikannya', 'Area kedua beserta rencana perbaikannya']),
            $this->heading('Rencana Pengembangan'),
            $this->table(['Kegiatan', 'PIC', 'Tenggat', 'Indikator'], [], 3),
            $this->heading('Lampiran'),
            $this->paragraph('Data pendukung, dokumen penilaian, atau tautan referensi.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function productBrochureBlocks(): array
    {
        return [
            $this->note('Tulis materi promosi yang singkat, jelas, dan berorientasi manfaat.'),
            $this->heading('Headline'),
            $this->paragraph('Satu kalimat utama yang menjelaskan produk, layanan, atau program.'),
            $this->heading('Subheadline'),
            $this->paragraph('Kalimat pendukung yang memperjelas nilai utama.'),
            $this->heading('Masalah yang Diselesaikan'),
            $this->paragraph('Jelaskan masalah atau kebutuhan yang dialami target audiens.'),
            $this->heading('Solusi'),
            $this->paragraph('Jelaskan bagaimana produk atau program menjawab masalah tersebut.'),
            $this->heading('Keunggulan'),
            $this->bullets(['Manfaat pertama', 'Manfaat kedua', 'Manfaat ketiga']),
            $this->heading('Cocok Untuk'),
            $this->bullets(['Segmen pertama', 'Segmen kedua', 'Segmen ketiga']),
            $this->heading('Cara Kerja'),
            $this->orderedList(['Langkah pertama', 'Langkah kedua', 'Langkah ketiga']),
            $this->heading('Bukti dan Testimoni'),
            $this->paragraph('Tambahkan data, pencapaian, atau kutipan pelanggan.'),
            $this->heading('Call to Action'),
            $this->paragraph('Apa langkah berikutnya yang harus dilakukan pembaca?'),
            $this->heading('Kontak'),
            $this->paragraph('Nama, email, telepon, atau tautan yang dapat dihubungi.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function presentationOutlineBlocks(): array
    {
        return [
            $this->note('Gunakan kerangka ini untuk menyiapkan materi presentasi yang runtut dan mudah diikuti.'),
            $this->heading('Judul Presentasi'),
            $this->paragraph('Tuliskan judul dan pesan utama presentasi.'),
            $this->heading('Tujuan Presentasi'),
            $this->bullets(['Tujuan pertama', 'Tujuan kedua', 'Keputusan yang diharapkan']),
            $this->heading('Agenda'),
            $this->orderedList(['Pembuka', 'Konteks', 'Poin utama', 'Rekomendasi', 'Tanya jawab']),
            $this->heading('Konteks'),
            $this->paragraph('Latar belakang dan data yang perlu dipahami audiens.'),
            $this->heading('Poin Utama'),
            $this->orderedList(['Poin pertama beserta bukti', 'Poin kedua beserta bukti', 'Poin ketiga beserta bukti']),
            $this->heading('Rekomendasi'),
            $this->bullets(['Rekomendasi pertama', 'Rekomendasi kedua']),
            $this->heading('Tanya Jawab'),
            $this->paragraph('Siapkan pertanyaan yang mungkin muncul dan jawabannya.'),
            $this->heading('Penutup'),
            $this->paragraph('Ringkas pesan utama dan langkah berikutnya.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function officialMeetingBlocks(): array
    {
        return [
            $this->officialResultTable(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function officialResultTable(): array
    {
        $headers = [
            ['Point Diskusi', ''],
            ['Keterangan', ''],
            ['Action Plan', ''],
            ['Skala Prioritas', 'High Priority / Medium Priority / Low Priority. Diisi Pimpinan Rapat atau saat rapat.'],
            ['Divisi', 'Pilih satu atau lebih divisi dari daftar.'],
            ['PIC', 'Bisa diisi lebih dari satu penanggung jawab.'],
            ['Deadline', 'Diisi Pimpinan Rapat atau berdasarkan kesepakatan rapat.'],
            ['Output', 'Dapat berupa aturan, laporan, dan sebagainya.'],
        ];
        $widths = [250, 360, 250, 170, 150, 190, 150, 270];

        $headerRow = [
            'type' => 'tableRow',
            'content' => array_map(
                fn (array $header, int $index) => $this->tableCell($header[0], true, $header[1], $widths[$index] ?? 150),
                $headers,
                array_keys($headers),
            ),
        ];

        $emptyRow = [
            'type' => 'tableRow',
            'content' => array_map(fn () => $this->tableCell(''), $headers),
        ];

        return [
            'type' => 'table',
            'content' => [
                $headerRow,
                $emptyRow,
                $emptyRow,
                $emptyRow,
                $emptyRow,
                $emptyRow,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     * @return array<string, mixed>
     */
    private function table(array $headers, array $rows = [], int $emptyRows = 0): array
    {
        $headerRow = [
            'type' => 'tableRow',
            'content' => array_map(fn (string $header) => $this->tableCell($header, true), $headers),
        ];

        $bodyRows = [];

        foreach ($rows as $row) {
            $bodyRows[] = [
                'type' => 'tableRow',
                'content' => array_map(fn (string $cell) => $this->tableCell($cell), $row),
            ];
        }

        for ($index = 0; $index < $emptyRows; $index++) {
            $bodyRows[] = [
                'type' => 'tableRow',
                'content' => array_map(fn () => $this->tableCell(''), $headers),
            ];
        }

        return [
            'type' => 'table',
            'content' => [$headerRow, ...$bodyRows],
        ];
    }

    /**
     * @param  array<int, string>  $items
     * @return array<string, mixed>
     */
    private function taskList(array $items): array
    {
        return [
            'type' => 'taskList',
            'content' => array_map(fn (string $item) => [
                'type' => 'taskItem',
                'attrs' => ['checked' => false],
                'content' => [$this->paragraph($item)],
            ], $items),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tableCell(string $text, bool $header = false, string $guidance = '', ?int $width = null): array
    {
        $content = [$this->paragraph($text)];

        if ($guidance !== '') {
            $content[] = [
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'text',
                    'marks' => [['type' => 'italic']],
                    'text' => $guidance,
                ]],
            ];
        }

        $node = [
            'type' => $header ? 'tableHeader' : 'tableCell',
            'content' => $content,
        ];

        if ($width !== null) {
            $node['attrs'] = ['colwidth' => [$width]];
        }

        return $node;
    }

    /**
     * @param  array<int, string>  $items
     * @return array<string, mixed>
     */
    private function orderedList(array $items): array
    {
        return [
            'type' => 'orderedList',
            'content' => array_map(fn (string $item) => [
                'type' => 'listItem',
                'content' => [
                    $this->paragraph($item),
                ],
            ], $items),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array<int, string>
     */
    public function sectionTitles(?array $content): array
    {
        $titles = [];

        foreach ($content['content'] ?? [] as $node) {
            if (($node['type'] ?? null) === 'heading') {
                $text = $node['content'][0]['text'] ?? null;

                if (is_string($text) && $text !== '') {
                    $titles[] = $text;
                }
            }
        }

        return $titles;
    }

    /**
     * @return array<string, mixed>
     */
    private function heading(string $text): array
    {
        return [
            'type' => 'heading',
            'attrs' => ['level' => 2],
            'content' => [['type' => 'text', 'text' => $text]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paragraph(string $text = ''): array
    {
        return [
            'type' => 'paragraph',
            'content' => $text === '' ? [] : [['type' => 'text', 'text' => $text]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function note(string $text): array
    {
        return [
            'type' => 'paragraph',
            'content' => [[
                'type' => 'text',
                'marks' => [['type' => 'italic']],
                'text' => $text,
            ]],
        ];
    }

    /**
     * @param  array<int, string>  $items
     * @return array<string, mixed>
     */
    private function bullets(array $items): array
    {
        return [
            'type' => 'bulletList',
            'content' => array_map(fn (string $item) => [
                'type' => 'listItem',
                'content' => [[
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => $item]],
                ]],
            ], $items),
        ];
    }
}
