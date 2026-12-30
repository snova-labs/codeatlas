<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\Invoice;

/**
 * Nothing registers this policy and no attribute names its model: the
 * pairing comes from the type hint on every ability.
 */
class InvoicePolicy
{
    public function view(Customer $customer, Invoice $invoice): bool
    {
        return $customer->id === $invoice->customer_id;
    }

    public function download(Customer $customer, Invoice $invoice): bool
    {
        return $customer->id === $invoice->customer_id;
    }
}
