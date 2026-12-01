<?php

namespace App\Services\Tracko;

class TrackoBoardLocator
{
    /**
     * @param  array<int, array<string, mixed>>  $projects
     * @return array{workspace: array<string, mixed>, campaign: array<string, mixed>, board: array<string, mixed>}|null
     */
    public function find(array $projects, string $boardId): ?array
    {
        foreach ($projects as $workspace) {
            if (! is_array($workspace)) {
                continue;
            }

            foreach ($workspace['campaigns'] ?? [] as $campaign) {
                if (! is_array($campaign)) {
                    continue;
                }

                foreach ($campaign['boards'] ?? [] as $board) {
                    if (is_array($board) && (string) ($board['id'] ?? '') === $boardId) {
                        return [
                            'workspace' => $workspace,
                            'campaign' => $campaign,
                            'board' => $board,
                        ];
                    }
                }
            }
        }

        return null;
    }
}
