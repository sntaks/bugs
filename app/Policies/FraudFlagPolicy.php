<?php

namespace App\Policies;

use App\Models\FraudFlag;
use App\Models\User;

class FraudFlagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, FraudFlag $fraudFlag): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, FraudFlag $fraudFlag): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, FraudFlag $fraudFlag): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function restore(User $user, FraudFlag $fraudFlag): bool
    {
        return $user->isAdmin();
    }

    public function restoreAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function forceDelete(User $user, FraudFlag $fraudFlag): bool
    {
        return $user->isAdmin();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
