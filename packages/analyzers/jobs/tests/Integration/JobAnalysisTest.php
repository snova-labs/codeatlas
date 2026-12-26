<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Jobs\Enums\DispatchStyle;
use CodeAtlas\Analyzers\Jobs\JobAnalyzer;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Graph\Edge;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function jobAnalysis(): AnalysisResult
{
    static $result = null;

    if ($result === null) {
        $context = Scanner::default()->scan(__DIR__ . '/../Fixtures/app-jobs');
        $result = (new JobAnalyzer(new PhpParser()))->analyze($context);
    }

    return $result;
}

function jobNode(string $fqcn): ?Node
{
    foreach (jobAnalysis()->nodes as $node) {
        if ($node->id() === 'job::' . $fqcn) {
            return $node;
        }
    }

    return null;
}

/**
 * @return list<Edge>
 */
function queueEdges(): array
{
    return array_values(array_filter(
        jobAnalysis()->edges,
        static fn(Edge $e): bool => $e->type() === EdgeType::Queues,
    ));
}

describe('JobAnalyzer — result shape', function (): void {
    it('names itself as the jobs analyzer', function (): void {
        expect(jobAnalysis()->analyzer)->toBe('jobs');
    });

    it('declares the node type it produces', function (): void {
        expect((new JobAnalyzer(new PhpParser()))->supportedNodeTypes())->toBe([NodeType::Job]);
    });

    it('parses the fixture app without errors', function (): void {
        expect(jobAnalysis()->errors)->toBe([]);
    });

    it('counts each file once, however many passes read it', function (): void {
        // Jobs are read for their own shape and again for the dispatches
        // inside them.
        expect(jobAnalysis()->metadata['files_analyzed'])->toBe(12);
        expect(jobAnalysis()->metadata['files_skipped'])->toBe(0);
    });

    it('reports what it found', function (): void {
        $metadata = jobAnalysis()->metadata;

        expect($metadata['jobs'])->toBe(8);
        expect($metadata['queued_jobs'])->toBe(6);
        expect($metadata['dispatch_sites'])->toBe(8);
        expect($metadata['chains'])->toBe(2);
        expect($metadata['batches'])->toBe(1);
        expect($metadata['unique_jobs'])->toBe(2);
        expect($metadata['batchable_jobs'])->toBe(1);
    });
});

