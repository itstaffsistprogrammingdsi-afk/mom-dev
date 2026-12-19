<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\MeetingPresence;
use App\Models\User;
use Illuminate\Support\Collection;

class MeetingPresenceService
{
    public const TTL_SECONDS = 45;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forMeeting(int $meetingId, ?int $currentUserId = null): array
    {
        $presences = MeetingPresence::query()
            ->with('user:id,name,avatar')
            ->where('meeting_id', $meetingId)
            ->where('last_seen_at', '>=', now()->subSeconds(self::TTL_SECONDS))
            ->orderByDesc('last_seen_at')
            ->get();

        return $this->mapPresences($presences, $currentUserId);
    }

    /**
     * @param  array<int, int>  $meetingIds
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function forMeetings(array $meetingIds, ?int $currentUserId = null): array
    {
        if ($meetingIds === []) {
            return [];
        }

        $presences = MeetingPresence::query()
            ->with('user:id,name,avatar')
            ->whereIn('meeting_id', $meetingIds)
            ->where('last_seen_at', '>=', now()->subSeconds(self::TTL_SECONDS))
            ->orderByDesc('last_seen_at')
            ->get();

        $grouped = [];

        foreach ($presences->groupBy('meeting_id') as $meetingId => $rows) {
            $grouped[(string) $meetingId] = $this->mapPresences($rows, $currentUserId);
        }

        return $grouped;
    }

    /**
     * @param  Collection<int, MeetingPresence>  $presences
     * @return array<int, array<string, mixed>>
     */
    private function mapPresences(Collection $presences, ?int $currentUserId): array
    {
        $byUser = [];

        foreach ($presences as $presence) {
            if (! $presence->user) {
                continue;
            }

            $userId = (int) $presence->user_id;
            $existing = $byUser[$userId] ?? null;

            if ($existing === null) {
                $byUser[$userId] = [
                    'user_id' => $userId,
                    'name' => $presence->user->name,
                    'avatar' => $presence->user->avatar,
                    'initials' => $this->initials($presence->user->name),
                    'status' => $presence->status,
                    'section' => $presence->section,
                    'context' => $presence->context ?? [],
                    'last_seen_at' => $presence->last_seen_at?->toIso8601String(),
                    'is_self' => $currentUserId !== null && $userId === $currentUserId,
                ];

                continue;
            }

            if ($presence->status === 'editing') {
                $byUser[$userId]['status'] = 'editing';
            }

            if ($presence->last_seen_at && (! $existing['last_seen_at'] || $presence->last_seen_at->toIso8601String() > $existing['last_seen_at'])) {
                $byUser[$userId]['last_seen_at'] = $presence->last_seen_at->toIso8601String();
                $byUser[$userId]['section'] = $presence->section ?? $byUser[$userId]['section'];
                $byUser[$userId]['context'] = $presence->context ?? $byUser[$userId]['context'];
            }
        }

        return array_values($byUser);
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }

    public function pruneStale(int $meetingId): void
    {
        MeetingPresence::query()
            ->where('meeting_id', $meetingId)
            ->where('last_seen_at', '<', now()->subMinutes(5))
            ->delete();
    }
}
