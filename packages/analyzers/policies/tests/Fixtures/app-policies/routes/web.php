<?php

declare(strict_types=1);

use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');

// Authorized entirely by middleware: the comment policy is reached only
// this way, so an analyzer that read code alone would call it unchecked.
Route::delete('/comments/{comment}', [OrderController::class, 'archive'])
    ->middleware('can:delete,comment')
    ->name('comments.destroy');

Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])
    ->name('invoices.show');

// The fluent form of the same middleware. Nothing else authorizes tags,
// and no ability signature names the model, so TagPolicy is paired to
// App\Models\Tag by the naming convention alone.
Route::get('/tags', [OrderController::class, 'index'])
    ->can('viewAny', 'tag')
    ->name('tags.index');
