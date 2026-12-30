<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Registered in AuthServiceProvider's $policies, so its model is declared
 * rather than inferred. Declares a before() hook, which grants every
 * ability to an administrator before any of them runs.
 */
class OrderPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->is_admin ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    protected function sameTenant(User $user, Order $order): bool
    {
        return $user->tenant_id === $order->tenant_id;
    }
}
