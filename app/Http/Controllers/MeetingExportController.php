<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\AuditLogger;
use App\Services\Exports\MeetingExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MeetingExportController extends Controller
{
    public function pdf(Request $request, Meeting $meeting, MeetingExportService $exporter, AuditLogger $audit): Response
    {
        $this->authorize('view', $meeting);

        abort_if($meeting->isE2eEncrypted(), 403, 'Dokumen terenkripsi tidak dapat diekspor.');

        $audit->log('meeting.exported', $meeting, 'Mengekspor dokumen ke PDF', ['format' => 'pdf'], $meeting->id);

        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($exporter->pdf($meeting), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$exporter->filename($meeting, 'pdf').'"',
        ]);
    }

    public function docx(Meeting $meeting, MeetingExportService $exporter, AuditLogger $audit): Response
    {
        $this->authorize('view', $meeting);

        abort_if($meeting->isE2eEncrypted(), 403, 'Dokumen terenkripsi tidak dapat diekspor.');

        $audit->log('meeting.exported', $meeting, 'Mengekspor dokumen ke Word', ['format' => 'docx'], $meeting->id);

        return response($exporter->docx($meeting), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$exporter->filename($meeting, 'docx').'"',
        ]);
    }
}
