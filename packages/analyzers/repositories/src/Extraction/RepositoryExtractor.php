<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories\Extraction;

use CodeAtlas\Analyzers\Repositories\DTOs\RepositoryData;
use CodeAtlas\Core\Ast\CallChain;
use CodeAtlas\Core\Ast\CallChainExtractor;
use CodeAtlas\Core\Ast\CallSiteExtractor;
use CodeAtlas\Core\Ast\ClassShapeExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Stmt\Class_;

/**
 * Extracts everything the Repositories result schema needs from one
 * repository class: the class shape, its call sites, the model it speaks
 * for, and which of its methods run queries.
 *
 * The AST work lives in CodeAtlas\Core\Ast; this is the thin
 * repository-specific mapping on top of it. What is specific here is the
 * reading of a call chain as a query: core reports that some sequence of
 * methods was called on a known receiver, and this decides when that
 * sequence counts as data access.
 *
 * Typed against the concrete ParsedFile because the core extractors need
 * its AST helpers, which ParsedFileInterface intentionally omits to keep
 * the contracts package free of a PhpParser\Node import.
 */
final class RepositoryExtractor
{
    /**
     * Roots that make a chain data access even though they are not
     * models: the query builder itself, and the facade that returns one.
     * A Laravel convention, so it lives in the analyzer rather than in
     * core, which holds no framework knowledge.
     */
    private const QUERY_ROOTS = [
        'Illuminate\\Support\\Facades\\DB',
        'Illuminate\\Database\\Query\\Builder',
        'Illuminate\\Database\\Eloquent\\Builder',
        'DB',
    ];

    public function __construct(private readonly ParsedFile $file) {}

    /**
     * @param array<string, string> $bindings Interface FQCN => implementation FQCN
     */
    public function extract(array $bindings = []): ?RepositoryData
    {
        $class = $this->file->findNodes(Class_::class)[0] ?? null;

        if ($class === null) {
            return null;
        }

        $shape = (new ClassShapeExtractor($this->file))->shape($class);

        if ($shape === null) {
            return null;
        }

        $siteExtractor = new CallSiteExtractor($this->file);
        $calls = $siteExtractor->extract($class);

        $chains = (new CallChainExtractor($this->file))->extract(
            $class,
            $siteExtractor->propertyTypes($class),
        );

        [$model, $modelSource] = (new ModelInference($this->file))->infer($shape, $class, $chains);

        return RepositoryData::fromShape(
            shape: $shape,
            calls: $calls,
            queries: $this->queries($chains, $model),
            model: $model,
            modelSource: $modelSource,
            interface: $this->boundInterface($shape->fqcn, $bindings),
        );
    }

    /**
     * Query-builder method names per method, in source order.
     *
     * A chain counts as a query when its root is the repository's own
     * model, any other model class, or a query builder. That is
     * deliberately narrower than "any chain": a repository that chains
     * calls on a logger or a DTO is not querying, and counting those
     * would make `query_methods` meaningless.
     *
     * @param array<string, list<CallChain>> $chains
     *
     * @return array<string, list<string>>
     */
    private function queries(array $chains, ?string $model): array
    {
        $queries = [];

        foreach ($chains as $method => $methodChains) {
            $names = [];

            foreach ($methodChains as $chain) {
                if (!$this->isQuery($chain, $model)) {
                    continue;
                }

                foreach ($chain->methods as $name) {
                    $names[] = $name;
                }
            }

            if ($names !== []) {
                $queries[$method] = $names;
            }
        }

        return $queries;
    }

    /**
     * Whether a chain is data access rather than any other fluent call.
     */
    private function isQuery(CallChain $chain, ?string $model): bool
    {
        if ($model !== null && $chain->rootFqcn === $model) {
            return true;
        }

        if (ModelInference::isModel($chain->rootFqcn)) {
            return true;
        }

        return in_array($chain->rootFqcn, self::QUERY_ROOTS, true);
    }

    /**
     * The interface this implementation is bound to, if a provider binds
     * one to it.
     *
     * @param array<string, string> $bindings
     */
    private function boundInterface(string $fqcn, array $bindings): ?string
    {
        foreach ($bindings as $abstract => $concrete) {
            if ($concrete === $fqcn) {
                return $abstract;
            }
        }

        return null;
    }
}
