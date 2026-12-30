<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Order;
use App\Policies\OrderPolicy;
use App\Policies\ReportPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Declared pairings. Order's policy is stated here outright.
     */
    protected $policies = [
        Order::class => OrderPolicy::class,
    ];

    public function boot(): void
    {
        // A gate backed by a policy method.
        Gate::define('view-reports', [ReportPolicy::class, 'view']);

        // A gate backed by an inline closure: recorded as existing, with
        // no handler, because reading what it returns means running it.
        Gate::define('access-admin-panel', fn($user) => $user->is_admin);

        // Defined and never checked anywhere.
        Gate::define('impersonate-user', fn($user) => false);
    }
}
