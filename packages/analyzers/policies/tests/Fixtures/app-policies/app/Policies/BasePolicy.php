<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Abstract, so nothing checks it directly and it is not counted as an
 * unchecked rule.
 */
abstract class BasePolicy
{
    abstract public function view(User $user): bool;
}
