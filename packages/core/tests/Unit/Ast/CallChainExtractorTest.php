<?php

declare(strict_types=1);

use CodeAtlas\Core\Ast\CallChain;
use CodeAtlas\Core\Ast\CallChainExtractor;
use CodeAtlas\Core\Ast\CallSiteExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;
use PhpParser\Node\Stmt\Class_;

function chainFixture(): ParsedFile
{
    $code = (string) file_get_contents(__DIR__ . '/../../Fixtures/Ast/CallChains.php.txt');
    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return $parsed;
}

/**
 * @return array<string, list<CallChain>>
 */
function allChains(): array
{
    $parsed = chainFixture();
    $class = $parsed->findNodes(Class_::class)[0] ?? null;
    assert($class instanceof Class_);

    $properties = (new CallSiteExtractor($parsed))->propertyTypes($class);

    return (new CallChainExtractor($parsed))->extract($class, $properties);
}

/**
 * @return list<string>
 */
function chainsIn(string $method): array
{
    return array_map(
        static fn(CallChain $c): string => $c->reference(),
        allChains()[$method] ?? [],
    );
}

describe('CallChainExtractor', function (): void {
    it('reads a whole fluent chain rooted at a typed property', function (): void {
        expect(chainsIn('longChain'))
            ->toBe(['App\\Models\\Order::newQuery()->where()->orderBy()->limit()->get()']);
    });

    it('returns only the maximal chain, not every inner link', function (): void {
        // where(), orderBy() and limit() are each MethodCall nodes too;
        // reporting them would turn one chain into four.
        $chains = allChains()['longChain'];

        expect($chains)->toHaveCount(1);
        expect($chains[0]->length())->toBe(5);
    });

    it('resolves a chain rooted at a static call on a class name', function (): void {
        $chains = allChains()['staticChain'];

        expect($chains[0]->rootFqcn)->toBe('App\\Models\\Order');
        expect($chains[0]->kind)->toBe(CallChain::KIND_STATIC);
        expect($chains[0]->methods)->toBe(['query', 'where', 'first']);
    });

    it('includes the static method itself as the first link', function (): void {
        // Order::query() is a call, not just a receiver; a chain that
        // dropped it would under-report what the method does.
        expect(allChains()['staticChain'][0]->entryMethod())->toBe('query');
    });

    it('resolves a chain rooted at an imported facade', function (): void {
        expect(chainsIn('facadeChain'))
            ->toBe(['Illuminate\\Support\\Facades\\DB::table()->selectRaw()->get()']);
    });

    it('treats a single call as a chain of length one', function (): void {
        $chains = allChains()['singleCall'];

        expect($chains[0]->length())->toBe(1);
        expect($chains[0]->methods)->toBe(['fresh']);
    });

    it('keeps two independent chains in one method apart', function (): void {
        expect(chainsIn('twoChains'))->toBe([
            'App\\Models\\Order::newQuery()->get()',
            'App\\Support\\Mapper::map()->toArray()',
        ]);
    });

    it('records the receiver a chain was reached through', function (): void {
        expect(allChains()['longChain'][0]->via)->toBe('$this->model');
        expect(allChains()['staticChain'][0]->via)->toBe('Order');
    });

    it('records the line the chain starts on', function (): void {
        expect(allChains()['staticChain'][0]->line)->toBeGreaterThan(0);
    });
});

describe('CallChainExtractor — what it refuses to guess', function (): void {
    it('drops a chain whose method name is dynamic, keeping the resolvable one', function (): void {
        // The method holds two statements: $builder = $this->model->newQuery(),
        // which resolves, and $builder->{$name}('x')->get(), which cannot.
        // Exactly one survives — so this proves the bad chain is dropped
        // without the test passing vacuously on an empty result.
        expect(chainsIn('unresolvable'))->toBe(['App\\Models\\Order::newQuery()']);
    });

    it('skips a receiver assigned from an untyped parameter', function (): void {
        expect(chainsIn('notAProperty'))->toBe([]);
    });

    it('skips self:: chains, which are not a relationship to another class', function (): void {
        expect(chainsIn('selfCall'))->toBe([]);
    });

    it('never resolves a root to a name that only looks like a class', function (): void {
        foreach (allChains() as $methodChains) {
            foreach ($methodChains as $chain) {
                expect($chain->rootFqcn)->not->toContain('::');
                expect(strtolower($chain->rootFqcn))->not->toEndWith('self');
            }
        }
    });
});

describe('CallChain', function (): void {
    it('renders a reference that reads like the source', function (): void {
        $chain = new CallChain('App\\Models\\User', ['query', 'first'], 10, CallChain::KIND_STATIC);

        expect($chain->reference())->toBe('App\\Models\\User::query()->first()');
    });

    it('exposes its length and entry method', function (): void {
        $chain = new CallChain('App\\Models\\User', ['query', 'where', 'first'], 10);

        expect($chain->length())->toBe(3);
        expect($chain->entryMethod())->toBe('query');
    });

    it('serializes to the shape the schema documents', function (): void {
        $chain = new CallChain('App\\Models\\User', ['query'], 7, CallChain::KIND_STATIC, 'User');

        expect($chain->toArray())->toBe([
            'root' => 'App\\Models\\User',
            'methods' => ['query'],
            'kind' => 'static',
            'via' => 'User',
            'line' => 7,
        ]);
    });
});
