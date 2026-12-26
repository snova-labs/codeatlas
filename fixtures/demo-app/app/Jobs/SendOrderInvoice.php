<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\OrderConfirmed;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued, configured, and dispatches an event of its own — so the graph
 * runs service → job → event, across three independent analyzers.
 */
class SendOrderInvoice implements ShouldQueue
{
    use Batchable;

    public string $queue = 'invoices';

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function handle(): void
    {
        event(new OrderConfirmed(null));
    }
}
