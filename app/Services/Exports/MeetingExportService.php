<?php

namespace App\Services\Exports;

use App\Enums\AttendanceStatus;
use App\Enums\DocumentType;
use App\Models\Meeting;
use App\Models\MeetingSignature;
use App\Services\MeetingNumberGenerator;
use App\Services\SignatureImageService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\SimpleType\Jc;

class MeetingExportService
{
    public function __construct(
        private readonly TiptapHtmlRenderer $renderer,
        private readonly MeetingNumberGenerator $numbers,
        private readonly SignatureImageService $signatureImages,
    ) {}

    public function pdf(Meeting $meeting): string
    {
        $this->prepareRuntime();
        $meeting = $this->prepare($meeting);
        $contentHtml = $this->renderer->render($meeting->content);
        $isMeetingMinutes = $meeting->document_type === DocumentType::Meeting;

        $html = view($isMeetingMinutes ? 'exports.meeting-minutes-pdf' : 'exports.meeting-pdf', [
            'meeting' => $meeting,
            'contentHtml' => $contentHtml,
            'nomor' => $this->effectiveNumber($meeting),
            'logoPath' => public_path('company-logo.png'),
            'hasTable' => str_contains($contentHtml, '<table'),
            'hasResultHeading' => stripos($contentHtml, 'hasil rapat') !== false,
            'hasAgendaHeading' => (bool) preg_match('/<h[1-3][^>]*>\s*Agenda/i', $contentHtml),
            'creatorSignature' => $this->signatureDataUri($meeting, MeetingSignature::ROLE_CREATOR),
            'approverSignature' => $this->signatureDataUri($meeting, MeetingSignature::ROLE_APPROVER),
        ])->render();

        $tempDir = storage_path('app/mpdf');

        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0777, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $this->hasWideTable($meeting->content) ? 'A4-L' : 'A4',
            'margin_left' => 16,
            'margin_right' => 16,
            'margin_top' => 18,
            'margin_bottom' => 18,
            'default_font' => 'dejavusans',
            'default_font_size' => 10,
            'packTableData' => true,
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);

        $logoPath = public_path('company-logo.png');

        if (is_file($logoPath)) {
            $mpdf->imageVars['momlogo'] = file_get_contents($logoPath);
        }

