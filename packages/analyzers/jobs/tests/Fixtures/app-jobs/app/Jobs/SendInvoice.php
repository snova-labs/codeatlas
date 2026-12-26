<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * The full set: queued, configured, batchable, with middleware.
 */
class SendInvoice implements ShouldQueue
{
    use Batchable;

    public string $queue = 'invoices';

    public string $connection = 'redis';

    public int $tries = 5;

    public int $timeout = 120;

    public array $backoff = [10, 30, 60];

    public function handle(): void
    {
        //
    }

    public function failed(): void
    {
        //
    }

    public function middleware(): array
    {
        return [new RateLimited('invoices'), new WithoutOverlapping()];
    }
}
