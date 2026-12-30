<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderController
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Order::class);

        return response()->json($this->orders->recent());
    }

    public function show(Order $order)
    {
        $this->authorize('view', $order);

        return response()->json($order);
    }

    public function reports()
    {
        if (Gate::denies('view-reports')) {
            abort(403);
        }

        return response()->json($this->orders->recent());
    }

    public function store(Request $request)
    {
        return response()->json($this->orders->place($request->all()));
    }
}
