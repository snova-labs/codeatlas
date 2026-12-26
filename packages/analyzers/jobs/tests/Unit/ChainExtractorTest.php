<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Jobs\DTOs\JobChain;
use CodeAtlas\Analyzers\Jobs\Extraction\ChainExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

function chainExtractor(string $body): ChainExtractor
{
    $code = <<<PHP
        <?php
        namespace App\Services;
        use App\Jobs\A;
        use App\Jobs\B;
        use App\Jobs\C;
        use Illuminate\Support\Facades\Bus;
        class OrderService {
            public function run(): void { {$body} }
        }
        PHP;

    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return new ChainExtractor($parsed);
}

/**
 * @return list<list<string>>
 */
function chainLists(string $body): array
{
    return array_map(
        static fn(JobChain $c): array => $c->jobs,
        chainExtractor($body)->chains(),
    );
}

describe('ChainExtractor — chains', function (): void {
    it('reads a Bus::chain in the order written', function (): void {
        // Order is the whole point: B runs only if A succeeded.
        expect(chainLists('Bus::chain([new A, new B, new C])->dispatch();'))
            ->toBe([['App\\Jobs\\A', 'App\\Jobs\\B', 'App\\Jobs\\C']]);
    });

    it('accepts ::class entries as well as instances', function (): void {
        expect(chainLists('Bus::chain([A::class, B::class])->dispatch();'))
            ->toBe([['App\\Jobs\\A', 'App\\Jobs\\B']]);
    });

    it('puts the receiver at the head of a withChain', function (): void {
        // A::withChain([B]) means A then B, so A belongs in the run.
        expect(chainLists('A::withChain([new B])->dispatch();'))
            ->toBe([['App\\Jobs\\A', 'App\\Jobs\\B']]);
    });

    it('does not put the Bus facade at the head of a chain', function (): void {
        $chains = chainLists('Bus::chain([new A, new B])->dispatch();');

        expect($chains[0])->not->toContain('Illuminate\\Support\\Facades\\Bus');
        expect($chains[0][0])->toBe('App\\Jobs\\A');
    });

    it('keeps an already-absolute job name absolute', function (): void {
        expect(chainLists('Bus::chain([new \App\Jobs\A, new B])->dispatch();'))
            ->toBe([['App\\Jobs\\A', 'App\\Jobs\\B']]);
    });

    it('reads an instance-form chain', function (): void {
        expect(chainLists('$this->bus->chain([new A, new B])->dispatch();'))
            ->toBe([['App\\Jobs\\A', 'App\\Jobs\\B']]);
    });

    it('skips entries it cannot name rather than guessing', function (): void {
        expect(chainLists('Bus::chain([new A, $dynamic, new B])->dispatch();'))
            ->toBe([['App\\Jobs\\A', 'App\\Jobs\\B']]);
    });

    it('finds nothing in a method with no chain', function (): void {
        expect(chainLists('A::dispatch();'))->toBe([]);
    });

    it('reads several chains in one method', function (): void {
        expect(chainLists('Bus::chain([new A, new B])->dispatch(); Bus::chain([new B, new C])->dispatch();'))
            ->toBe([
                ['App\\Jobs\\A', 'App\\Jobs\\B'],
                ['App\\Jobs\\B', 'App\\Jobs\\C'],
            ]);
    });
});

describe('ChainExtractor — batches', function (): void {
    it('reads a Bus::batch', function (): void {
        $batches = array_map(
            static fn(JobChain $c): array => $c->jobs,
            chainExtractor('Bus::batch([new A, new B])->dispatch();')->batches(),
        );

        expect($batches)->toBe([['App\\Jobs\\A', 'App\\Jobs\\B']]);
    });

    it('does not report a batch as a chain', function (): void {
        // A batch runs in parallel; reporting it as a chain would claim an
        // ordering the code does not have.
        expect(chainLists('Bus::batch([new A, new B])->dispatch();'))->toBe([]);
    });

    it('does not report a chain as a batch', function (): void {
        expect(chainExtractor('Bus::chain([new A, new B])->dispatch();')->batches())->toBe([]);
    });
});

describe('JobChain', function (): void {
    it('names the job that runs after a given one', function (): void {
        $chains = chainExtractor('Bus::chain([new A, new B, new C])->dispatch();')->chains();

        expect($chains[0]->successorOf('App\\Jobs\\A'))->toBe('App\\Jobs\\B');
        expect($chains[0]->successorOf('App\\Jobs\\B'))->toBe('App\\Jobs\\C');
    });

    it('has no successor for the last link', function (): void {
        $chains = chainExtractor('Bus::chain([new A, new B])->dispatch();')->chains();

        expect($chains[0]->successorOf('App\\Jobs\\B'))->toBeNull();
    });

    it('has no successor for a job that is not in the chain', function (): void {
        $chains = chainExtractor('Bus::chain([new A, new B])->dispatch();')->chains();

        expect($chains[0]->successorOf('App\\Jobs\\Nowhere'))->toBeNull();
    });

    it('attributes the chain to where it was declared', function (): void {
        $chains = chainExtractor('Bus::chain([new A, new B])->dispatch();')->chains();

        expect($chains[0]->origin())->toBe('App\\Services\\OrderService::run');
        expect($chains[0]->line)->toBeGreaterThan(0);
    });
});
