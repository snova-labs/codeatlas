<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Invoice;

/**
 * Model inferred from a static call in a method body -- used, never
 * declared.
 */
class InvoiceRepository
{
    public function outstanding(): array
    {
        return Invoice::query()->where('paid', false)->get();
    }
}
