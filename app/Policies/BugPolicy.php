<?php

namespace App\Policies;

use App\Enums\BugStatus;
use App\Models\Bug;
use App\Models\User;

class BugPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view_bugs');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Bug $bugs): bool
    {
        return $user->hasPermissionTo('view_bug')
            && ($user->isAdmin() || (int) $bugs->reporter_id === $user->id);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('create_bug');
    }

    /**
     * Determine whether the user can update the model.
     */
    /**
     * Reporters may only edit their own bug while it is still submitted and unpaid; triage belongs to admins.
     */
    public function update(User $user, Bug $bugs): bool
    {
        if (! $user->hasPermissionTo('update_bug')) {
            return false;
        }

        return $user->isAdmin()
            || ((int) $bugs->reporter_id === $user->id && $bugs->status === BugStatus::SUBMITTED && ! $bugs->is_paid);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Bug $bugs): bool
    {
        return $user->hasPermissionTo('delete_bug');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function deleteAny(User $user): bool
    {
        return $user->hasPermissionTo('delete_bug');
    }

    public function restoreAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Bug $bugs): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Bug $bugs): bool
    {
        return false;
    }
}
