<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderPlaced;

/** Synchronous, paired by type-hint and confirmed by $listen. */
final class RecordOrderMetrics
{
    public function handle(OrderPlaced $event): void
    {
        //
    }
}
