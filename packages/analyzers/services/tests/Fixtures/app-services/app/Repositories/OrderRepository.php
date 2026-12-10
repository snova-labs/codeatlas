<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Order;

class OrderRepository
{
    public function create(array $data): Order
    {
        return new Order();
    }

    public function touch(Order $order): void
    {
        //
    }
}
