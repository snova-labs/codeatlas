<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\StockDepleted;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Listens to an event nothing dispatches. */
final class NotifyWarehouse implements ShouldQueue
{
    public function handle(StockDepleted $event): void
    {
        //
    }
}
