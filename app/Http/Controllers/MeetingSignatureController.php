<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingSignature;
use App\Notifications\MeetingSignatureNotification;
use App\Services\AuditLogger;
use App\Services\MeetingDocumentMemberResolver;
use App\Services\MeetingTimelineService;
use App\Services\SignatureImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeetingSignatureController extends Controller
{
    public function store(
        Request $request,
        Meeting $meeting,
        string $role,
        AuditLogger $audit,
        MeetingTimelineService $timeline,
        MeetingDocumentMemberResolver $members,
    ): RedirectResponse {
        $role = $this->validatedRole($role);
        $this->authorize($role === MeetingSignature::ROLE_CREATOR ? 'signCreator' : 'signApprover', $meeting);

        if ($meeting->isLocked()) {
            throw ValidationException::withMessages([
                'signature' => 'Tanda tangan tidak dapat diubah pada notulen yang terkunci.',
            ]);
        }

        $validated = $request->validate([
            'signature' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $file = $validated['signature'];
        $path = $file->store("meeting-signatures/{$meeting->id}", 'local');
        $existing = $meeting->signatures()->where('role', $role)->first();

        $signature = $meeting->signatures()->updateOrCreate(
            ['role' => $role],
            [
                'signed_by' => $request->user()->id,
                'name' => $this->signatureName($meeting, $role),
                'signature_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'signed_at' => now(),
            ],
        );

        if ($existing && $existing->signature_path !== $path) {
            Storage::disk('local')->delete($existing->signature_path);
        }

        if ($role === MeetingSignature::ROLE_APPROVER) {
            $meeting->approvals()
                ->where('user_id', $request->user()->id)
                ->update([
                    'signature_path' => $path,
                    'signature_original_name' => $file->getClientOriginalName(),
                    'signed_at' => $signature->signed_at,
                ]);
        }

        $audit->log(
            'meeting.signature_uploaded',
            $signature,
            'Mengunggah tanda tangan '.$role,
            ['role' => $role],
            $meeting->id,
        );

        $roleLabel = $role === MeetingSignature::ROLE_CREATOR ? 'Notulis' : 'Pemberi Persetujuan';
        $signerName = $signature->name ?: ($role === MeetingSignature::ROLE_CREATOR ? 'Notulis' : 'Pemberi Persetujuan');
        $signedAt = $signature->signed_at?->toIso8601String() ?? now()->toIso8601String();

        $timeline->log(
            $meeting,
            'signature.signed',
            $request->user(),
            $signature,
            "{$signerName} menandatangani dokumen sebagai {$roleLabel}.",
            [
                'role' => $role,
                'signer_name' => $signerName,
                'signed_at' => $signedAt,
                'status' => 'signed',
            ],
        );

        $members->resolve($meeting, $request->user())->each(function ($member) use ($meeting, $signerName, $role, $signedAt) {
            $member->notify(new MeetingSignatureNotification($meeting, $signerName, $role, $signedAt));
        });

        return back()->with('success', 'Tanda tangan berhasil disimpan.');
    }

    public function destroy(
        Meeting $meeting,
        string $role,
        AuditLogger $audit,
        MeetingTimelineService $timeline,
    ): RedirectResponse {
        $role = $this->validatedRole($role);
        $this->authorize($role === MeetingSignature::ROLE_CREATOR ? 'signCreator' : 'signApprover', $meeting);

        if ($meeting->isLocked()) {
            throw ValidationException::withMessages([
                'signature' => 'Tanda tangan tidak dapat diubah pada notulen yang terkunci.',
            ]);
        }

        $signature = $meeting->signatures()->where('role', $role)->first();

        if (! $signature) {
            return back()->with('error', 'Tanda tangan tidak ditemukan.');
        }

        $signatureName = $signature->name;
        $signaturePath = $signature->signature_path;
        Storage::disk('local')->delete($signaturePath);
        $signature->delete();

        if ($role === MeetingSignature::ROLE_APPROVER) {
            $meeting->approvals()
                ->where('signature_path', $signaturePath)
                ->update([
                    'signature_path' => null,
                    'signature_original_name' => null,
                    'signed_at' => null,
                ]);
        }

        $audit->log(
            'meeting.signature_removed',
            null,
            'Menghapus tanda tangan '.$role,
            ['role' => $role],
            $meeting->id,
        );

        $timeline->log(
            $meeting,
            'signature.removed',
            null,
            null,
            ($signatureName ?: 'Tanda tangan').' dihapus dari dokumen.',
            ['role' => $role, 'signer_name' => $signatureName],
        );

        return back()->with('success', 'Tanda tangan dihapus.');
    }

    public function show(MeetingSignature $signature, SignatureImageService $images): StreamedResponse
    {
        $this->authorize('view', $signature->meeting);

        $path = $images->croppedPath($signature) ?? $signature->signature_path;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            $signature->original_name ?: 'tanda-tangan-'.$signature->role.'.png',
        );
    }

    private function validatedRole(string $role): string
    {
        abort_unless(in_array($role, MeetingSignature::ROLES, true), 404);

        return $role;
    }

    private function signatureName(Meeting $meeting, string $role): string
    {
        if ($role === MeetingSignature::ROLE_CREATOR) {
            return $meeting->notetaker_name ?: ($meeting->creator?->name ?? 'Notulis');
        }

        return $meeting->approver_name
            ?: ($meeting->approver?->name ?? (string) config('app.default_approver_name'));
    }
}
