<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Releases its lock once processing starts, unlike ShouldBeUnique — the
 * distinction that decides whether a crashed worker blocks it forever.
 */
class ReleaseStock implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    public function handle(): void
    {
        //
    }
}
