<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\MeetingMemberExclusion;
use App\Models\User;

class MeetingMemberSyncService
{
    public function sync(Meeting $meeting): void
    {
        $divisionIds = $meeting->tags()
            ->where('type', 'division')
            ->pluck('target_id')
            ->filter()
            ->unique()
            ->values();

        $excludedUserIds = MeetingMemberExclusion::query()
            ->where('meeting_id', $meeting->id)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $desired = $divisionIds->isEmpty()
            ? collect()
            : User::query()
                ->whereIn('division_id', $divisionIds->all())
                ->where('is_active', true)
                ->when($excludedUserIds !== [], fn ($query) => $query->whereNotIn('id', $excludedUserIds))
                ->orderBy('name')
                ->get()
                ->keyBy('id');

        $participants = $meeting->participants()->get();

        foreach ($participants as $participant) {
            if ($participant->source !== 'division_mention' || ! $participant->user_id) {
                continue;
            }

            $userId = (int) $participant->user_id;

            if (in_array($userId, $excludedUserIds, true) || ! $desired->has($userId)) {
                $participant->delete();
            }
        }

        $existingUserIds = $meeting->participants()
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($desired as $userId => $user) {
            if (in_array((int) $userId, $existingUserIds, true)) {
                continue;
            }

            $meeting->participants()->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'attendance' => 'invited',
                'source' => 'division_mention',
            ]);
        }
    }
}
