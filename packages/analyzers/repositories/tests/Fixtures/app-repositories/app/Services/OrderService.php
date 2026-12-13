<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OrderRepository;

class OrderService
{
    public function __construct(private readonly OrderRepository $orders) {}

    public function recent(): array
    {
        return $this->orders->recent();
    }
}
