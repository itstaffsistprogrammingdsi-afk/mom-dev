<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\MeetingTimelineEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MeetingTimelineService
{
    public function log(
        Meeting $meeting,
        string $type,
        ?User $actor = null,
        ?Model $subject = null,
        ?string $summary = null,
        array $payload = [],
    ): MeetingTimelineEvent {
        return $meeting->timelineEvents()->create([
            'actor_id' => $actor?->id,
            'type' => $type,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'summary' => $summary !== null ? mb_substr($summary, 0, 500) : null,
            'payload' => $payload ?: null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(Meeting $meeting, int $limit = 50): array
    {
        return $meeting->timelineEvents()
            ->with('actor:id,name')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (MeetingTimelineEvent $event) => [
                'id' => $event->id,
                'type' => $event->type,
                'actor' => $event->actor ? ['id' => $event->actor->id, 'name' => $event->actor->name] : null,
                'summary' => $event->summary,
                'payload' => $event->payload ?? [],
                'created_at' => $event->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