describe('JobAnalyzer — job nodes', function (): void {
    it('emits a node for every job class', function (): void {
        foreach (
            ['SendInvoice', 'SettleOrder', 'ReleaseStock', 'WarmCache', 'PruneLogs', 'GenerateReport', 'BaseJob'] as $name
        ) {
            expect(jobNode('App\\Jobs\\' . $name))->not->toBeNull();
        }
    });

    it('gives a job the ID the event analyzer already targets', function (): void {
        $node = jobNode('App\\Jobs\\SendInvoice');

        expect($node?->type())->toBe(NodeType::Job);
        expect($node?->metadata()['referenced_only'])->toBeFalse();
        expect($node?->file())->not->toBeNull();
    });

    it('carries the queue configuration', function (): void {
        $meta = jobNode('App\\Jobs\\SendInvoice')?->metadata();

        expect($meta['queue'])->toBe('invoices');
        expect($meta['connection'])->toBe('redis');
        expect($meta['tries'])->toBe(5);
        expect($meta['timeout'])->toBe(120);
        expect($meta['backoff'])->toBe([10, 30, 60]);
    });

    it('tags a queued job and a batchable one', function (): void {
        expect(jobNode('App\\Jobs\\SendInvoice')?->tags())
            ->toContain('queued')
            ->toContain('batchable');
    });

    it('keeps the two uniqueness contracts apart', function (): void {
        expect(jobNode('App\\Jobs\\SettleOrder')?->tags())->toContain('unique');
        expect(jobNode('App\\Jobs\\ReleaseStock')?->tags())->toContain('until_processing');
        expect(jobNode('App\\Jobs\\SettleOrder')?->tags())->not->toContain('until_processing');
    });

    it('does not call a chained job never-dispatched', function (): void {
        // ReleaseStock has no dispatch call of its own in the chain; the
        // chain is what queues it. Counting only call sites tagged it
        // never-dispatched while an edge in the same graph queued it.
        $chained = jobNode('App\\Jobs\\ReleaseStock');

        expect($chained?->tags())->not->toContain('never-dispatched');
        expect($chained?->metadata()['dispatched_by'])
            ->toContain('App\\Services\\OrderService::chained');
    });

    it('does not call a chained job queued-in-name-only', function (): void {
        // A chain queues. With no dispatch call sites of its own, the
        // "every dispatch runs inline" test is vacuously true, which
        // claimed the opposite of what the graph showed.
        expect(jobNode('App\\Jobs\\ReleaseStock')?->tags())->not->toContain('not-actually-queued');
    });

    it('tags a job nothing dispatches', function (): void {
        // Either dead, or dispatched somewhere analysis cannot follow.
        expect(jobNode('App\\Jobs\\PruneLogs')?->tags())->toContain('never-dispatched');
        expect(jobNode('App\\Jobs\\SendInvoice')?->tags())->not->toContain('never-dispatched');
    });

    it('tags a ShouldQueue job that never actually queues', function (): void {
        // WarmCache is only ever dispatchSync'd, so its whole reason for
        // implementing ShouldQueue is defeated — invisible from the class.
        expect(jobNode('App\\Jobs\\WarmCache')?->tags())->toContain('not-actually-queued');
        // Only WarmCache. ReleaseStock is dispatchAfterResponse'd too,
        // but a chain also queues it, so it genuinely reaches a queue.
        expect(jobAnalysis()->metadata['queued_in_name_only'])->toBe(1);
    });

    it('does not call a plain dispatchable class queued', function (): void {
        expect(jobNode('App\\Jobs\\GenerateReport')?->tags())->not->toContain('queued');
    });

    it('emits a referenced node for a job outside the scanned source', function (): void {
        $node = jobNode('Vendor\\Package\\Jobs\\ThirdPartyJob');

        expect($node)->not->toBeNull();
        expect($node?->tags())->toContain('referenced');
        expect($node?->metadata()['referenced_only'])->toBeTrue();
        expect($node?->file())->toBeNull();
    });

    it('lists where a job is dispatched from', function (): void {
        // Asserted in exact order, not as a set: the UI fixture has to be
        // byte-identical between runs, and that rests on this traversal
        // being deterministic — DISPATCH_SOURCES order, then file order.
        expect(jobNode('App\\Jobs\\SendInvoice')?->metadata()['dispatched_by'])->toBe([
            'App\\Http\\Controllers\\OrderController::store',
            'App\\Services\\OrderService::place',
            'App\\Services\\OrderService::conditionally',
            // Not a dispatch call: the Bus::chain that puts it in a run.
            'App\\Services\\OrderService::chained',
        ]);
    });

    it('records a delayed dispatch as delayed', function (): void {
        $sites = jobNode('App\\Jobs\\SettleOrder')?->metadata()['dispatch_sites'];
        $delayed = array_values(array_filter($sites, static fn(array $s): bool => $s['delayed'] === true));

        expect($delayed)->toHaveCount(1);
        expect($delayed[0]['origin'])->toBe('App\\Services\\OrderService::place');
    });

    it('invents no node from a name it could not resolve', function (): void {
        // The regression: an inline \App\Jobs\ReleaseStock in a listener
        // was resolved twice and became job::App\Listeners\App\Jobs\...
        foreach (jobAnalysis()->nodes as $node) {
            expect($node->id())->not->toContain('App\\Listeners\\App\\Jobs');
            expect($node->id())->not->toContain('Services\\App\\Jobs');
        }
    });
});

describe('JobAnalyzer — the JSON contract', function (): void {
    it('emits exactly the fields JSON_SCHEMA.md documents', function (): void {
        // Rule 4: the schema is the contract with the UI. Adding a field
        // without documenting it, or documenting one that is never
        // emitted, should fail here rather than at the frontend.
        $schema = file_get_contents(dirname(__DIR__, 4) . '/../.claude/JSON_SCHEMA.md');
        assert(is_string($schema));

        $start = strpos($schema, '### Jobs Result');
        $end = strpos($schema, '#### Job fields');
        expect($start)->not->toBeFalse();
        expect($end)->not->toBeFalse();

        preg_match_all('/^ {12}"(\w+)":/m', substr($schema, (int) $start, (int) $end - (int) $start), $matches);
        $documented = $matches[1];
        sort($documented);

        $emitted = array_keys(jobNode('App\\Jobs\\SendInvoice')?->metadata() ?? []);
        // `file` is carried on the node rather than in its metadata, as in
        // every other analyzer's section.
        $emitted[] = 'file';
        sort($emitted);

        expect($documented)->not->toBeEmpty();
        expect($emitted)->toBe($documented);
    });

    it('gives every dispatch style a row in the styles table', function (): void {
        // Scoped to the table, not the whole document: a style named only
        // in passing prose would otherwise count as documented, and the
        // table is where a reader looks up whether a style queues.
        $schema = file_get_contents(dirname(__DIR__, 4) . '/../.claude/JSON_SCHEMA.md');
        assert(is_string($schema));

        $start = strpos($schema, '#### Dispatch styles');
        $end = strpos($schema, '#### Job edges');
        expect($start)->not->toBeFalse();
        expect($end)->not->toBeFalse();

        $table = substr($schema, (int) $start, (int) $end - (int) $start);

        foreach (DispatchStyle::cases() as $style) {
            expect($table)->toContain('| `' . $style->value . '`');
        }
    });
});

