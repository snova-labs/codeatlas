<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Customer;
use App\Observers\CustomerObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Registered in a provider, so a model-only pass cannot see it.
        Customer::observe(CustomerObserver::class);
    }
}
