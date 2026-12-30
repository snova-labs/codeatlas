<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\PolicyAnalyzer;
use CodeAtlas\Contracts\Enums\EdgeType;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Contracts\Graph\Edge;
use CodeAtlas\Contracts\Graph\Node;
use CodeAtlas\Contracts\ValueObjects\AnalysisResult;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

function policyAnalysis(): AnalysisResult
{
    static $result = null;

    if ($result === null) {
        $context = Scanner::default()->scan(__DIR__ . '/../Fixtures/app-policies');
        $result = (new PolicyAnalyzer(new PhpParser()))->analyze($context);
    }

    return $result;
}

function policyNode(string $fqcn): ?Node
{
    foreach (policyAnalysis()->nodes as $node) {
        if ($node->id() === 'policy::' . $fqcn) {
            return $node;
        }
    }

    return null;
}

function gateNode(string $ability): ?Node
{
    foreach (policyAnalysis()->nodes as $node) {
        if ($node->id() === 'gate::' . $ability) {
            return $node;
        }
    }

    return null;
}

/**
 * @return list<Edge>
 */
function policyEdgesFrom(string $source): array
{
    return array_values(array_filter(
        policyAnalysis()->edges,
        static fn(Edge $e): bool => $e->source() === $source,
    ));
}

describe('PolicyAnalyzer', function (): void {
    it('reads every file the scanner hands it', function (): void {
        expect(policyAnalysis()->errors)->toBe([]);
        expect(policyAnalysis()->metadata['files_skipped'])->toBe(0);
        expect(policyAnalysis()->metadata['files_analyzed'])->toBeGreaterThan(0);
    });

    it('declares the node types it produces', function (): void {
        $analyzer = new PolicyAnalyzer(new PhpParser());

        expect($analyzer->name())->toBe('policies');
        expect($analyzer->supportedNodeTypes())->toBe([NodeType::Policy, NodeType::Gate]);
    });

    it('emits a node for every policy and gate it found, and nothing else', function (): void {
        $types = array_unique(array_map(
            static fn(Node $n): string => $n->type()->value,
            policyAnalysis()->nodes,
        ));

        sort($types);

        expect($types)->toBe(['gate', 'policy']);
        expect(policyAnalysis()->nodes)->toHaveCount(
            policyAnalysis()->metadata['policies'] + policyAnalysis()->metadata['gates'],
        );
    });

    it('gives every node a unique id', function (): void {
        $ids = array_map(static fn(Node $n): string => $n->id(), policyAnalysis()->nodes);

        expect($ids)->toHaveCount(count(array_unique($ids)));
    });

    describe('model pairing', function (): void {
        it('takes a registered pairing as declared', function (): void {
            $meta = policyNode('App\Policies\OrderPolicy')?->metadata();

            expect($meta['model'])->toBe('App\Models\Order');
            expect($meta['model_source'])->toBe('registered');
            expect($meta['registered'])->toBeTrue();
        });

        it('reads a #[UsePolicy] attribute on the model', function (): void {
            $meta = policyNode('App\Policies\InvoicePolicy')?->metadata();

            expect($meta['model'])->toBe('App\Models\Invoice');
            expect($meta['model_source'])->toBe('attribute');
            expect($meta['registered'])->toBeTrue();
        });

        it("reads an ability's type hint when nothing registers the policy", function (): void {
            $meta = policyNode('App\Policies\CommentPolicy')?->metadata();

            expect($meta['model'])->toBe('App\Models\Comment');
            expect($meta['model_source'])->toBe('type_hint');
            expect($meta['registered'])->toBeFalse();
        });

        it('marks a model reached by naming convention alone as a guess', function (): void {
            $node = policyNode('App\Policies\TagPolicy');

            expect($node?->metadata()['model'])->toBe('App\Models\Tag');
            expect($node?->metadata()['model_source'])->toBe('convention');
            expect($node?->tags())->toContain('model-inferred');
        });

        it('reports no model rather than inventing one', function (): void {
            $node = policyNode('App\Policies\ReportPolicy');

            expect($node?->metadata()['model'])->toBeNull();
            expect($node?->metadata()['model_source'])->toBeNull();
            expect($node?->tags())->toContain('no-model');
        });

        it('labels an inferred pairing differently from a declared one', function (): void {
            $labels = [];

            foreach (policyAnalysis()->edges as $edge) {
                if ($edge->type() === EdgeType::Authorizes) {
                    $labels[$edge->source()] = $edge->label();
                }
            }

            expect($labels['policy::App\Policies\OrderPolicy'])->toBe('model');
            expect($labels['policy::App\Policies\TagPolicy'])->toBe('model (inferred)');
        });
    });

    describe('abilities', function (): void {
        it('lists the abilities a policy declares, in source order', function (): void {
            $abilities = array_column(
                policyNode('App\Policies\OrderPolicy')?->metadata()['abilities'] ?? [],
                'name',
            );

            expect($abilities)->toBe(['viewAny', 'view', 'update', 'delete']);
        });

        it('keeps before and after out of the ability list and records them as hooks', function (): void {
            $node = policyNode('App\Policies\OrderPolicy');

            expect($node?->metadata()['before_hook'])->toBeTrue();
            expect($node?->tags())->toContain('has-before-hook');
            expect(array_column($node?->metadata()['abilities'] ?? [], 'name'))->not->toContain('before');
        });

        it('names an ability that is checked but never declared', function (): void {
            $node = policyNode('App\Policies\OrderPolicy');

            expect($node?->metadata()['unimplemented_abilities'])->toBe(['archive']);
            expect($node?->tags())->toContain('missing-abilities');
        });

        it('names a declared ability that nothing checks', function (): void {
            expect(policyNode('App\Policies\OrderPolicy')?->metadata()['unchecked_abilities'])
                ->toBe(['viewAny', 'delete']);
        });
    });

    describe('findings', function (): void {
        it('reports a policy nothing checks anywhere', function (): void {
            $node = policyNode('App\Policies\AuditLogPolicy');

            expect($node?->tags())->toContain('never-checked');
            expect($node?->metadata()['checked_by'])->toBe([]);
            expect(policyAnalysis()->metadata['policies_never_checked'])->toBe(1);
        });

        it('does not call an abstract base policy unchecked', function (): void {
            $node = policyNode('App\Policies\BasePolicy');

            expect($node?->tags())->toContain('abstract');
            expect($node?->tags())->not->toContain('never-checked');
        });

        it('reports a policy reached only by checks that return a boolean', function (): void {
            $node = policyNode('App\Policies\InvoicePolicy');

            expect($node?->tags())->toContain('advisory-only');
            expect(policyAnalysis()->metadata['policies_advisory_only'])->toBe(1);
        });

        it('does not call a policy advisory when route middleware enforces it', function (): void {
            expect(policyNode('App\Policies\CommentPolicy')?->tags())->not->toContain('advisory-only');
        });

        it('counts a policy behind a checked gate as reached', function (): void {
            // ReportPolicy is named only as the view-reports handler. Counting
            // direct checks alone would report a working rule as dead.
            $node = policyNode('App\Policies\ReportPolicy');

            expect($node?->metadata()['backs_gate'])->toBeTrue();
            expect($node?->tags())->not->toContain('never-checked');
        });
    });

    describe('checks', function (): void {
        it('resolves every check in the fixture to a policy or a gate', function (): void {
            expect(policyAnalysis()->metadata['unresolved_checks'])->toBe(0);
            expect(policyAnalysis()->metadata['checks'])->toBeGreaterThan(0);
        });

        it('finds a policy authorized only through route middleware', function (): void {
            // Nothing in any class body mentions the comment policy: reading
            // PHP classes alone would call this rule dead.
            $node = policyNode('App\Policies\CommentPolicy');

            expect($node?->tags())->not->toContain('never-checked');
            expect($node?->metadata()['checked_by'])->toContain('web.php');
            expect(array_column($node?->metadata()['checks'] ?? [], 'style'))->toContain('middleware');
        });

        it('names the classes that check a policy', function (): void {
            expect(policyNode('App\Policies\OrderPolicy')?->metadata()['checked_by'])
                ->toBe(['App\Http\Controllers\OrderController']);
        });

        it('emits one edge per checking class, labelled with the abilities it checks', function (): void {
            $edges = array_values(array_filter(
                policyEdgesFrom('controller::App\Http\Controllers\OrderController'),
                static fn(Edge $e): bool => $e->target() === 'policy::App\Policies\OrderPolicy',
            ));

            expect($edges)->toHaveCount(1);
            expect($edges[0]->label())->toBe('3 abilities');
            expect($edges[0]->type())->toBe(EdgeType::Calls);
        });

        it('invents no node for the route file that holds a can: check', function (): void {
            $ids = array_map(static fn(Node $n): string => $n->id(), policyAnalysis()->nodes);

            expect($ids)->not->toContain('policy::web.php');

            foreach (policyAnalysis()->edges as $edge) {
                expect($edge->source())->not->toContain('web.php');
            }
        });
    });

    describe('gates', function (): void {
        it('records a gate backed by a policy method and edges to it', function (): void {
            $node = gateNode('view-reports');

            expect($node?->metadata()['handler'])->toBe('App\Policies\ReportPolicy::view');
            expect($node?->metadata()['closure'])->toBeFalse();

            $edges = array_values(array_filter(
                policyEdgesFrom('gate::view-reports'),
                static fn(Edge $e): bool => $e->target() === 'policy::App\Policies\ReportPolicy',
            ));

            expect($edges)->toHaveCount(1);
            expect($edges[0]->label())->toBe('view');
        });

        it('records a closure gate as existing with no handler', function (): void {
            $node = gateNode('access-admin-panel');

            expect($node?->tags())->toContain('closure');
            expect($node?->metadata()['handler'])->toBeNull();
            expect(policyEdgesFrom('gate::access-admin-panel'))->toBe([]);
        });

        it('reports a gate nothing checks', function (): void {
            expect(gateNode('impersonate-user')?->tags())->toContain('never-checked');
            expect(policyAnalysis()->metadata['gates_never_checked'])->toBe(1);
        });

        it('names where a gate was defined', function (): void {
            expect(gateNode('view-reports')?->metadata()['defined_in'])
                ->toBe('App\Providers\AuthServiceProvider');
        });

        it('finds a gate checked from a service as well as a controller', function (): void {
            expect(gateNode('view-reports')?->metadata()['checked_by'])->toBe([
                'App\Http\Controllers\OrderController',
                'App\Services\AdminService',
            ]);
        });
    });

    it('reports counts that agree with the nodes it emitted', function (): void {
        $meta = policyAnalysis()->metadata;

        $policies = array_filter(policyAnalysis()->nodes, static fn(Node $n): bool => $n->type() === NodeType::Policy);
        $gates = array_filter(policyAnalysis()->nodes, static fn(Node $n): bool => $n->type() === NodeType::Gate);

        expect($meta['policies'])->toBe(count($policies));
        expect($meta['gates'])->toBe(count($gates));

        expect($meta['policies_never_checked'])->toBe(count(array_filter(
            $policies,
            static fn(Node $n): bool => in_array('never-checked', $n->tags(), true),
        )));
        expect($meta['policies_advisory_only'])->toBe(count(array_filter(
            $policies,
            static fn(Node $n): bool => in_array('advisory-only', $n->tags(), true),
        )));
        expect($meta['models_inferred'])->toBe(count(array_filter(
            $policies,
            static fn(Node $n): bool => in_array('model-inferred', $n->tags(), true),
        )));
        expect($meta['gates_never_checked'])->toBe(count(array_filter(
            $gates,
            static fn(Node $n): bool => in_array('never-checked', $n->tags(), true),
        )));
    });
});
