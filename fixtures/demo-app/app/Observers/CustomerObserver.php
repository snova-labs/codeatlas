<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Customer;

class CustomerObserver
{
    public function updated(Customer $customer): void {}
}
