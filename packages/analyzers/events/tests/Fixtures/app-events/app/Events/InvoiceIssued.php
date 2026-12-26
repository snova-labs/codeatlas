<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched, but nothing listens to it. */
final class InvoiceIssued
{
    use Dispatchable;

    public function __construct(public readonly int $invoiceId) {}
}
