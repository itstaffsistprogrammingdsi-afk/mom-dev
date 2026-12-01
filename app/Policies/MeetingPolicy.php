<?php

namespace App\Policies;

use App\Enums\Confidentiality;
use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Meeting $meeting): bool
    {
        return Meeting::query()->visibleTo($user)->whereKey($meeting->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->canWriteMinutes();
    }

    public function update(User $user, Meeting $meeting): bool
    {
        if ($meeting->isLocked() || ! $this->view($user, $meeting)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($meeting->isFinal()) {
            return false;
        }

        if ($user->isManager()) {
            return $meeting->created_by === $user->id || $this->managesDivision($user, $meeting);
        }

        return $meeting->created_by === $user->id || $user->canWriteMinutes();
    }

    public function finalize(User $user, Meeting $meeting): bool
    {
        return ! $meeting->isLocked()
            && $this->view($user, $meeting)
            && ($user->isAdmin()
                || $meeting->created_by === $user->id
                || $this->managesDivision($user, $meeting)
                || (! $user->isManager() && $user->canWriteMinutes()));
    }

    public function pushToTracko(User $user, Meeting $meeting): bool
    {
        if ($meeting->confidentiality === Confidentiality::Secret || $meeting->isLocked() || ! $this->view($user, $meeting)) {
            return false;
        }

        return $user->isAdmin()
            || $meeting->created_by === $user->id
            || $this->managesDivision($user, $meeting)
            || (! $user->isManager() && $user->canWriteMinutes());
    }

    public function share(User $user, Meeting $meeting): bool
    {
        if (! $this->view($user, $meeting)) {
            return false;
        }

        if (in_array($meeting->confidentiality, [Confidentiality::Restricted, Confidentiality::Secret], true)) {
            return $user->isAdmin()
                || $meeting->created_by === $user->id
                || $this->managesDivision($user, $meeting);
        }

        return $user->isAdmin()
            || $meeting->created_by === $user->id
            || $this->managesDivision($user, $meeting)
            || (! $user->isManager() && $user->canWriteMinutes());
    }

    public function changeConfidentiality(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting)
            && ($user->isAdmin() || $meeting->created_by === $user->id || $this->managesDivision($user, $meeting));
    }

    public function signCreator(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting)
            && ($user->isAdmin() || $meeting->created_by === $user->id);
    }

    public function signApprover(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting)
            && ($user->isAdmin() || $meeting->approver_id === $user->id);
    }

    public function lock(User $user, Meeting $meeting): bool
    {
        return $user->isAdmin() && $meeting->isFinal();
    }

    public function unlock(User $user, Meeting $meeting): bool
    {
        return $user->isAdmin() && $meeting->isLocked();
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $user->isAdmin();
    }

    private function managesDivision(User $user, Meeting $meeting): bool
    {
        return $user->isManager()
            && $meeting->division_id !== null
            && $user->managesDivision($meeting->division_id);
    }
}
