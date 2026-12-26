<?php

declare(strict_types=1);

namespace App\Listeners;

/**
 * Synchronous listener with no type-hint of its own: only the provider's
 * $listen array says what it handles.
 */
class UpdateOrderStatistics
{
    public function handle($event): void
    {
        //
    }
}
