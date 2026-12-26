<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OrderPlaced;
use App\Listeners\UpdateOrderStatistics;
use App\Models\Customer;
use App\Observers\CustomerObserver;
use App\Repositories\OrderRepository;
use App\Support\Contracts\OrderRepositoryInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        OrderPlaced::class => [
            UpdateOrderStatistics::class,
        ],
    ];

    public function register(): void
    {
        $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);
    }

    public function boot(): void
    {
        Customer::observe(CustomerObserver::class);
    }
}
