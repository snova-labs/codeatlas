<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderPlaced;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/** Queued, with an explicit queue and connection, paired by type-hint. */
final class SendOrderConfirmation implements ShouldQueue
{
    public string $queue = 'emails';

    public string $connection = 'redis';

    public function handle(OrderPlaced $event): void
    {
        //
    }

    public function failed(OrderPlaced $event, Throwable $e): void
    {
        //
    }
}
