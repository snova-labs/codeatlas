<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    /**
     * Throws when denied: the lines after it cannot run unauthorized.
     * $order is typed, so the check resolves to the order policy.
     */
    public function show(Order $order)
    {
        $this->authorize('view', $order);

        return response()->json($order);
    }

    public function update(Request $request, Order $order)
    {
        $this->authorize('update', $order);

        return response()->json($order);
    }

    /**
     * Checks an ability no policy declares. Laravel falls through to
     * before() or denies; either way nothing here implements it.
     */
    public function archive(Order $order)
    {
        $this->authorize('archive', $order);

        return response()->noContent();
    }

    public function index()
    {
        if (Gate::denies('view-reports')) {
            abort(403);
        }

        return response()->json([]);
    }
}
