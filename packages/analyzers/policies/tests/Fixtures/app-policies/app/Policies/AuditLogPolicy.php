<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

/**
 * Written, never wired. Nothing registers it and nothing anywhere checks
 * an audit-log ability, so every rule in here is dead code that reads
 * exactly like working authorization.
 *
 * This is the finding the analyzer exists to make: it cannot be seen from
 * the policy, which is perfectly well formed, nor from the controllers,
 * which simply do not mention it.
 */
class AuditLogPolicy
{
    public function view(User $user, AuditLog $log): bool
    {
        return $user->is_admin;
    }

    public function delete(User $user, AuditLog $log): bool
    {
        return false;
    }
}
