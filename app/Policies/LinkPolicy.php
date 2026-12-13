<?php

namespace App\Policies;

use App\Models\Link;
use App\Models\User;

// Laravel finds this policy by name (Link -> LinkPolicy), no need to register it
class LinkPolicy
{
    public function delete(User $user, Link $link): bool
    {
        return $link->user_id === $user->id; // links made while logged out have no owner, so nobody can delete them
    }
}
