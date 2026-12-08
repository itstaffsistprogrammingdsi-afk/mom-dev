<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\AuditLogger;
use App\Services\E2ePayloadValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MeetingEncryptionController extends Controller
{
    public function updatePassword(
        Request $request,
        Meeting $meeting,
        E2ePayloadValidator $validator,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('changeEncryptionPassword', $meeting);

        abort_unless($meeting->isE2eEncrypted(), 422, 'Dokumen ini tidak terenkripsi.');

        $validated = $request->validate([
            'current_wrapped_key' => ['required', 'string'],
            'wrapped_key' => ['required', 'string'],
            'kdf_salt' => ['required', 'string'],
            'kdf_iterations' => ['required', 'integer', 'between:100000,1000000'],
            'version' => ['required', 'integer', 'in:1'],
        ]);

        if (! hash_equals((string) $meeting->e2e_wrapped_key, $validated['current_wrapped_key'])) {
            throw ValidationException::withMessages([
                'current_wrapped_key' => 'Password dokumen sudah berubah. Muat ulang halaman lalu coba lagi.',
            ]);
        }

        $material = $validator->validateKeyMaterial($validated, '');

        $meeting->update([
            'e2e_wrapped_key' => $material['wrapped_key'],
            'e2e_kdf_salt' => $material['kdf_salt'],
            'e2e_kdf_iterations' => $material['kdf_iterations'],
            'e2e_version' => $material['version'],
        ]);

        $audit->log(
            'meeting.encryption_password_changed',
            $meeting,
            'Mengganti password dokumen',
            meetingId: $meeting->id,
        );

        return back()->with('success', 'Password dokumen diganti.');
    }

    public function unlocked(Request $request, Meeting $meeting, AuditLogger $audit): JsonResponse
    {
        $this->authorize('view', $meeting);

        abort_unless($meeting->isE2eEncrypted(), 422, 'Dokumen ini tidak terenkripsi.');

        $audit->log(
            'meeting.encryption_unlocked',
            $meeting,
            'Membuka dokumen terenkripsi',
            meetingId: $meeting->id,
        );

        return response()->json(['ok' => true]);
    }
}
