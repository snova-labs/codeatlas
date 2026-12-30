<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\Extraction\RegistrationExtractor;
use CodeAtlas\Core\Parser\PhpParser;

function policyRegistrations(string $code): RegistrationExtractor
{
    return new RegistrationExtractor((new PhpParser())->parseString($code));
}

describe('RegistrationExtractor', function (): void {
    it('reads the $policies map of a provider', function (): void {
        $extractor = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            use App\Policies\OrderPolicy;
            class AuthServiceProvider
            {
                protected $policies = [Order::class => OrderPolicy::class];
            }
            PHP);

        expect($extractor->policies())->toBe(['App\Models\Order' => 'App\Policies\OrderPolicy']);
    });

    it('reads Gate::policy calls', function (): void {
        $extractor = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Invoice;
            use App\Policies\InvoicePolicy;
            use Illuminate\Support\Facades\Gate;
            class AuthServiceProvider
            {
                public function boot(): void
                {
                    Gate::policy(Invoice::class, InvoicePolicy::class);
                }
            }
            PHP);

        expect($extractor->policies())->toBe(['App\Models\Invoice' => 'App\Policies\InvoicePolicy']);
    });

    it('keeps the property pairing when a call names the same model again', function (): void {
        $extractor = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            class AuthServiceProvider
            {
                protected $policies = ['App\Models\Order' => 'App\Policies\OrderPolicy'];
                public function boot(): void
                {
                    \Illuminate\Support\Facades\Gate::policy('App\Models\Order', 'App\Policies\LatePolicy');
                }
            }
            PHP);

        expect($extractor->policies())->toBe(['App\Models\Order' => 'App\Policies\OrderPolicy']);
    });

    it('reads a gate backed by a callable, keeping the handler', function (): void {
        $gates = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Policies\ReportPolicy;
            use Illuminate\Support\Facades\Gate;
            class AuthServiceProvider
            {
                public function boot(): void
                {
                    Gate::define('view-reports', [ReportPolicy::class, 'view']);
                }
            }
            PHP)->gates();

        expect($gates)->toHaveCount(1);
        expect($gates[0]->ability)->toBe('view-reports');
        expect($gates[0]->handler)->toBe('App\Policies\ReportPolicy::view');
        expect($gates[0]->closure)->toBeFalse();
        expect($gates[0]->definedIn)->toBe('App\Providers\AuthServiceProvider');
        expect($gates[0]->id())->toBe('gate::view-reports');
    });

    it('records a closure gate as existing with no handler, rather than guessing what it returns', function (): void {
        $gates = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use Illuminate\Support\Facades\Gate;
            class AuthServiceProvider
            {
                public function boot(): void
                {
                    Gate::define('access-panel', fn ($user) => $user->is_admin);
                    Gate::define('edit-settings', function ($user) { return $user->is_owner; });
                }
            }
            PHP)->gates();

        expect($gates)->toHaveCount(2);
        expect($gates[0]->closure)->toBeTrue();
        expect($gates[0]->handler)->toBeNull();
        expect($gates[1]->closure)->toBeTrue();
        expect($gates[1]->handler)->toBeNull();
    });

    it('reads the Class@method handler form', function (): void {
        $gates = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use Illuminate\Support\Facades\Gate;
            class AuthServiceProvider
            {
                public function boot(): void
                {
                    Gate::define('view-reports', 'App\Policies\ReportPolicy@view');
                }
            }
            PHP)->gates();

        expect($gates[0]->handler)->toBe('App\Policies\ReportPolicy::view');
    });

    it('ignores a pairing that maps a class to itself', function (): void {
        $extractor = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Models\Order;
            class AuthServiceProvider
            {
                protected $policies = [Order::class => Order::class];
            }
            PHP);

        expect($extractor->policies())->toBe([]);
    });

    it('finds nothing in a provider that registers no authorization', function (): void {
        $extractor = policyRegistrations(<<<'PHP'
            <?php
            namespace App\Providers;
            class RouteServiceProvider
            {
                public function boot(): void { $this->routes(fn () => null); }
            }
            PHP);

        expect($extractor->policies())->toBe([]);
        expect($extractor->gates())->toBe([]);
    });
});
