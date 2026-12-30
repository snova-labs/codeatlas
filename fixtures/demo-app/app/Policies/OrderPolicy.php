<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\Order;

class OrderPolicy
{
    /**
     * Grants an administrator every ability before any of them runs.
     */
    public function before(Customer $customer, string $ability): ?bool
    {
        return $customer->is_admin ? true : null;
    }

    public function viewAny(Customer $customer): bool
    {
        return true;
    }

    public function view(Customer $customer, Order $order): bool
    {
        return $customer->id === $order->customer_id;
    }

    public function create(Customer $customer): bool
    {
        return $customer->is_verified;
    }
}
