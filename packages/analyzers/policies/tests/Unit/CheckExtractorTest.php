<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\Enums\CheckStyle;
use CodeAtlas\Analyzers\Policies\Extraction\CheckExtractor;
use CodeAtlas\Core\Parser\PhpParser;

function checksIn(string $code): array
{
    return (new CheckExtractor((new PhpParser())->parseString($code)))->extract();
}

describe('CheckExtractor', function (): void {
    it('reads $this->authorize and resolves the subject from the method signature', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Http\Controllers;
            use App\Models\Order;
            class OrderController
            {
                public function show(Order $order)
                {
                    $this->authorize('view', $order);
                }
            }
            PHP);

        expect($checks)->toHaveCount(1);
        expect($checks[0]->class)->toBe('App\Http\Controllers\OrderController');
        expect($checks[0]->method)->toBe('show');
        expect($checks[0]->ability)->toBe('view');
        expect($checks[0]->style)->toBe(CheckStyle::Authorize);
        expect($checks[0]->subject)->toBe('App\Models\Order');
    });

    it('resolves a subject named as a class constant', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Http\Controllers;
            use App\Models\Order;
            class OrderController
            {
                public function create()
                {
                    $this->authorize('create', Order::class);
                }
            }
            PHP);

        expect($checks[0]->subject)->toBe('App\Models\Order');
    });

    it('leaves the subject null when nothing names it, rather than guessing', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Http\Controllers;
            class OrderController
            {
                public function index()
                {
                    $this->authorize('viewAny');
                    $this->authorize('update', $this->mystery);
                }
            }
            PHP);

        expect($checks)->toHaveCount(2);
        expect($checks[0]->subject)->toBeNull();
        expect($checks[1]->subject)->toBeNull();
    });

    it('reads every Gate facade spelling with the style that distinguishes them', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Services;
            use App\Models\Order;
            use Illuminate\Support\Facades\Gate;
            class OrderService
            {
                public function check(Order $order): void
                {
                    Gate::authorize('a', $order);
                    Gate::allows('b', $order);
                    Gate::denies('c', $order);
                    Gate::none(['d'], $order);
                }
            }
            PHP);

        $styles = array_map(fn($c) => $c->style, $checks);

        expect($styles)->toBe([
            CheckStyle::GateAuthorize,
            CheckStyle::GateAllows,
            CheckStyle::GateDenies,
            CheckStyle::GateNone,
        ]);
    });

    it('splits Gate::any into one check per ability', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Http\Controllers;
            use App\Models\Invoice;
            use Illuminate\Support\Facades\Gate;
            class InvoiceController
            {
                public function download(Invoice $invoice)
                {
                    return Gate::any(['view', 'download'], $invoice);
                }
            }
            PHP);

        expect($checks)->toHaveCount(2);
        expect(array_map(fn($c) => $c->ability, $checks))->toBe(['view', 'download']);
        expect($checks[0]->subject)->toBe('App\Models\Invoice');
        expect($checks[1]->subject)->toBe('App\Models\Invoice');
    });

    it('reads can and cannot on a user object', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Services;
            use App\Models\Order;
            use App\Models\User;
            class OrderService
            {
                public function act(User $user, Order $order): bool
                {
                    return $user->can('view', $order) && ! $user->cannot('update', $order);
                }
            }
            PHP);

        expect(array_map(fn($c) => $c->style, $checks))->toBe([CheckStyle::Can, CheckStyle::Cannot]);
        expect($checks[0]->subject)->toBe('App\Models\Order');
    });

    it('distinguishes checks that stop a request from ones that only return a boolean', function (): void {
        expect(CheckStyle::Authorize->enforces())->toBeTrue();
        expect(CheckStyle::GateAuthorize->enforces())->toBeTrue();
        expect(CheckStyle::Middleware->enforces())->toBeTrue();
        expect(CheckStyle::GateAllows->enforces())->toBeFalse();
        expect(CheckStyle::GateDenies->enforces())->toBeFalse();
        expect(CheckStyle::Can->enforces())->toBeFalse();
        expect(CheckStyle::Cannot->enforces())->toBeFalse();
    });

    it('ignores an unrelated static call that happens to be named allows', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Services;
            use App\Support\Ruleset;
            class OrderService
            {
                public function act(): bool
                {
                    return Ruleset::allows('anything');
                }
            }
            PHP);

        expect($checks)->toBe([]);
    });

    it('ignores a check whose ability is computed rather than written', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Http\Controllers;
            class OrderController
            {
                public function show(string $ability)
                {
                    $this->authorize($ability);
                }
            }
            PHP);

        expect($checks)->toBe([]);
    });

    it('skips builtin parameter types when resolving a subject', function (): void {
        $checks = checksIn(<<<'PHP'
            <?php
            namespace App\Http\Controllers;
            class OrderController
            {
                public function show(int $id)
                {
                    $this->authorize('view', $id);
                }
            }
            PHP);

        expect($checks)->toHaveCount(1);
        expect($checks[0]->subject)->toBeNull();
    });
});
