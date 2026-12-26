<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Broadcast event, declared public properties rather than promotion. */
final class OrderShipped implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public Order $order;

    public ?string $carrier;

    public static int $counter = 0;

    protected string $internal = 'hidden';

    public function __construct(Order $order, ?string $carrier = null)
    {
        $this->order = $order;
        $this->carrier = $carrier;
    }
}
