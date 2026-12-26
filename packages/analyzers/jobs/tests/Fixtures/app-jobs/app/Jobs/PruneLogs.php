<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;

/** Nothing in the app dispatches this. */
class PruneLogs implements ShouldQueue
{
    public function handle(): void
    {
        //
    }
}
