<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\InvoiceIssued;
use App\Events\OrderPlaced;
use App\Events\OrderShipped;
use App\Models\Order;
use Illuminate\Support\Facades\Event;

final class OrderService
{
    /** The helper form, plus a second dispatch of a different event. */
    public function place(Order $order): void
    {
        event(new OrderPlaced($order, 'REF-1'));
        event(new InvoiceIssued(1));
    }

    /** The static form, through the Dispatchable trait. */
    public function ship(Order $order): void
    {
        OrderShipped::dispatch($order, 'dhl');
    }

    /** The facade form, and a conditional dispatch of the same event. */
    public function reship(Order $order): void
    {
        Event::dispatch(new OrderShipped($order, 'ups'));
        OrderShipped::dispatchIf($order->exists, $order);
    }
}
