<?php

declare(strict_types=1);

use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

    // Authorized by middleware alone: nothing in any class body mentions
    // the invoice policy.
    Route::get('/invoices/{invoice}', [OrderController::class, 'index'])
        ->middleware('can:view,invoice')
        ->name('invoices.show');

    Route::get('/reports', [OrderController::class, 'reports'])->name('reports.index');
});
