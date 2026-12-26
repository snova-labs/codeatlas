<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Order;
use App\Support\Contracts\OrderRepositoryInterface;

class OrderRepository implements OrderRepositoryInterface
{
    public function __construct(private readonly Order $model) {}

    /**
     * @return array<int, mixed>
     */
    public function latest(): array
    {
        return $this->model->newQuery()->latest()->limit(20)->get()->all();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): Order
    {
        return $this->model->newQuery()->create($attributes);
    }
}
