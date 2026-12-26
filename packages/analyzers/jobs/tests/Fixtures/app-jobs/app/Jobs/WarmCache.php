<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Implements ShouldQueue but is only ever dispatchSync'd, so it never
 * actually reaches a queue.
 */
class WarmCache implements ShouldQueue
{
    public function handle(): void
    {
        //
    }
}
