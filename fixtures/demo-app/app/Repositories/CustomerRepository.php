<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Customer;

class CustomerRepository
{
    protected $model = Customer::class;

    public function touch(int $id): void
    {
        Customer::query()->whereKey($id)->update(['seen_at' => now()]);
    }
}
