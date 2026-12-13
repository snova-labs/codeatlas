<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\OrderService;

class OrderController
{
    public function __construct(private readonly OrderService $orders) {}

    public function index()
    {
        return response()->json($this->orders->recent());
    }
}
