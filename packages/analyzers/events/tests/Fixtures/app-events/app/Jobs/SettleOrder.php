<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\OrderPlaced;
use App\Models\Order;
use Illuminate\Contracts\Events\Dispatcher;

final class SettleOrder
{
    public function __construct(private readonly Dispatcher $events) {}

    /** The instance form, through an injected dispatcher. */
    public function handle(Order $order): void
    {
        $this->events->dispatch(new OrderPlaced($order, 'REF-2'));
    }

    /** A variable, which cannot be resolved without running the app. */
    public function replay(object $event): void
    {
        $this->events->dispatch($event);
    }
}
