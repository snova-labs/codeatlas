<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\NotificationService;
use App\Services\OrderService;
use App\Support\Contracts\OrderServiceInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderServiceInterface::class, OrderService::class);
        $this->app->singleton(NotificationService::class, fn() => new NotificationService());
    }
}
