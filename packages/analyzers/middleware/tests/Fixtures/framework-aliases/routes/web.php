<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Laravel's own aliases, used without being declared anywhere in this app.
Route::get('/dashboard', fn() => 'ok')->middleware(['auth', 'verified']);

Route::get('/orders/{order}', fn() => 'ok')->middleware('can:view,order');

Route::get('/login', fn() => 'ok')->middleware('guest');

Route::get('/download/{file}', fn() => 'ok')->middleware('signed');

Route::post('/settings', fn() => 'ok')->withoutMiddleware('verified');

// The app's own alias, and one that is neither the app's nor Laravel's:
// a reference to something that exists in no scanned file and is not a
// framework alias either.
Route::get('/admin', fn() => 'ok')->middleware('admin:super');

Route::get('/legacy', fn() => 'ok')->middleware('tenant');
