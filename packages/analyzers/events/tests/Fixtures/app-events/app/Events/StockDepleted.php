<?php

declare(strict_types=1);

namespace App\Events;

/** Has a listener, but nothing in the project dispatches it. */
final class StockDepleted
{
    public function __construct(public readonly string $sku) {}
}
