<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\DTOs;

use CodeAtlas\Analyzers\Models\Enums\TableSource;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\MethodShape;

/**
 * One Eloquent model, shaped for the Models result in JSON_SCHEMA.md.
 *
 * Beyond the documented fields this carries `table_source` (whether the
 * table name was declared or derived), the class hierarchy, and the
 * method list the other class analyzers emit. The schema section
 * documents these additions.
 */
final readonly class ModelData
{
    /**
     * @param list<RelationshipData> $relationships
     * @param list<string> $scopes Local scope names, without the `scope` prefix
     * @param array<string, string> $casts
     * @param list<string>|null $fillable null when the model does not declare it
     * @param list<string>|null $guarded null when the model does not declare it
     * @param list<string> $hidden
     * @param list<string> $appends
     * @param list<string> $observers
     * @param array<string, string> $events Eloquent event => event class
     * @param list<string> $interfaces
     * @param list<string> $traits
     * @param list<MethodShape> $methods
     */
    public function __construct(
        public string $fqcn,
        public string $name,
        public ?string $namespace,
        public string $table,
        public TableSource $tableSource,
        public array $relationships,
        public array $scopes,
        public array $casts,
        public ?array $fillable,
        public ?array $guarded,
        public array $hidden,
        public array $appends,
        public array $observers,
        public array $events,
        public ?string $factory,
        public ?string $parent,
        public array $interfaces,
        public array $traits,
        public array $methods,
        public bool $abstract,
        public int $line,
    ) {}

    /**
     * Models this one is related to, each once, in declaration order.
     *
     * A model with four relationships to the same target should produce
     * one edge carrying four relationships, not four edges that would
     * collapse into one and lose three labels — edge identity is source
     * + target + type (see Edge::make).
     *
     * @return list<string>
     */
    public function relatedModels(): array
    {
        $models = [];

        foreach ($this->relationships as $relationship) {
            if ($relationship->relatedModel === null) {
                continue;
            }

            if (!in_array($relationship->relatedModel, $models, true)) {
                $models[] = $relationship->relatedModel;
            }
        }

        return $models;
    }

    /**
     * The relationships pointing at one related model.
     *
     * @return list<RelationshipData>
     */
    public function relationshipsTo(string $relatedModel): array
    {
        return array_values(array_filter(
            $this->relationships,
            static fn(RelationshipData $r): bool => $r->relatedModel === $relatedModel,
        ));
    }

    /**
     * Whether mass assignment is unguarded: `protected $guarded = []`
     * with no `$fillable` to narrow it. Worth surfacing — it is the
     * shape that lets any request field reach any column.
     */
    public function massAssignable(): bool
    {
        return $this->guarded === [] && ($this->fillable === null || $this->fillable === []);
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
            'table' => $this->table,
            'table_source' => $this->tableSource->value,
            'relationships' => array_map(
                static fn(RelationshipData $r): array => $r->toArray(),
                $this->relationships,
            ),
            'scopes' => $this->scopes,
            'casts' => $this->casts,
            'fillable' => $this->fillable,
            'guarded' => $this->guarded,
            'hidden' => $this->hidden,
            'appends' => $this->appends,
            'observers' => $this->observers,
            'events' => $this->events,
            'factory' => $this->factory,
            'parent' => $this->parent,
            'interfaces' => $this->interfaces,
            'traits' => $this->traits,
            'methods' => array_map(
                static fn(MethodShape $m): array => $m->toArray(),
                $this->methods,
            ),
            'abstract' => $this->abstract,
        ];
    }

    /**
     * @param list<RelationshipData> $relationships
     * @param list<string> $scopes
     * @param array<string, string> $casts
     * @param list<string>|null $fillable
     * @param list<string>|null $guarded
     * @param list<string> $hidden
     * @param list<string> $appends
     * @param list<string> $observers
     * @param array<string, string> $events
     */
    public static function fromShape(
        ClassShape $shape,
        string $table,
        TableSource $tableSource,
        array $relationships,
        array $scopes,
        array $casts,
        ?array $fillable,
        ?array $guarded,
        array $hidden,
        array $appends,
        array $observers,
        array $events,
        ?string $factory,
    ): self {
        return new self(
            fqcn: $shape->fqcn,
            name: $shape->name,
            namespace: $shape->namespace,
            table: $table,
            tableSource: $tableSource,
            relationships: $relationships,
            scopes: $scopes,
            casts: $casts,
            fillable: $fillable,
            guarded: $guarded,
            hidden: $hidden,
            appends: $appends,
            observers: $observers,
            events: $events,
            factory: $factory,
            parent: $shape->parent,
            interfaces: $shape->interfaces,
            traits: $shape->traits,
            methods: $shape->methods,
            abstract: $shape->abstract,
            line: $shape->lineStart,
        );
    }
}
