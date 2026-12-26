<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Unique, with a bare backoff Laravel accepts as a single value. */
class SettleOrder implements ShouldQueue, ShouldBeUnique
{
    public int $backoff = 15;

    public function handle(): void
    {
        //
    }
}
