<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Every ability here is class-level, so no signature names a model and
 * the pairing rests entirely on this class being called TagPolicy while
 * a Tag model exists. That is a guess, and the graph marks it as one.
 */
class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin;
    }
}
