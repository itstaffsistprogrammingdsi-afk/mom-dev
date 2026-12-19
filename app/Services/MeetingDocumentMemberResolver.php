<?php

namespace App\Services;

use App\Enums\Confidentiality;
use App\Enums\TagType;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Support\Collection;

class MeetingDocumentMemberResolver
{
    /**
     * Resolve active members of a document without bypassing confidentiality rules.
     *
     * @return Collection<int, User>
     */
    public function resolve(Meeting $meeting, ?User $exclude = null): Collection
    {
        $meeting->loadMissing(['participants', 'tags', 'admins', 'approvals']);

        $baseIds = collect([$meeting->created_by, $meeting->approved_by])
            ->merge($meeting->participants->pluck('user_id'))
            ->merge($meeting->admins->pluck('id'))
            ->merge($meeting->approvals->pluck('user_id'))
            ->filter()
            ->unique();

        $personTagIds = $meeting->tags->where('type', TagType::Person)->pluck('target_id')->filter();
        $divisionTagIds = $meeting->tags->where('type', TagType::Division)->pluck('target_id')->filter();

        $taggedUserIds = collect();

        if ($meeting->confidentiality === Confidentiality::Open) {
            $taggedUserIds = $taggedUserIds->merge($personTagIds);

            if ($divisionTagIds->isNotEmpty()) {
                $taggedUserIds = $taggedUserIds->merge(
                    User::query()->whereIn('division_id', $divisionTagIds)->pluck('id'),
                );
            }
        } elseif ($meeting->confidentiality === Confidentiality::Division) {
            if ($divisionTagIds->isNotEmpty()) {
                $taggedUserIds = $taggedUserIds->merge(
                    User::query()->whereIn('division_id', $divisionTagIds)->pluck('id'),
                );
            }
        } elseif ($meeting->confidentiality === Confidentiality::Restricted) {
            $taggedUserIds = $taggedUserIds->merge($personTagIds);
        }

        $ids = $baseIds->merge($taggedUserIds)->filter()->unique();

        return User::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->when($exclude, fn ($query) => $query->whereKeyNot($exclude->id))
            ->orderBy('name')
            ->get();
    }
}
