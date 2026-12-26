<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/**
 * Broadcast event, dispatched from a service with the event() helper —
 * the other way an event reaches the graph, next to a model's
 * $dispatchesEvents.
 */
class OrderConfirmed implements ShouldBroadcast
{
    public function __construct(public readonly mixed $order) {}
}
