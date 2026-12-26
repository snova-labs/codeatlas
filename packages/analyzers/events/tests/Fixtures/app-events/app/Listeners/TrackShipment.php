<?php

declare(strict_types=1);

namespace App\Listeners;

/** No type-hint at all; wired only by the provider's $listen array. */
final class TrackShipment
{
    public function handle($event): void
    {
        //
    }
}
