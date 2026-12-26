<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\SendInvoice;

class OrderController
{
    public function store(): void
    {
        SendInvoice::dispatch();
    }
}
