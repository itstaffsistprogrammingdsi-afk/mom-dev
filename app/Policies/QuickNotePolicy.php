<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\QuickNote;
use App\Models\User;

class QuickNotePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, QuickNote $quickNote): bool
    {
        return QuickNote::query()->visibleTo($user)->whereKey($quickNote->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::QuickNotesCreate->value);
    }

    public function update(User $user, QuickNote $quickNote): bool
    {
        return $this->view($user, $quickNote)
            && ($user->hasPermission(Permission::QuickNotesManageAll->value) || $quickNote->user_id === $user->id);
    }

    public function delete(User $user, QuickNote $quickNote): bool
    {
        return $this->update($user, $quickNote);
    }

    public function respond(User $user, QuickNote $quickNote): bool
    {
        return $quickNote->mentions()->where('user_id', $user->id)->exists();
    }
}
