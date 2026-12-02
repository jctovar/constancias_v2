<?php

namespace App\Policies;

use App\Models\Signer;
use App\Models\User;

class SignerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Signer $signer): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Signer $signer): bool
    {
        return true;
    }

    public function delete(User $user, Signer $signer): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
