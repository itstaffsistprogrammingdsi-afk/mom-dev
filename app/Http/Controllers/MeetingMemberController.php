<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingMemberExclusion;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeetingMemberController extends Controller
{
    public function store(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $meeting);

        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
        ]);

        $user = User::query()->findOrFail($validated['user_id']);

        MeetingMemberExclusion::query()
            ->where('meeting_id', $meeting->id)
            ->where('user_id', $user->id)
            ->delete();

        $participant = $meeting->participants()->where('user_id', $user->id)->first();

        if ($participant) {
            if ($participant->source !== 'manual') {
                $participant->update(['source' => 'manual']);
            }
        } else {
            $meeting->participants()->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'attendance' => 'invited',
                'source' => 'manual',
            ]);
        }

        $audit->log(
            'meeting.member_added',
            $meeting,
            'Menambahkan anggota dokumen',
            ['user_id' => $user->id, 'name' => $user->name],
            $meeting->id,
        );

        return back()->with('success', 'Anggota dokumen ditambahkan.');
    }

    public function destroy(Request $request, Meeting $meeting, User $user, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $meeting);

        $participant = $meeting->participants()->where('user_id', $user->id)->first();

        if (! $participant) {
            return back()->with('error', 'Anggota tidak ditemukan pada dokumen ini.');
        }

        $source = $participant->source;
        $participant->delete();

        MeetingMemberExclusion::query()->updateOrCreate(
            ['meeting_id' => $meeting->id, 'user_id' => $user->id],
            ['division_id' => $user->division_id, 'excluded_by' => $request->user()->id],
        );

        $audit->log(
            'meeting.member_removed',
            $meeting,
            'Menghapus anggota dokumen',
            ['user_id' => $user->id, 'name' => $user->name, 'source' => $source],
            $meeting->id,
        );

        return back()->with('success', 'Anggota dokumen dihapus.');
    }
}
