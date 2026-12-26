<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\OrderConfirmed;
use App\Jobs\ReconcilePayment;
use App\Jobs\SendOrderInvoice;
use App\Repositories\CustomerRepository;
use App\Repositories\OrderRepository;
use Illuminate\Support\Facades\Bus;

class OrderService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CustomerRepository $customers,
    ) {}

    /**
     * @return array<int, mixed>
     */
    public function recent(): array
    {
        return $this->orders->latest();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function place(array $attributes): mixed
    {
        $this->customers->touch($attributes['customer_id']);

        $order = $this->orders->create($attributes);

        event(new OrderConfirmed($order));

        Bus::chain([new SendOrderInvoice(), new ReconcilePayment()])->dispatch();

        return $order;
    }
}
