<?php

namespace App\Services\Tracko;

use App\Models\User;

class TrackoUserLinker
{
    public function __construct(private TrackoClient $tracko) {}

    /**
     * @return array{linked: int, already: int, unmatched: int, candidates: int}
     */
    public function sync(User $actor): array
    {
        $candidates = $this->tracko->assignmentDirectory($actor);

        $byEmail = collect($candidates)
            ->filter(fn ($candidate) => is_array($candidate) && filled($candidate['email'] ?? null) && filled($candidate['id'] ?? null))
            ->keyBy(fn (array $candidate) => mb_strtolower(trim((string) $candidate['email'])));

        $linked = 0;
        $already = 0;
        $unmatched = 0;

        User::query()->orderBy('id')->chunkById(200, function ($users) use ($byEmail, &$linked, &$already, &$unmatched) {
            foreach ($users as $user) {
                $candidate = $byEmail->get(mb_strtolower(trim((string) $user->email)));

                if (! $candidate) {
                    $unmatched++;

                    continue;
                }

                $trackoUserId = (string) $candidate['id'];

                if ($user->tracko_user_id === $trackoUserId) {
                    $already++;

                    continue;
                }

                $user->forceFill([
                    'tracko_user_id' => $trackoUserId,
                    'tracko_linked_at' => now(),
                ])->save();

                $linked++;
            }
        });

        return [
            'linked' => $linked,
            'already' => $already,
            'unmatched' => $unmatched,
            'candidates' => $byEmail->count(),
        ];
    }
}