        $mpdf->SetTitle($meeting->title);
        $mpdf->SetAuthor($this->notetakerName($meeting));
        $mpdf->SetHTMLFooter(
            '<div style="border-top:1px solid #e2e7f0;padding-top:4px;font-size:8pt;color:#536079;">'
            .'Sistem Notulensi (Meet-Go) · Halaman {PAGENO} dari {nbpg}'
            .'</div>'
        );
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    public function docx(Meeting $meeting): string
    {
        $this->prepareRuntime();
        $meeting = $this->prepare($meeting);
        $contentHtml = $this->renderer->render($meeting->content, forWord: true);

        if ($meeting->document_type === DocumentType::Meeting) {
            return $this->docxMeetingMinutes($meeting, $contentHtml);
        }

        $word = new PhpWord;
        $word->setDefaultFontName('Segoe UI');
        $word->setDefaultFontSize(10);
        $word->getDocInfo()
            ->setTitle($meeting->title)
            ->setCreator($this->notetakerName($meeting))
            ->setDescription('Dokumen '.($meeting->document_type?->label() ?? 'Notulen'));

        $section = $word->addSection([
            'orientation' => $this->hasWideTable($meeting->content) ? 'landscape' : 'portrait',
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1000,
            'marginRight' => 1000,
        ]);

        $header = $section->addHeader();
        $header->addText('Sistem Notulensi (Meet-Go)', ['size' => 8, 'color' => '536079']);

        $footer = $section->addFooter();
        $footer->addPreserveText('Halaman {PAGE} dari {NUMPAGES}', ['size' => 8, 'color' => '536079'], ['alignment' => Jc::END]);

        $section->addText($this->esc($meeting->title), [
            'size' => 20,
            'bold' => true,
            'color' => '172033',
        ], ['spaceAfter' => 80]);

        $section->addText(
            $this->esc(($meeting->document_type?->label() ?? 'Notulen').' · '.($meeting->confidentiality?->label() ?? '-')),
            ['size' => 9, 'color' => '536079'],
            ['spaceAfter' => 180]
        );

        $meta = [
            ['Jenis dokumen', $meeting->document_type?->label() ?? '-'],
            ['Jadwal', $meeting->scheduled_at?->translatedFormat('d F Y H:i') ?? '-'],
            ['Divisi', $meeting->division?->name ?? '-'],
            ['Pembuat', $meeting->creator?->name ?? '-'],
            ['Status', $meeting->status?->label() ?? '-'],
            ['Kerahasiaan', $meeting->confidentiality?->label() ?? '-'],
        ];

        $table = $section->addTable(['borderSize' => 0, 'cellMargin' => 80]);
        $table->setWidth(9000);

        foreach ($meta as [$label, $value]) {
            $row = $table->addRow(null, ['cantSplit' => true]);
            $row->addCell(2300)->addText($this->esc($label), ['size' => 9, 'color' => '536079']);
            $row->addCell(6700)->addText($this->esc($value), ['size' => 9, 'color' => '172033', 'bold' => true]);
        }

        $section->addTextBreak(1);

        if (trim($contentHtml) !== '') {
            Html::addHtml($section, $contentHtml, false, false);
        }

        if ($meeting->participants->isNotEmpty()) {
            $section->addTitle('Peserta', 2);

            foreach ($meeting->participants as $participant) {
                $name = $participant->user?->name ?? $participant->name ?? $participant->email ?? '-';
                $attendance = $participant->attendance?->label() ?? '-';
                $section->addListItem($this->esc($name.' - '.$attendance), 0);
            }
        }

        if ($meeting->decisions->isNotEmpty()) {
            $section->addTitle('Keputusan', 2);

            foreach ($meeting->decisions as $decision) {
                $section->addListItem($this->esc($decision->content), 0);
            }
        }

        if ($meeting->actionItems->isNotEmpty()) {
            $section->addTitle('Action Item', 2);

            $taskTable = $section->addTable([
                'borderSize' => 4,
                'borderColor' => 'E2E7F0',
                'cellMargin' => 60,
            ]);
            $taskTable->setWidth(9000);

            $headerRow = $taskTable->addRow();
            foreach (['Tugas', 'PIC', 'Divisi', 'Tenggat', 'Status'] as $heading) {
                $headerRow->addCell(1800, ['bgColor' => '2456C7'])->addText($this->esc($heading), [
                    'size' => 8,
                    'bold' => true,
                    'color' => 'FFFFFF',
                ]);
            }

            foreach ($meeting->actionItems as $item) {
                $row = $taskTable->addRow();
                $row->addCell(3000)->addText($this->esc($item->titleFor(auth()->user())), ['size' => 8]);
                $row->addCell(1600)->addText($this->esc($item->pic?->name ?? $item->pic_name ?? '-'), ['size' => 8]);
                $row->addCell(1400)->addText($this->esc($item->division?->name ?? '-'), ['size' => 8]);
                $row->addCell(1200)->addText($this->esc($item->due_date?->format('d M Y') ?? '-'), ['size' => 8]);
                $row->addCell(1000)->addText($this->esc($item->status?->label() ?? '-'), ['size' => 8]);
            }
        }

        $temp = tempnam(sys_get_temp_dir(), 'mom_export_');
        $path = $temp.'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($path);
        $content = (string) file_get_contents($path);

        @unlink($path);
        @unlink($temp);

        return $content;
    }

    private function docxMeetingMinutes(Meeting $meeting, string $contentHtml): string
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Segoe UI');
        $word->setDefaultFontSize(9);
        $word->getDocInfo()
            ->setTitle($meeting->title)
            ->setCreator($this->notetakerName($meeting))
            ->setDescription('Notulensi Rapat');

        $section = $word->addSection([
            'orientation' => $this->hasWideTable($meeting->content) ? 'landscape' : 'portrait',
            'marginTop' => 700,
            'marginBottom' => 700,
            'marginLeft' => 800,
            'marginRight' => 800,
        ]);

        $footer = $section->addFooter();
        $footer->addPreserveText(
            'Sistem Notulensi (Meet-Go) · Halaman {PAGE} dari {NUMPAGES}',
            ['size' => 8, 'color' => '536079'],
            ['alignment' => Jc::END]
        );

