<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Customer;

/**
 * Model inferred from a declared property.
 */
class CustomerRepository
{
    protected $model = Customer::class;

    public function all(): array
    {
        return Customer::query()->get();
    }
}
