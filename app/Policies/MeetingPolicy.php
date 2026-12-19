<?php

namespace App\Policies;

use App\Enums\Confidentiality;
use App\Enums\MeetingEditRequestStatus;
use App\Enums\Permission;
use App\Models\Meeting;
use App\Models\User;
use App\Enums\UserRole;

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
        if ($user->branch_id !== null && ! $user->branch()->where('is_active', true)->exists()) {
            return false;
        }

        return $user->hasPermission(Permission::MeetingsCreate->value);
    }

    public function update(User $user, Meeting $meeting): bool
    {
        if ($meeting->isLocked() || ! $this->view($user, $meeting)) {
            return false;
        }

        if ($meeting->isFinal()) {
            return $user->hasPermission(Permission::MeetingsUpdateFinal->value);
        }

        if ($this->hasApprovedEditAccess($user, $meeting)) {
            return true;
        }

        if ($user->isAdmin()) {
            return $user->hasPermission(Permission::MeetingsCreate->value)
                || $user->hasPermission(Permission::MeetingsUpdateManaged->value);
        }

        if ($user->isManager()) {
            return $meeting->created_by === $user->id
                ? $user->hasPermission(Permission::MeetingsCreate->value)
                : ($user->hasPermission(Permission::MeetingsUpdateManaged->value) && $this->managesDivision($user, $meeting));
        }

        if ($user->isKepalaCabang()) {
            return $meeting->created_by === $user->id
                ? $user->hasPermission(Permission::MeetingsCreate->value)
                : ($user->hasPermission(Permission::MeetingsUpdateManaged->value) && $this->managesBranch($user, $meeting));
        }

        if ($user->isSpv()) {
            return $user->hasPermission(Permission::MeetingsCreate->value)
                && ($meeting->created_by === $user->id
                    || ($meeting->division_id !== null && (int) $meeting->division_id === (int) $user->division_id));
        }

        return $user->hasPermission(Permission::MeetingsCreate->value);
    }

    public function finalize(User $user, Meeting $meeting): bool
    {
        return ! $meeting->isLocked()
            && $this->view($user, $meeting)
            && $user->hasPermission(Permission::MeetingsFinalize->value)
            && ($user->isAdmin()
                || $meeting->created_by === $user->id
                || $this->managesDivision($user, $meeting)
                || $this->managesBranch($user, $meeting)
                || (! $user->isManager() && ! $user->isKepalaCabang() && ! $user->isSpv() && $user->hasPermission(Permission::MeetingsCreate->value)));
    }

    public function pushToTracko(User $user, Meeting $meeting): bool
    {
        if ($meeting->isE2eEncrypted()) {
            return false;
        }

        if ($meeting->confidentiality === Confidentiality::Secret || $meeting->isLocked() || ! $this->view($user, $meeting)) {
            return false;
        }

        return $user->hasPermission(Permission::MeetingsPushTracko->value)
            && ($user->isAdmin()
                || $meeting->created_by === $user->id
                || $this->managesDivision($user, $meeting)
                || $this->managesBranch($user, $meeting)
                || ($user->isSpv() && ($meeting->created_by === $user->id || (int) $meeting->division_id === (int) $user->division_id))
                || (! $user->isManager() && ! $user->isKepalaCabang() && ! $user->isSpv() && $user->hasPermission(Permission::MeetingsCreate->value)));
    }

    public function requestEdit(User $user, Meeting $meeting): bool
    {
        if ($meeting->isFinal() || $meeting->isLocked()) {
            return false;
        }

        return $this->view($user, $meeting)
            && ! $this->update($user, $meeting)
            && $meeting->created_by !== $user->id;
    }

    public function reviewEditRequest(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting)
            && ($meeting->created_by === $user->id || $user->isSuperAdmin());
    }

    public function share(User $user, Meeting $meeting): bool
    {
        if (! $this->view($user, $meeting) || ! $user->hasPermission(Permission::MeetingsShare->value)) {
            return false;
        }

        if (in_array($meeting->confidentiality, [Confidentiality::Restricted, Confidentiality::Secret], true)) {
            return $user->isAdmin()
                || $meeting->created_by === $user->id
                || $this->managesDivision($user, $meeting)
                || $this->managesBranch($user, $meeting);
        }

        return $user->isAdmin()
            || $meeting->created_by === $user->id
            || $this->managesDivision($user, $meeting)
            || $this->managesBranch($user, $meeting)
            || ($user->isSpv() && ($meeting->created_by === $user->id || (int) $meeting->division_id === (int) $user->division_id))
            || (! $user->isManager() && ! $user->isKepalaCabang() && ! $user->isSpv() && $user->hasPermission(Permission::MeetingsCreate->value));
    }

    public function changeEncryptionPassword(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting)
            && ($user->isAdmin() || $meeting->created_by === $user->id);
    }

    public function changeConfidentiality(User $user, Meeting $meeting): bool
    {
        return $this->view($user, $meeting)
            && ($meeting->created_by === $user->id
                || ($user->hasPermission(Permission::MeetingsChangeConfidentiality->value)
                    && ($user->isAdmin()
                        || $this->managesDivision($user, $meeting)
                        || $this->managesBranch($user, $meeting))));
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

    public function participateInCommunication(User $user, Meeting $meeting): bool
    {
        return $user->role !== UserRole::Reader && $this->view($user, $meeting);
    }

    public function participateInComment(User $user, Meeting $meeting): bool
    {
        return $user->role !== UserRole::Reader && $this->view($user, $meeting);
    }

    public function manageApprovers(User $user, Meeting $meeting): bool
    {
        return ! $meeting->isLocked()
            && $this->view($user, $meeting)
            && ($user->isAdmin()
                || $meeting->created_by === $user->id
                || $this->managesDivision($user, $meeting)
                || $this->managesBranch($user, $meeting));
    }

    public function manageAttendance(User $user, Meeting $meeting): bool
    {
        if ($meeting->isLocked() || ! $this->view($user, $meeting)) {
            return false;
        }

        if ($user->isAdmin()) {
            return $user->hasPermission(Permission::MeetingsCreate->value)
                || $user->hasPermission(Permission::MeetingsUpdateFinal->value)
                || $user->hasPermission(Permission::MeetingsUpdateManaged->value);
        }

        if ($meeting->created_by === $user->id) {
            return $user->hasPermission(Permission::MeetingsCreate->value);
        }

        return $user->hasPermission(Permission::MeetingsUpdateManaged->value)
            && ($this->managesDivision($user, $meeting) || $this->managesBranch($user, $meeting));
    }

    public function lock(User $user, Meeting $meeting): bool
    {
        return $user->isAdmin()
            && $user->hasPermission(Permission::MeetingsLock->value)
            && $meeting->isFinal();
    }

    public function unlock(User $user, Meeting $meeting): bool
    {
        return $user->isAdmin()
            && $user->hasPermission(Permission::MeetingsLock->value)
            && $meeting->isLocked();
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $user->isAdmin()
            && $user->hasPermission(Permission::MeetingsDelete->value)
            && $this->view($user, $meeting);
    }

    private function hasApprovedEditAccess(User $user, Meeting $meeting): bool
    {
        return $meeting->editRequests()
            ->where('user_id', $user->id)
            ->where('status', MeetingEditRequestStatus::Approved->value)
            ->exists();
    }

    private function managesDivision(User $user, Meeting $meeting): bool
    {
        return $user->isManager()
            && $meeting->division_id !== null
            && $user->managesDivision($meeting->division_id);
    }

    private function managesBranch(User $user, Meeting $meeting): bool
    {
        return $user->isKepalaCabang()
            && $user->branch_id !== null
            && $meeting->division()
                ->where('branch_id', $user->branch_id)
                ->exists();
    }
}
