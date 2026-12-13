<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Repositories\DTOs\RepositoryData;
use CodeAtlas\Analyzers\Repositories\Enums\ModelSource;
use CodeAtlas\Analyzers\Repositories\Extraction\RepositoryExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

function repositoriesApp(): string
{
    return __DIR__ . '/../Fixtures/app-repositories';
}

/**
 * @param array<string, string> $bindings
 */
function extractRepository(string $file, array $bindings = []): RepositoryData
{
    $parsed = (new PhpParser())->parse(repositoriesApp() . '/app/Repositories/' . $file);
    assert($parsed instanceof ParsedFile);

    $data = (new RepositoryExtractor($parsed))->extract($bindings);
    assert($data instanceof RepositoryData);

    return $data;
}

describe('RepositoryExtractor — identity and hierarchy', function (): void {
    it('extracts identity', function (): void {
        $repo = extractRepository('OrderRepository.php');

        expect($repo->fqcn)->toBe('App\\Repositories\\OrderRepository');
        expect($repo->name)->toBe('OrderRepository');
        expect($repo->namespace)->toBe('App\\Repositories');
        expect($repo->abstract)->toBeFalse();
        expect($repo->line)->toBeGreaterThan(0);
    });

    it('resolves the parent, interfaces and traits to FQCNs', function (): void {
        $repo = extractRepository('OrderRepository.php');

        expect($repo->parent)->toBe('App\\Repositories\\AbstractRepository');
        expect($repo->interfaces)->toBe(['App\\Support\\Contracts\\OrderRepositoryInterface']);
        expect($repo->traits)->toBe(['App\\Support\\Concerns\\Paginates']);
    });

    it('marks an abstract base repository as abstract', function (): void {
        expect(extractRepository('AbstractRepository.php')->abstract)->toBeTrue();
    });
});

describe('RepositoryExtractor — model inference', function (): void {
    it('infers the model from a constructor dependency', function (): void {
        $repo = extractRepository('OrderRepository.php');

        expect($repo->model)->toBe('App\\Models\\Order');
        expect($repo->modelSource)->toBe(ModelSource::Constructor);
    });

    it('infers the model from a declared property', function (): void {
        $repo = extractRepository('CustomerRepository.php');

        expect($repo->model)->toBe('App\\Models\\Customer');
        expect($repo->modelSource)->toBe(ModelSource::Property);
    });

    it('prefers a declared property over the static calls in the same class', function (): void {
        // CustomerRepository both declares $model and calls Customer::query();
        // the declaration is the higher-confidence source, so it must win.
        expect(extractRepository('CustomerRepository.php')->modelSource)
            ->toBe(ModelSource::Property);
    });

    it('infers the model from a static call when nothing declares it', function (): void {
        $repo = extractRepository('InvoiceRepository.php');

        expect($repo->model)->toBe('App\\Models\\Invoice');
        expect($repo->modelSource)->toBe(ModelSource::StaticCall);
    });

    it('falls back to a method return type', function (): void {
        $repo = extractRepository('AuditRepository.php');

        expect($repo->model)->toBe('App\\Models\\Audit');
        expect($repo->modelSource)->toBe(ModelSource::ReturnType);
    });

    it('reports no model rather than guessing one', function (): void {
        $repo = extractRepository('StatsRepository.php');

        expect($repo->model)->toBeNull();
        expect($repo->modelSource)->toBeNull();
    });

    it('reports no model for a repository that touches nothing', function (): void {
        expect(extractRepository('MapperRepository.php')->model)->toBeNull();
    });

    it('distinguishes a declared source from an inferred one', function (): void {
        expect(extractRepository('OrderRepository.php')->modelSource?->isDeclared())->toBeTrue();
        expect(extractRepository('CustomerRepository.php')->modelSource?->isDeclared())->toBeTrue();
        expect(extractRepository('InvoiceRepository.php')->modelSource?->isDeclared())->toBeFalse();
        expect(extractRepository('AuditRepository.php')->modelSource?->isDeclared())->toBeFalse();
    });
});

