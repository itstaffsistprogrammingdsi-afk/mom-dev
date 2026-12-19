<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: "dejavusans", sans-serif;
            font-size: 9pt;
            line-height: 1.45;
            color: #111827;
        }

        .header-table,
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table td {
            border: 1px solid #4b5563;
            padding: 6px 8px;
            vertical-align: middle;
        }

        .logo-cell {
            width: 23%;
            text-align: center;
            background: #ffffff;
        }

        .logo-cell img {
            display: block;
            margin: 0 auto;
        }

        .logo-fallback {
            font-size: 16pt;
            font-weight: bold;
            color: #2456c7;
        }

        .logo-text {
            margin-top: 2px;
            font-size: 7.5pt;
            font-weight: bold;
            color: #374151;
            letter-spacing: 0.4px;
        }

        .title-cell {
            width: 77%;
            text-align: center;
            background: #fdf3d7;
        }

        .doc-title {
            font-size: 16pt;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        .doc-number {
            margin-top: 4px;
            font-size: 8.5pt;
            color: #b91c1c;
        }

        .info-table {
            margin-top: 6px;
        }

        .info-table th,
        .info-table td {
            border: 1px solid #4b5563;
            padding: 4px 6px;
            vertical-align: top;
            text-align: left;
            font-size: 8.5pt;
        }

        .info-table th {
            width: 16%;
            background: #e5e7eb;
            font-weight: bold;
        }

        .participant-summary {
            font-size: 8pt;
            line-height: 1.35;
        }

        .participant-group + .participant-group,
        .participant-status-line {
            margin-top: 1px;
        }

        .participant-division {
            font-weight: bold;
        }

        .attendance-status {
            font-weight: bold;
        }

        .attendance-present {
            color: #15803d;
        }

        .attendance-absent {
            color: #b91c1c;
        }

        .attendance-excused {
            color: #b45309;
        }

        .attendance-invited {
            color: #4b5563;
        }

        .section-heading {
            margin: 12px 0 5px;
            padding: 4px 6px;
            border: 1px solid #4b5563;
            background: #fdf3d7;
            text-align: center;
            font-size: 10pt;
            font-weight: bold;
            letter-spacing: 0.4px;
        }

        .agenda-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 2px;
        }

        .agenda-table td {
            border: 1px solid #4b5563;
            padding: 4px 6px;
            font-size: 8.5pt;
            vertical-align: top;
        }

        .agenda-number {
            width: 6%;
            background: #e5e7eb;
            text-align: center;
            font-weight: bold;
        }

        .content {
            font-size: 8.7pt;
        }

        .content h1,
        .content h2,
        .content h3 {
            margin: 10px 0 5px;
            font-size: 10.5pt;
            line-height: 1.3;
            color: #111827;
        }

        .content p {
            margin: 0 0 5px;
        }

        .content ul,
        .content ol {
            margin: 0 0 6px 16px;
            padding: 0;
        }

        .content li {
            margin-bottom: 2px;
        }

        .content table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 8px;
            table-layout: fixed;
        }

        .content table thead {
            display: table-header-group;
        }

        .content table tr {
            page-break-inside: avoid;
        }

        .content th,
        .content td {
            border: 1px solid #4b5563;
            padding: 3px 4px;
            vertical-align: top;
            font-size: 7.8pt;
            overflow-wrap: break-word;
        }

        .content th {
            background: #fdf3d7;
            font-weight: bold;
            text-align: center;
        }

        .content th p {
            margin: 0;
        }

        .content th .table-heading,
        .content th .table-heading p {
            font-size: 8pt;
            font-weight: bold;
            line-height: 1.2;
        }

        .content th .table-subheading,
        .content th .table-subheading p {
            margin-top: 2px;
            font-size: 6.4pt;
            font-weight: normal;
            font-style: italic;
            line-height: 1.2;
            color: #4b5563;
        }

        .task-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 6px;
        }

        .task-table th,
        .task-table td {
            border: 1px solid #4b5563;
            padding: 4px;
            font-size: 7.8pt;
            vertical-align: top;
            text-align: left;
        }

        .task-table th {
            background: #fdf3d7;
            text-align: center;
        }

        .confidentiality {
            margin-top: 6px;
            border: 1px solid #b91c1c;
            background: #fee2e2;
            color: #7f1d1d;
            padding: 5px 7px;
            font-size: 8pt;
        }

        .signature-block {
            margin-top: 2px;
            page-break-inside: avoid;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }

        .signature-table td {
            border: 1px solid #4b5563;
            padding: 3px 7px;
            font-size: 8.5pt;
            vertical-align: top;
        }

        .signature-title {
            font-size: 8.5pt;
            font-weight: bold;
            line-height: 1.2;
        }

        .signature-slot {
            width: 100%;
            border-collapse: collapse;
        }

        .signature-table .signature-slot td {
            height: 32px;
            padding: 0;
            border: 0;
            text-align: center;
            vertical-align: middle;
        }

        .signature-image {
            max-height: 32px;
            max-width: 320px;
            vertical-align: middle;
        }

        .signature-name {
            font-size: 8.5pt;
            line-height: 1.2;
        }

        .signature-role {
            font-size: 7pt;
            font-weight: normal;
            line-height: 1.2;
            color: #4b5563;
        }

        .signature-hint {
            margin-top: 1px;
            font-size: 6.8pt;
            font-weight: normal;
            font-style: italic;
            color: #4b5563;
        }

        .muted {
            color: #4b5563;
        }

        .note {
            margin-top: 2px;
            font-size: 7.2pt;
            font-style: italic;
            color: #374151;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td class="logo-cell">
                @if ($logoPath && file_exists($logoPath))
                    <img src="var:momlogo" width="120" height="75" alt="Derma Semulia Indonesia">
                @else
                    <div class="logo-fallback">Meet-Go</div>
                @endif
            </td>
            <td class="title-cell">
                <div class="doc-title">NOTULENSI RAPAT</div>
                <div class="doc-number">Nomor Notulensi: {{ $nomor }}</div>
            </td>
        </tr>
    </table>

    <table class="info-table">
        <tr>
            <th>Topik</th>
            <td>{{ $meeting->title }}</td>
        </tr>
        <tr>
            <th>Tanggal</th>
            <td>{{ $meeting->scheduled_at?->translatedFormat('l, d F Y H:i') ?? '-' }}</td>
        </tr>
        <tr>
            <th>Peserta</th>
            <td>
                @php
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
                                'status_value' => $status?->value ?? 'invited',
                                'status_label' => $status?->label() ?? '-',
                            ];
                        })
                        ->filter()
                        ->values();
                    $divisionGroups = $participantEntries
                        ->groupBy('division')
                        ->map(fn ($rows, $division) => [
                            'label' => $division,
                            'names' => $rows->pluck('name')->implode(', '),
                        ])
                        ->values();
                    $statusGroups = collect([
                        \App\Enums\AttendanceStatus::Present,
                        \App\Enums\AttendanceStatus::Excused,
                        \App\Enums\AttendanceStatus::Absent,
                        \App\Enums\AttendanceStatus::Invited,
                    ])
                        ->map(fn (\App\Enums\AttendanceStatus $status) => [
                            'value' => $status->value,
                            'label' => $status->label(),
                            'names' => $participantEntries
                                ->where('status_value', $status->value)
                                ->pluck('name')
                                ->implode(', '),
                        ])
                        ->filter(fn (array $group) => $group['names'] !== '')
                        ->values();
                @endphp
                @if ($participantEntries->isEmpty())
                    -
                @else
                    <div class="participant-summary">
                        @foreach ($divisionGroups as $group)
                            <div class="participant-group">
                                <span class="participant-division">{{ $group['label'] }}</span> ({{ $group['names'] }})
                            </div>
                        @endforeach
                        @if ($statusGroups->isNotEmpty())
                            <div class="participant-status-line">
                                @foreach ($statusGroups as $group)
                                    <span class="attendance-status attendance-{{ $group['value'] }}">{{ $group['label'] }}</span> ({{ $group['names'] }})@if (! $loop->last), @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </td>
        </tr>
    </table>

    @if ($meeting->confidentiality?->value === 'secret' || $meeting->confidentiality?->value === 'restricted')
        <div class="confidentiality">
            Dokumen ini berlabel {{ $meeting->confidentiality?->label() }}. Jangan sebarkan tanpa izin pemilik dokumen.
        </div>
    @endif

    @if (! $hasAgendaHeading)
        <div class="section-heading">AGENDA PEMBAHASAN</div>
        @php
            $agendaLines = collect(preg_split('/\r\n|\r|\n/', (string) $meeting->agenda))
                ->map(fn ($line) => trim($line))
                ->filter()
                ->values();

            if ($agendaLines->isEmpty()) {
                $agendaLines = collect(['', '', '']);
            }
        @endphp
        <table class="agenda-table">
            @foreach ($agendaLines as $index => $line)
                <tr>
                    <td class="agenda-number">{{ $index + 1 }}</td>
                    <td>{{ $line }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if (! $hasResultHeading)
        <div class="section-heading">HASIL RAPAT</div>
    @endif

    <div class="content">
        {!! $contentHtml !!}
    </div>

    @if (! $hasTable && $meeting->actionItems->isNotEmpty())
        <div class="section-heading">ACTION ITEM</div>
        <table class="task-table">
            <colgroup>
                <col style="width: 12.22%;">
                <col style="width: 21.11%;">
                <col style="width: 13.33%;">
                <col style="width: 9.44%;">
                <col style="width: 11.11%;">
                <col style="width: 11.11%;">
                <col style="width: 10.56%;">
                <col style="width: 11.12%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Point Diskusi</th>
                    <th>Keterangan</th>
                    <th>Action Plan</th>
                    <th>Skala Prioritas</th>
                    <th>Divisi</th>
                    <th>PIC</th>
                    <th>Deadline</th>
                    <th>Output</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($meeting->actionItems as $item)
                    <tr>
                        <td>{{ $item->title }}</td>
                        <td>{{ $item->description ?? '-' }}</td>
                        <td>{{ $item->title }}</td>
                        <td>{{ $item->priority?->label() ?? '-' }}</td>
                        <td>{{ $item->division?->name ?? '-' }}</td>
                        <td>{{ $item->pic?->name ?? $item->pic_name ?? '-' }}</td>
                        <td>{{ $item->due_date?->format('d M Y') ?? '-' }}</td>
                        <td>{{ $item->notes ?? $item->status?->label() ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="signature-block">
        <table class="signature-table">
            <tr>
                <td style="width: 50%;">
                    <div class="signature-title">
                        Dibuat Oleh:
                        <span class="signature-hint">(wajib diisi tanda tangan notulis)</span>
                    </div>
                    <table class="signature-slot">
                        <tr>
                            <td>
                                @if ($creatorSignature ?? null)
                                    <img src="{{ $creatorSignature }}" alt="Tanda tangan notulis" class="signature-image">
                                @else
                                    &nbsp;
                                @endif
                            </td>
                        </tr>
                    </table>
                    <div class="signature-name">
                        <strong>{{ $meeting->notetaker_name ?: ($meeting->creator?->name ?? '-') }}</strong>
                        <span class="signature-role">Notulis <span class="signature-hint">(wajib diisi nama penyusun notulen)</span></span>
                    </div>
                </td>
                <td style="width: 50%;">
                    <div class="signature-title">
                        Disetujui Oleh:
                        <span class="signature-hint">(tanda tangan pimpinan sudah mengetahui &amp; approval)</span>
                    </div>
                    <table class="signature-slot">
                        <tr>
                            <td>
                                @if ($approverSignature ?? null)
                                    <img src="{{ $approverSignature }}" alt="Tanda tangan pimpinan" class="signature-image">
                                @else
                                    &nbsp;
                                @endif
                            </td>
                        </tr>
                    </table>
                    <div class="signature-name">
                        <strong>{{ $meeting->approver?->name ?? $meeting->approvedBy?->name ?? config('app.default_approver_name') }}</strong>
                        <span class="signature-role">Pemberi Persetujuan</span>
                    </div>
                </td>
            </tr>
        </table>

        <div class="note">Notes: Dilarang mengubah format notulensi yang telah disetujui oleh Pimpinan.</div>
    </div>
</body>
</html>
