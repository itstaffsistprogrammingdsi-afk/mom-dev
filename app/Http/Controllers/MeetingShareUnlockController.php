<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MeetingShareUnlockController extends Controller
{
    public function show(Request $request, Meeting $meeting): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->can('view', $meeting)) {
            return redirect()->route('meetings.show', $meeting);
        }

        $this->ensureInvited($meeting, $user->id);

        abort_if(blank($meeting->share_password_hash), 403);

        $meeting->loadMissing(['division:id,name', 'creator:id,name']);

        return Inertia::render('Meetings/Unlock', [
            'meeting' => [
                'id' => $meeting->id,
                'title' => $meeting->title,
                'nomor_notulensi' => $meeting->nomor_notulensi,
                'confidentiality' => $meeting->confidentiality,
                'scheduled_at' => $meeting->scheduled_at?->toIso8601String(),
                'division' => $meeting->division?->only(['id', 'name']),
                'creator' => $meeting->creator?->only(['id', 'name']),
            ],
        ]);
    }

    public function store(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        $this->ensureInvited($meeting, $user->id);

        abort_if(blank($meeting->share_password_hash), 403);

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $key = "meeting-share-unlock:{$meeting->id}:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'password' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        if (! Hash::check($validated['password'], $meeting->share_password_hash)) {
            RateLimiter::hit($key, 60);

            $audit->log(
                'meeting.share_unlock_failed',
                $meeting,
                'Percobaan membuka dokumen rahasia dengan password salah',
                meetingId: $meeting->id,
            );

            throw ValidationException::withMessages([
                'password' => 'Password tidak cocok. Periksa kembali password dari pengirim.',
            ]);
        }

        RateLimiter::clear($key);

        DB::table('meeting_access')->insertOrIgnore([
            'meeting_id' => $meeting->id,
            'user_id' => $user->id,
            'source' => 'share',
        ]);

        $audit->log(
            'meeting.share_unlocked',
            $meeting,
            'Membuka akses dokumen rahasia dengan password',
            meetingId: $meeting->id,
        );

        return redirect()->route('meetings.show', $meeting)
            ->with('success', 'Akses dokumen dibuka.');
    }

    private function ensureInvited(Meeting $meeting, int $userId): void
    {
        abort_unless(
            $meeting->shareInvites()->where('user_id', $userId)->exists(),
            403,
        );
    }
}