describe('JobAnalyzer — edges', function (): void {
    it('points queues from the dispatching class to the job', function (): void {
        $byTarget = [];

        foreach (queueEdges() as $edge) {
            $byTarget[$edge->target()][] = $edge->source();
        }

        expect($byTarget['job::App\\Jobs\\SendInvoice'] ?? [])
            ->toContain('controller::App\\Http\\Controllers\\OrderController')
            ->toContain('service::App\\Services\\OrderService');
    });

    it('emits one edge per dispatching class, not per call site', function (): void {
        // OrderService dispatches SendInvoice from two methods. Edge
        // identity is source + target + type, so two edges would collapse
        // into one and silently lose a label.
        $fromService = array_values(array_filter(
            queueEdges(),
            static fn(Edge $e): bool => $e->source() === 'service::App\\Services\\OrderService'
                && $e->target() === 'job::App\\Jobs\\SendInvoice',
        ));

        expect($fromService)->toHaveCount(1);
        expect($fromService[0]->metadata()['methods'])->toBe(['place', 'conditionally']);
    });

    it('labels an inline-only dispatch as running inline', function (): void {
        $warm = array_values(array_filter(
            queueEdges(),
            static fn(Edge $e): bool => $e->target() === 'job::App\\Jobs\\WarmCache',
        ));

        expect($warm)->toHaveCount(1);
        expect($warm[0]->metadata()['queued'])->toBeFalse();
        expect($warm[0]->metadata()['styles'])->toBe(['sync']);
    });

    it('turns a chain into job to job edges in order', function (): void {
        $chained = [];

        foreach (queueEdges() as $edge) {
            if (($edge->metadata()['chained'] ?? false) === true) {
                $chained[$edge->source()] = $edge->target();
            }
        }

        // Bus::chain([SendInvoice, SettleOrder, ReleaseStock])
        expect($chained['job::App\\Jobs\\SendInvoice'] ?? null)->toBe('job::App\\Jobs\\SettleOrder');
        expect($chained['job::App\\Jobs\\SettleOrder'] ?? null)->toBe('job::App\\Jobs\\ReleaseStock');
    });

    it('labels a chain link', function (): void {
        $chained = array_values(array_filter(
            queueEdges(),
            static fn(Edge $e): bool => ($e->metadata()['chained'] ?? false) === true,
        ));

        expect($chained)->not->toBeEmpty();
        foreach ($chained as $edge) {
            expect($edge->label())->toBe('then');
        }
    });

    it('emits no self-edge for a job that dispatches itself', function (): void {
        foreach (queueEdges() as $edge) {
            expect($edge->source())->not->toBe($edge->target());
        }
    });
});

describe('JobAnalyzer — graph hygiene', function (): void {
    it('emits each node ID exactly once', function (): void {
        // JsonExporter writes an analyzer's nodes straight through, so a
        // duplicate emitted here reaches the JSON contract.
        $ids = array_map(static fn(Node $n): string => $n->id(), jobAnalysis()->nodes);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('emits each edge ID exactly once', function (): void {
        $ids = array_map(static fn(Edge $e): string => $e->id(), jobAnalysis()->edges);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    it('lands every chain edge on a node it emitted', function (): void {
        $ids = array_map(static fn(Node $n): string => $n->id(), jobAnalysis()->nodes);

        foreach (queueEdges() as $edge) {
            if (($edge->metadata()['chained'] ?? false) === true) {
                expect($ids)->toContain($edge->source());
                expect($ids)->toContain($edge->target());
            }
        }
    });

    it('emits nodes only of the type it owns', function (): void {
        foreach (jobAnalysis()->nodes as $node) {
            expect($node->type())->toBe(NodeType::Job);
        }
    });
});
