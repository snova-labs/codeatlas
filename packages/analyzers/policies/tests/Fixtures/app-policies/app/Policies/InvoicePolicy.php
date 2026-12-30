<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Paired to its model by the #[UsePolicy] attribute on Invoice. Every
 * check that reaches it reads a boolean and never throws, so nothing it
 * decides stops a request by itself.
 */
class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool
    {
        return $user->id === $invoice->user_id;
    }

    public function download(User $user, Invoice $invoice): bool
    {
        return $user->id === $invoice->user_id;
    }
}
