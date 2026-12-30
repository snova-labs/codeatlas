<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OrderPlaced;
use App\Listeners\UpdateOrderStatistics;
use App\Models\Customer;
use App\Models\Order;
use App\Observers\CustomerObserver;
use App\Policies\OrderPolicy;
use App\Repositories\OrderRepository;
use App\Support\Contracts\OrderRepositoryInterface;
use Illuminate\Support\Facades\Gate;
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

    /**
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Order::class => OrderPolicy::class,
    ];

    public function register(): void
    {
        $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);
    }

    public function boot(): void
    {
        Customer::observe(CustomerObserver::class);

        Gate::define('view-reports', fn(Customer $customer) => $customer->is_admin);
    }
}
