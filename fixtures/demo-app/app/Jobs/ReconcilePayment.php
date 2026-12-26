<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The second link of the chain, and unique while it runs. */
class ReconcilePayment implements ShouldQueue, ShouldBeUnique
{
    public int $timeout = 90;

    public function handle(): void
    {
        //
    }
}
