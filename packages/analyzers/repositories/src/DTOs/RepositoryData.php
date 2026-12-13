<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories\DTOs;

use CodeAtlas\Analyzers\Repositories\Enums\ModelSource;
use CodeAtlas\Core\Ast\CallSite;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\DependencyShape;
use CodeAtlas\Core\Ast\MethodShape;

/**
 * A fully extracted repository class, mapped 1:1 to the Repositories
 * result schema in JSON_SCHEMA.md. The node ID is repository::{fqcn} —
 * exactly what the controller and service analyzers' DependsOn and Calls
 * edges already target, so the graphs join without any analyzer knowing
 * about another.
 *
 * `model` and `modelSource` are the two fields that make this analyzer
 * worth having: the layer between a service and a model is the only
 * place that answers which model a data-access class speaks for, and
 * the source records how confidently.
 */
final readonly class RepositoryData
{
    /**
     * @param list<string> $interfaces
     * @param list<string> $traits
     * @param list<MethodShape> $methods
     * @param list<DependencyShape> $dependencies
     * @param array<string, list<CallSite>> $calls Call sites keyed by method name
     * @param array<string, list<string>> $queries Query-builder method names keyed by method name
     */
    public function __construct(
        public string $fqcn,
        public string $name,
        public ?string $namespace,
        public ?string $parent,
        public ?string $interface,
        public ?string $model,
        public ?ModelSource $modelSource,
        public array $interfaces,
        public array $traits,
        public array $methods,
        public array $dependencies,
        public array $calls,
        public array $queries,
        public bool $abstract,
        public int $line,
    ) {}

    /**
     * @param array<string, list<CallSite>> $calls
     * @param array<string, list<string>> $queries
     */
    public static function fromShape(
        ClassShape $shape,
        array $calls,
        array $queries,
        ?string $model = null,
        ?ModelSource $modelSource = null,
        ?string $interface = null,
    ): self {
        return new self(
            fqcn: $shape->fqcn,
            name: $shape->name,
            namespace: $shape->namespace,
            parent: $shape->parent,
            interface: $interface,
            model: $model,
            modelSource: $modelSource,
            interfaces: $shape->interfaces,
            traits: $shape->traits,
            methods: $shape->declaredMethods(),
            dependencies: $shape->dependencies,
            calls: $calls,
            queries: $queries,
            abstract: $shape->abstract,
            line: $shape->lineStart,
        );
    }

    /**
     * The repository's actual data-access surface: every method that
     * runs at least one query, as opposed to its mapping and formatting
     * helpers.
     *
     * @return list<string>
     */
    public function queryMethods(): array
    {
        $methods = [];

        foreach ($this->methods as $method) {
            if (($this->queries[$method->name] ?? []) !== []) {
                $methods[] = $method->name;
            }
        }

        return $methods;
    }

    /**
     * Every distinct class this repository calls into.
     *
     * @return list<string>
     */
    public function calledClasses(): array
    {
        $classes = [];

        foreach ($this->calls as $sites) {
            foreach ($sites as $site) {
                $classes[$site->targetFqcn] = true;
            }
        }

        return array_keys($classes);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'fqcn' => $this->fqcn,
            'name' => $this->name,
            'namespace' => $this->namespace,
            'parent' => $this->parent,
            'interface' => $this->interface,
            'model' => $this->model,
            'model_source' => $this->modelSource?->value,
            'interfaces' => $this->interfaces,
            'traits' => $this->traits,
            'query_methods' => $this->queryMethods(),
            'methods' => array_map(
                fn(MethodShape $m): array => [
                    ...$m->toArray(),
                    'calls' => array_map(
                        static fn(CallSite $c): string => $c->reference(),
                        $this->calls[$m->name] ?? [],
                    ),
                    'queries' => $this->queries[$m->name] ?? [],
                ],
                $this->methods,
            ),
            'dependencies' => array_map(
                static fn(DependencyShape $d): array => $d->toArray(),
                $this->dependencies,
            ),
            'abstract' => $this->abstract,
        ];
    }
}
