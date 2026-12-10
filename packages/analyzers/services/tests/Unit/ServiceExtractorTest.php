<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Services\DTOs\ServiceData;
use CodeAtlas\Analyzers\Services\Extraction\ServiceExtractor;
use CodeAtlas\Core\Ast\CallSite;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

function servicesApp(): string
{
    return __DIR__ . '/../Fixtures/app-services';
}

/**
 * @param array<string, string> $bindings
 */
function extractService(string $file, array $bindings = []): ServiceData
{
    $parsed = (new PhpParser())->parse(servicesApp() . '/app/Services/' . $file);
    assert($parsed instanceof ParsedFile);

    $service = (new ServiceExtractor($parsed))->extract($bindings);
    assert($service !== null);

    return $service;
}

/**
 * @return list<string>
 */
function callsIn(ServiceData $service, string $method): array
{
    return array_map(
        static fn(CallSite $c): string => $c->reference(),
        $service->calls[$method] ?? [],
    );
}

describe('ServiceExtractor — identity and hierarchy', function (): void {
    it('extracts fqcn, name, and namespace', function (): void {
        $service = extractService('OrderService.php');

        expect($service->fqcn)->toBe('App\\Services\\OrderService');
        expect($service->name)->toBe('OrderService');
        expect($service->namespace)->toBe('App\\Services');
    });

    it('resolves the parent class, interfaces, and traits', function (): void {
        $service = extractService('OrderService.php');

        expect($service->parent)->toBe('App\\Services\\AbstractService');
        expect($service->interfaces)->toBe(['App\\Support\\Contracts\\OrderServiceInterface']);
        expect($service->traits)->toBe(['App\\Support\\Concerns\\LogsActivity']);
    });

    it('records the abstract flag', function (): void {
        expect(extractService('AbstractService.php')->abstract)->toBeTrue();
        expect(extractService('OrderService.php')->abstract)->toBeFalse();
    });
});

describe('ServiceExtractor — constructor dependencies', function (): void {
    it('collects class-typed dependencies, promoted or assigned', function (): void {
        $deps = [];

        foreach (extractService('OrderService.php')->dependencies as $d) {
            $deps[$d->parameter] = $d->fqcn;
        }

        expect($deps)->toBe([
            'orders' => 'App\\Repositories\\OrderRepository',
            'notifier' => 'App\\Services\\NotificationService',
            'logger' => 'Psr\\Log\\LoggerInterface',
            'audit' => 'App\\Services\\AuditService',
        ]);
    });

    it('excludes builtin-typed constructor parameters', function (): void {
        $names = array_map(
            static fn(object $d): string => $d->parameter,
            extractService('OrderService.php')->dependencies,
        );

        expect($names)->not->toContain('region');
    });

    it('unwraps a nullable dependency type', function (): void {
        expect(extractService('OrderService.php')->dependencies[3]->fqcn)
            ->toBe('App\\Services\\AuditService');
    });
});

describe('ServiceExtractor — methods and call sites', function (): void {
    it('lists declared methods without the constructor', function (): void {
        $names = array_map(
            static fn(object $m): string => $m->name,
            extractService('OrderService.php')->methods,
        );

        expect($names)->toEqualCanonicalizing(['name', 'place', 'lookup', 'tidy']);
    });

    it('resolves calls on a promoted dependency', function (): void {
        expect(callsIn(extractService('OrderService.php'), 'place'))->toContain(
            'App\\Repositories\\OrderRepository::create',
            'App\\Repositories\\OrderRepository::touch',
        );
    });

    it('resolves calls on a property assigned in the constructor', function (): void {
        expect(callsIn(extractService('OrderService.php'), 'place'))
            ->toContain('App\\Services\\NotificationService::sendReceipt');
    });

    it('resolves a static call on a model', function (): void {
        expect(callsIn(extractService('OrderService.php'), 'lookup'))
            ->toBe(['App\\Models\\Order::query']);
    });

    it('records call sites in non-public methods too', function (): void {
        expect(callsIn(extractService('OrderService.php'), 'tidy'))
            ->toBe(['App\\Repositories\\OrderRepository::touch']);
    });

    it('omits methods that call nothing resolvable', function (): void {
        expect(extractService('OrderService.php')->calls)->not->toHaveKey('name');
    });

    it('lists every distinct class the service calls into', function (): void {
        expect(extractService('OrderService.php')->calledClasses())->toEqualCanonicalizing([
            'App\\Repositories\\OrderRepository',
            'App\\Services\\NotificationService',
            'App\\Models\\Order',
        ]);
    });
});

describe('ServiceExtractor — bound interface', function (): void {
    it('reports the contract a provider binds to this implementation', function (): void {
        $service = extractService('OrderService.php', [
            'App\\Support\\Contracts\\OrderServiceInterface' => 'App\\Services\\OrderService',
        ]);

        expect($service->interface)->toBe('App\\Support\\Contracts\\OrderServiceInterface');
    });

    it('is null when no binding names this class', function (): void {
        expect(extractService('OrderService.php')->interface)->toBeNull();
    });

    it('ignores a binding pointing at a different implementation', function (): void {
        $service = extractService('OrderService.php', [
            'App\\Support\\Contracts\\Other' => 'App\\Services\\AuditService',
        ]);

        expect($service->interface)->toBeNull();
    });
});

describe('ServiceExtractor — schema conformance', function (): void {
    it('serializes methods with their call lists, per the Services result schema', function (): void {
        $array = extractService('OrderService.php')->toArray();

        $byName = [];
        foreach ($array['methods'] as $method) {
            $byName[$method['name']] = $method;
        }

        expect($byName['place']['calls'])->toContain('App\\Repositories\\OrderRepository::create');
        expect($byName['name']['calls'])->toBe([]);
        expect($byName['place'])->toHaveKeys(['name', 'visibility', 'parameters', 'return_type', 'calls']);
    });

    it('carries the schema keys the UI reads', function (): void {
        expect(extractService('OrderService.php')->toArray())
            ->toHaveKeys(['fqcn', 'name', 'namespace', 'parent', 'interface', 'interfaces', 'traits', 'methods', 'dependencies', 'abstract']);
    });

    it('returns null for a file that declares no class', function (): void {
        $parsed = (new PhpParser())->parseString('<?php namespace App\\Services; // nothing here');
        assert($parsed instanceof ParsedFile);

        expect((new ServiceExtractor($parsed))->extract())->toBeNull();
    });
});
