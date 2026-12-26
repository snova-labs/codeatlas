<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderPlaced;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued listener, paired to its event by the handle() type-hint — the
 * way Laravel's auto-discovery does it.
 */
class SendOrderReceipt implements ShouldQueue
{
    public string $queue = 'mail';

    public function handle(OrderPlaced $event): void
    {
        //
    }
}
