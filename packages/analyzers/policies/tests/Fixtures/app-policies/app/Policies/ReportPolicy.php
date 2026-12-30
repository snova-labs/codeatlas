<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Guards no model: there is no Report model, and the name resolves to
 * nothing the scanner found. Its `view` backs a gate rather than a model
 * ability, which is how a policy class serves a gate.
 */
class ReportPolicy
{
    public function view(User $user): bool
    {
        return $user->is_admin;
    }
}