describe('RepositoryExtractor — queries', function (): void {
    it('records the query-builder methods a method chains', function (): void {
        expect(extractRepository('OrderRepository.php')->queries['recent'])
            ->toBe(['newQuery', 'where', 'orderBy', 'get']);
    });

    it('lists only the methods that actually query', function (): void {
        // label() is a formatting helper in a class otherwise full of queries.
        $repo = extractRepository('OrderRepository.php');

        expect($repo->queryMethods())->toBe(['recent', 'find']);
        expect($repo->queryMethods())->not->toContain('label');
    });

    it('counts a chain on the query-builder facade as data access', function (): void {
        $repo = extractRepository('StatsRepository.php');

        expect($repo->queryMethods())->toBe(['totals']);
        expect($repo->queries['totals'])->toBe(['table', 'selectRaw', 'get']);
    });

    it('reports an empty data-access surface rather than defaulting to every method', function (): void {
        $repo = extractRepository('MapperRepository.php');

        expect($repo->queries)->toBe([]);
        expect($repo->queryMethods())->toBe([]);
        expect($repo->methods)->not->toBe([]);
    });

    it('counts a static model chain as data access', function (): void {
        expect(extractRepository('InvoiceRepository.php')->queries['outstanding'])
            ->toBe(['query', 'where', 'get']);
    });
});

describe('RepositoryExtractor — dependencies and bindings', function (): void {
    it('records class-typed constructor dependencies, promoted or not', function (): void {
        $fqcns = array_map(fn($d): string => $d->fqcn, extractRepository('OrderRepository.php')->dependencies);

        expect($fqcns)->toContain(
            'App\\Models\\Order',
            'Psr\\Log\\LoggerInterface',
            'App\\Repositories\\AuditRepository',
        );
    });

    it('resolves the bound contract from a provider binding', function (): void {
        $repo = extractRepository('OrderRepository.php', [
            'App\\Support\\Contracts\\OrderRepositoryInterface' => 'App\\Repositories\\OrderRepository',
        ]);

        expect($repo->interface)->toBe('App\\Support\\Contracts\\OrderRepositoryInterface');
    });

    it('leaves the interface null when no binding names the class', function (): void {
        expect(extractRepository('OrderRepository.php')->interface)->toBeNull();
    });

    it('reports the classes it calls', function (): void {
        expect(extractRepository('OrderRepository.php')->calledClasses())
            ->toContain('App\\Models\\Order');
    });
});

describe('RepositoryExtractor — schema conformance', function (): void {
    it('emits exactly the keys the Repositories result schema documents', function (): void {
        $array = extractRepository('OrderRepository.php')->toArray();

        expect(array_keys($array))->toBe([
            'fqcn', 'name', 'namespace', 'parent', 'interface', 'model', 'model_source',
            'interfaces', 'traits', 'query_methods', 'methods', 'dependencies', 'abstract',
        ]);
    });

    it('writes model_source as the schema string, not the enum', function (): void {
        expect(extractRepository('OrderRepository.php')->toArray()['model_source'])->toBe('constructor');
        expect(extractRepository('MapperRepository.php')->toArray()['model_source'])->toBeNull();
    });

    it('gives every method both calls and queries', function (): void {
        /** @var list<array<string, mixed>> $methods */
        $methods = extractRepository('OrderRepository.php')->toArray()['methods'];

        expect($methods)->not->toBe([]);

        foreach ($methods as $method) {
            expect($method)->toHaveKeys(['name', 'visibility', 'return_type', 'calls', 'queries']);
        }
    });

    it('writes calls as Class::method strings', function (): void {
        /** @var list<array<string, mixed>> $methods */
        $methods = extractRepository('InvoiceRepository.php')->toArray()['methods'];

        foreach ($methods as $method) {
            if ($method['name'] === 'outstanding') {
                expect($method['calls'])->toBe(['App\\Models\\Invoice::query']);
            }
        }
    });
});