        $headerTable = $section->addTable([
            'borderSize' => 4,
            'borderColor' => '4B5563',
            'cellMargin' => 80,
        ]);
        $headerTable->setWidth(9600);

        $headerRow = $headerTable->addRow(null, ['cantSplit' => true]);
        $logoCell = $headerRow->addCell(2200, ['valign' => 'center', 'bgColor' => 'FFFFFF']);
        $logoPath = public_path('company-logo.png');

        if (is_file($logoPath)) {
            $logoCell->addImage($logoPath, [
                'width' => 120,
                'height' => 75,
                'alignment' => Jc::CENTER,
            ]);
        }

        $titleCell = $headerRow->addCell(7400, ['bgColor' => 'FDF3D7', 'valign' => 'center']);
        $titleCell->addText('NOTULENSI RAPAT', ['size' => 16, 'bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $titleCell->addText(
            'Nomor Notulensi: '.$this->effectiveNumber($meeting),
            ['size' => 8.5, 'color' => 'B91C1C'],
            ['alignment' => Jc::CENTER]
        );

        $participantEntries = $meeting->participants
            ->map(function ($participant) {
                $name = trim((string) ($participant->user?->name ?? $participant->name ?? $participant->email ?? ''));

                if ($name === '') {
                    return null;
                }

                $status = $participant->attendance;

                return [
                    'name' => $name,
                    'division' => $participant->user?->division?->name ?? 'Tanpa Divisi',
                    'status_value' => $status?->value ?? AttendanceStatus::Invited->value,
                ];
            })
            ->filter()
            ->values();

        $divisionLines = $participantEntries
            ->groupBy('division')
            ->map(fn ($rows, $division) => "{$division} (".$rows->pluck('name')->implode(', ').')')
            ->values();

        $statusLine = collect([AttendanceStatus::Present, AttendanceStatus::Excused, AttendanceStatus::Absent, AttendanceStatus::Invited])
            ->map(function (AttendanceStatus $status) use ($participantEntries) {
                $names = $participantEntries
                    ->where('status_value', $status->value)
                    ->pluck('name')
                    ->implode(', ');

                return $names !== '' ? $status->label().' ('.$names.')' : null;
            })
            ->filter()
            ->implode(', ');

        $participantLines = $divisionLines
            ->concat($statusLine !== '' ? [$statusLine] : [])
            ->values()
            ->all();

        $metadata = [
            ['Topik', $meeting->title],
            ['Tanggal', $meeting->scheduled_at?->translatedFormat('l, d F Y H:i') ?? '-'],
            ['Peserta', $participantLines !== [] ? $participantLines : ['-']],
        ];

        $metaTable = $section->addTable([
            'borderSize' => 4,
            'borderColor' => '4B5563',
            'cellMargin' => 60,
        ]);
        $metaTable->setWidth(9600);

        foreach ($metadata as [$label, $value]) {
            $row = $metaTable->addRow(null, ['cantSplit' => true]);
            $row->addCell(1500, ['bgColor' => 'E5E7EB'])->addText($this->esc($label), ['size' => 8.5, 'bold' => true]);
            $valueCell = $row->addCell(8100);

            foreach ((array) $value as $line) {
                $valueCell->addText($this->esc((string) $line), ['size' => 8.5]);
            }
        }

        $section->addTextBreak(1);

        $hasAgendaHeading = (bool) preg_match('/<h[1-3][^>]*>\s*Agenda/i', $contentHtml);

        if (! $hasAgendaHeading) {
            $section->addText('AGENDA PEMBAHASAN', ['size' => 10, 'bold' => true], ['spaceAfter' => 60]);

            $agendaLines = collect(preg_split('/\r\n|\r|\n/', (string) $meeting->agenda))
                ->map(fn (string $line) => trim($line))
                ->filter()
                ->values();

            if ($agendaLines->isEmpty()) {
                $agendaLines = collect(['', '', '']);
            }

            $agendaTable = $section->addTable([
                'borderSize' => 4,
                'borderColor' => '4B5563',
                'cellMargin' => 40,
            ]);
            $agendaTable->setWidth(9600);

            foreach ($agendaLines as $index => $line) {
                $row = $agendaTable->addRow();
                $row->addCell(500, ['bgColor' => 'FDF3D7'])->addText((string) ($index + 1), ['size' => 8, 'bold' => true], ['alignment' => Jc::CENTER]);
                $row->addCell(9100)->addText($this->esc((string) $line), ['size' => 8.5]);
            }

            $section->addTextBreak(1);
        }

        if (stripos($contentHtml, 'hasil rapat') === false) {
            $section->addText('HASIL RAPAT', ['size' => 10, 'bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 60]);
        }

        if (trim($contentHtml) !== '') {
            Html::addHtml($section, $contentHtml, false, false);
        }

        if (! str_contains($contentHtml, '<table') && $meeting->actionItems->isNotEmpty()) {
            $section->addTitle('Action Item', 2);

            $taskTable = $section->addTable([
                'borderSize' => 4,
                'borderColor' => '4B5563',
                'cellMargin' => 40,
            ]);
            $taskTable->setWidth(9600);

            $headerRow = $taskTable->addRow();
            $headings = ['Point Diskusi', 'Keterangan', 'Action Plan', 'Skala Prioritas', 'Divisi', 'PIC', 'Deadline', 'Output'];
            $widths = [1100, 1900, 1200, 850, 1000, 1000, 950, 1000];

            foreach ($headings as $index => $heading) {
                $headerRow->addCell($widths[$index], ['bgColor' => 'FDF3D7'])->addText(
                    $this->esc($heading),
                    ['size' => 7.5, 'bold' => true],
                    ['alignment' => Jc::CENTER]
                );
            }

            foreach ($meeting->actionItems as $item) {
                $row = $taskTable->addRow();
                $values = [
                    $item->titleFor(auth()->user()),
                    $item->descriptionFor(auth()->user()) ?? '-',
                    $item->titleFor(auth()->user()),
                    $item->priority?->label() ?? '-',
                    $item->division?->name ?? '-',
                    $item->pic?->name ?? $item->pic_name ?? '-',
                    $item->due_date?->format('d M Y') ?? '-',
                    $item->notesFor(auth()->user()) ?? $item->status?->label() ?? '-',
                ];

                foreach ($values as $index => $value) {
                    $row->addCell($widths[$index])->addText($this->esc((string) $value), ['size' => 7.5]);
                }
            }
        }

        $signatureBlock = $section->addTable([
            'borderSize' => 0,
            'cellMargin' => 0,
        ]);
        $signatureBlock->setWidth(9600);
        $signatureBlockRow = $signatureBlock->addRow(null, ['cantSplit' => true]);
        $signatureBlockCell = $signatureBlockRow->addCell(9600);

        $signatureTable = $signatureBlockCell->addTable([
            'borderSize' => 4,
            'borderColor' => '4B5563',
            'cellMargin' => 80,
        ]);
        $signatureTable->setWidth(9600);

        $signatureHeader = $signatureTable->addRow(null, ['cantSplit' => true]);
        $creatorHeader = $signatureHeader->addCell(4800, ['bgColor' => 'E5E7EB']);
        $creatorHeader->addText('Dibuat Oleh:', ['size' => 8.5, 'bold' => true]);
        $creatorHeader->addText('(wajib diisi tanda tangan notulis)', ['size' => 7, 'italic' => true, 'color' => '4B5563']);

        $approverHeader = $signatureHeader->addCell(4800, ['bgColor' => 'E5E7EB']);
        $approverHeader->addText('Disetujui Oleh:', ['size' => 8.5, 'bold' => true]);
        $approverHeader->addText('(tanda tangan pimpinan sudah mengetahui & approval)', ['size' => 7, 'italic' => true, 'color' => '4B5563']);

        $signatureRow = $signatureTable->addRow(null, ['cantSplit' => true]);
        $creatorCell = $signatureRow->addCell(4800);
        $creatorSignaturePath = $this->signaturePath($meeting, MeetingSignature::ROLE_CREATOR);

        if ($creatorSignaturePath) {
            $creatorCell->addImage($creatorSignaturePath, ['width' => 200, 'alignment' => Jc::CENTER]);
        } else {
            $creatorCell->addText(' ');
            $creatorCell->addText(' ');
        }

        $creatorCell->addText($this->esc($this->notetakerName($meeting)), ['size' => 8.5, 'bold' => true]);
        $creatorCell->addText('Notulis', ['size' => 8, 'color' => '4B5563']);
        $creatorCell->addText('(wajib diisi nama penyusun notulen)', ['size' => 7, 'italic' => true, 'color' => '4B5563']);

        $approverCell = $signatureRow->addCell(4800);
        $approverSignaturePath = $this->signaturePath($meeting, MeetingSignature::ROLE_APPROVER);

        if ($approverSignaturePath) {
            $approverCell->addImage($approverSignaturePath, ['width' => 200, 'alignment' => Jc::CENTER]);
        } else {
            $approverCell->addText(' ');
            $approverCell->addText(' ');
        }

        $approverCell->addText($this->esc($meeting->approver?->name ?? $meeting->approvedBy?->name ?? config('app.default_approver_name')), ['size' => 8.5, 'bold' => true]);

        $signatureBlockCell->addText(
            'Notes: Dilarang mengubah format notulensi yang telah disetujui oleh Pimpinan.',
            ['size' => 8, 'italic' => true, 'color' => '374151'],
            ['spaceBefore' => 80]
        );

        $temp = tempnam(sys_get_temp_dir(), 'mom_export_');
        $path = $temp.'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($path);
        $content = (string) file_get_contents($path);

        @unlink($path);
        @unlink($temp);

        return $content;
    }

    private function prepareRuntime(): void
    {
        if ((int) ini_get('max_execution_time') !== 0) {
            @set_time_limit(600);
        }

        if (ini_get('memory_limit') !== '-1') {
            @ini_set('memory_limit', '2048M');
        }

        @ini_set('pcre.backtrack_limit', '50000000');
        @ini_set('pcre.recursion_limit', '1000000');
    }

    private function hasWideTable(?array $content, int $columns = 7): bool
    {
        if (! is_array($content)) {
            return false;
        }

        if (($content['type'] ?? null) === 'table') {
            $firstRow = $content['content'][0] ?? null;

            if (is_array($firstRow) && count($firstRow['content'] ?? []) >= $columns) {
                return true;
            }
        }

        foreach ($content['content'] ?? [] as $child) {
            if (is_array($child) && $this->hasWideTable($child, $columns)) {
                return true;
            }
        }

        return false;
    }

    private function notetakerName(Meeting $meeting): string
    {
        return $meeting->notetaker_name ?: ($meeting->creator?->name ?? 'Notulis');
    }

    public function filename(Meeting $meeting, string $extension): string
    {
        $base = Str::slug($meeting->title) ?: 'dokumen-'.$meeting->id;
        $date = $meeting->scheduled_at?->format('Ymd') ?? now()->format('Ymd');

        return "{$base}-{$date}.{$extension}";
    }

    private function prepare(Meeting $meeting): Meeting
    {
        return $meeting->loadMissing([
            'division:id,name,head_id',
            'division.head:id,name',
            'creator:id,name',
            'template:id,name',
            'participants.user:id,name,job_title,division_id',
            'participants.user.division:id,name',
            'approvedBy:id,name',
            'decisions.topic:id,name',
            'actionItems.pic:id,name',
            'actionItems.division:id,name',
            'tags',
            'signatures',
        ]);
    }

    private function signaturePath(Meeting $meeting, string $role): ?string
    {
        $signature = $meeting->signatures->firstWhere('role', $role);

        if (! $signature?->signature_path) {
            return null;
        }

        $path = $this->signatureImages->croppedPath($signature);

        if ($path === null) {
            return null;
        }

        $absolutePath = Storage::disk('local')->path($path);

        return is_file($absolutePath) ? $absolutePath : null;
    }

    private function signatureDataUri(Meeting $meeting, string $role): ?string
    {
        $signature = $meeting->signatures->firstWhere('role', $role);

        return $signature ? $this->signatureImages->dataUri($signature) : null;
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function effectiveNumber(Meeting $meeting): string
    {
        return $meeting->nomor_notulensi ?: $this->numbers->generate($meeting->division, $meeting->scheduled_at);
    }
}
