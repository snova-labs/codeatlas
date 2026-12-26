<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\OrderService;
use Illuminate\Http\Request;

class OrderController
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request)
    {
        return response()->json($this->orders->recent());
    }

    public function store(Request $request)
    {
        return response()->json($this->orders->place($request->all()));
    }
}
