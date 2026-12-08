<?php

namespace App\Http\Controllers;

use App\Enums\Confidentiality;
use App\Mail\MeetingSharedMail;
use App\Models\Meeting;
use App\Models\MeetingShareInvite;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exports\MeetingExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class MeetingShareController extends Controller
{
    public function send(
        Request $request,
        Meeting $meeting,
        AuditLogger $audit,
        MeetingExportService $exporter,
    ): RedirectResponse {
        $this->authorize('share', $meeting);

        $isSecret = $meeting->confidentiality === Confidentiality::Secret;
        $requiresSharePassword = $isSecret && ! $meeting->isE2eEncrypted();
        $requiresConfirmation = in_array($meeting->confidentiality, [Confidentiality::Restricted, Confidentiality::Secret], true);

        $validated = $request->validate([
            'recipients' => ['required', 'string', 'max:1000'],
            'message' => ['nullable', 'string', 'max:2000'],
            'include_pdf' => ['boolean'],
            'confirm_share' => ['boolean'],
            'password' => [$requiresSharePassword ? 'required' : 'nullable', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        $emails = collect(explode(',', $validated['recipients']))
            ->map(fn (string $email) => trim($email))
            ->filter()
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            throw ValidationException::withMessages(['recipients' => 'Masukkan minimal satu alamat email.']);
        }

        if ($emails->count() > 10) {
            throw ValidationException::withMessages(['recipients' => 'Maksimal 10 penerima per pengiriman.']);
        }

        $invalid = $emails->filter(fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) === false);

        if ($invalid->isNotEmpty()) {
            throw ValidationException::withMessages([
                'recipients' => 'Alamat email tidak valid: '.$invalid->implode(', '),
            ]);
        }

        if ($requiresConfirmation && ! $request->boolean('confirm_share')) {
            throw ValidationException::withMessages([
                'confirm_share' => 'Konfirmasi bahwa penerima berhak menerima dokumen dengan label ini.',
            ]);
        }

        $recipientUsers = $requiresConfirmation
            ? User::query()
                ->whereIn(DB::raw('lower(email)'), $emails->map(fn (string $email) => strtolower($email))->all())
                ->where('is_active', true)
                ->get()
                ->keyBy(fn (User $user) => strtolower($user->email))
            : collect();

        if ($requiresSharePassword) {
            $missing = $emails->reject(fn (string $email) => $recipientUsers->has(strtolower($email)));

            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'recipients' => 'Penerima berikut belum memiliki akun aktif. Dokumen rahasia hanya dapat dibagikan ke pengguna terdaftar: '.$missing->implode(', '),
                ]);
            }

            $meeting->forceFill([
                'share_password_hash' => Hash::make($validated['password']),
                'share_password_set_at' => now(),
                'share_password_set_by' => $request->user()->id,
            ])->save();

            foreach ($emails as $email) {
                $recipient = $recipientUsers->get(strtolower($email));

                MeetingShareInvite::query()->updateOrCreate(
                    ['meeting_id' => $meeting->id, 'user_id' => $recipient->id],
                    ['invited_by' => $request->user()->id],
                );
            }

            $audit->log(
                'meeting.share_password_set',
                $meeting,
                'Mengatur password untuk berbagi dokumen rahasia',
                ['recipients' => $emails->all()],
                $meeting->id,
            );
        } elseif ($requiresConfirmation) {
            $unauthorized = $emails->filter(function (string $email) use ($meeting, $recipientUsers) {
                $user = $recipientUsers->get(strtolower($email));

                return ! $user || ! Meeting::query()->visibleTo($user)->whereKey($meeting->id)->exists();
            });

            if ($unauthorized->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'recipients' => 'Penerima berikut tidak terdaftar atau tidak memiliki akses ke dokumen ini: '.$unauthorized->implode(', '),
                ]);
            }
        }

        $includePdf = $request->boolean('include_pdf');

        if ($meeting->isE2eEncrypted() && $includePdf) {
            throw ValidationException::withMessages([
                'include_pdf' => 'Dokumen terenkripsi tidak dapat dilampirkan sebagai PDF.',
            ]);
        }

        $includePdf = $includePdf && ! $meeting->isE2eEncrypted() && ! $requiresSharePassword;
        $pdfFilename = $includePdf ? $exporter->filename($meeting, 'pdf') : null;
        $accessUrl = $requiresSharePassword
            ? route('meetings.share-unlock', $meeting)
            : route('meetings.show', $meeting);

        try {
            $pdfContent = $includePdf ? $exporter->pdf($meeting) : null;

            foreach ($emails as $email) {
                Mail::to($email)->send(new MeetingSharedMail(
                    $meeting,
                    $validated['message'] ?? null,
                    $includePdf,
                    $pdfContent,
                    $pdfFilename,
                    $request->user(),
                    $accessUrl,
                ));
            }
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Email gagal dikirim. Periksa konfigurasi email lalu coba lagi.');
        }

        $audit->log(
            'meeting.shared',
            $meeting,
            'Membagikan dokumen melalui email',
            [
                'recipients' => $emails->all(),
                'include_pdf' => $includePdf,
                'password_protected' => $requiresSharePassword,
            ],
            $meeting->id,
        );

        return back()->with('success', 'Dokumen dibagikan ke '.$emails->count().' alamat email.');
    }
}
