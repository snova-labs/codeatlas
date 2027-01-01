<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Middleware\MiddlewareAnalyzer;
use CodeAtlas\Analyzers\Routes\RouteAnalyzer;
use CodeAtlas\Contracts\Graph\Graph;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function aliasApp(): string
{
    return __DIR__ . '/../Fixtures/framework-aliases';
}

function aliasResult(): CodeAtlas\Contracts\ValueObjects\AnalysisResult
{
    return (new MiddlewareAnalyzer(new PhpParser()))->analyze(Scanner::default()->scan(aliasApp()));
}

/**
 * @return array<string, CodeAtlas\Contracts\Graph\Node>
 */
function aliasNodes(): array
{
    $byId = [];

    foreach (aliasResult()->nodes as $node) {
        $byId[$node->id()] = $node;
    }

    return $byId;
}

describe('middleware Laravel supplies', function (): void {
    it('produces a node for a framework alias the app never declares', function (string $alias, string $fqcn): void {
        $node = aliasNodes()["middleware::{$alias}"] ?? null;

        expect($node)->not->toBeNull("no node for {$alias}")
            ->and($node?->metadata()['fqcn'])->toBe($fqcn);
    })->with([
        ['auth', 'Illuminate\Auth\Middleware\Authenticate'],
        ['verified', 'Illuminate\Auth\Middleware\EnsureEmailIsVerified'],
        ['can', 'Illuminate\Auth\Middleware\Authorize'],
        ['guest', 'Illuminate\Auth\Middleware\RedirectIfAuthenticated'],
        ['signed', 'Illuminate\Routing\Middleware\ValidateSignature'],
        ['throttle', 'Illuminate\Routing\Middleware\ThrottleRequests'],
    ]);

    it('marks it as the framework\'s rather than the app\'s', function (): void {
        $node = aliasNodes()['middleware::can'];

        expect($node->tags())->toContain('framework')
            ->and($node->tags())->toContain('aliased')
            // No file, because there is no file here to point at. A reader
            // should see "Laravel supplies this", not a missing source.
            ->and($node->file())->toBeNull();
    });

    it('leaves the app\'s own middleware unmarked', function (): void {
        $node = aliasNodes()['middleware::admin'];

        expect($node->tags())->not->toContain('framework')
            ->and($node->file())->not->toBeNull();
    });

    it('produces nothing for a name that is neither the app\'s nor Laravel\'s', function (): void {
        // `tenant` is referenced by a route but exists in no scanned file and
        // is not a framework alias. Inventing a node would assert a class
        // that may not exist; the reference is simply unresolved.
        expect(aliasNodes())->not->toHaveKey('middleware::tenant');
    });

    it('produces nothing for a framework alias nothing refers to', function (): void {
        // The table is not a list of nodes to emit: an app that never writes
        // `auth.basic` should not carry it in its map.
        expect(aliasNodes())->not->toHaveKey('middleware::auth.basic')
            ->and(aliasNodes())->not->toHaveKey('middleware::precognitive')
            ->and(aliasNodes())->not->toHaveKey('middleware::password.confirm');
    });

    it('reports no errors and skips no files', function (): void {
        $result = aliasResult();

        expect($result->errors)->toBe([])
            ->and($result->metadata['files_skipped'])->toBe(0);
    });
});

describe('the edges that were dangling', function (): void {
    it('resolves a group edge that names a framework alias', function (): void {
        $targets = [];

        foreach (aliasResult()->edges as $edge) {
            if ($edge->source() === 'middleware_group::api') {
                $targets[] = $edge->target();
            }
        }

        expect($targets)->toBe(['middleware::throttle']);
    });

    it('gives the route analyzer\'s UsesMiddleware edges something to land on', function (): void {
        // This is the whole point. The route analyzer emits
        // middleware::{alias} for every reference it reads; before this,
        // every framework alias among them pointed at no node.
        $context = Scanner::default()->scan(aliasApp());

        $graph = new Graph();

        foreach ([new RouteAnalyzer(new PhpParser()), new MiddlewareAnalyzer(new PhpParser())] as $analyzer) {
            $result = $analyzer->analyze($context);

            foreach ($result->nodes as $node) {
                $graph->addNode($node);
            }

            foreach ($result->edges as $edge) {
                $graph->addEdge($edge);
            }
        }

        $missing = [];

        foreach ($graph->edges() as $edge) {
            foreach ([$edge->source(), $edge->target()] as $endpoint) {
                if (str_starts_with($endpoint, 'middleware::') && !$graph->hasNode($endpoint)) {
                    $missing[$endpoint] = true;
                }
            }
        }

        // `tenant` is the deliberate exception: nothing in this app or in
        // Laravel defines it, so no node can honestly be produced.
        expect(array_keys($missing))->toBe(['middleware::tenant']);
    });
});
