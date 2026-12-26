<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\DTOs;

use CodeAtlas\Analyzers\Models\Enums\RelationType;
use CodeAtlas\Contracts\Enums\NodeType;

/**
 * One relationship declared by a model.
 *
 * Conforms to the `relationships` entries of the Models result in
 * JSON_SCHEMA.md.
 */
final readonly class RelationshipData
{
    public function __construct(
        public string $modelFqcn,
        public string $name,
        public RelationType $type,
        public ?string $relatedModel,
        public ?string $foreignKey,
        public ?string $localKey,
        public ?string $pivotTable,
        public ?string $throughModel,
        public int $line,
    ) {}

    /**
     * `model_relationship::App\Models\User::orders`, per the node ID
     * convention in JSON_SCHEMA.md.
     */
    public function id(): string
    {
        return NodeType::ModelRelationship->id($this->modelFqcn . '::' . $this->name);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'name' => $this->name,
            'type' => $this->type->value,
            'related_model' => $this->relatedModel,
            'foreign_key' => $this->foreignKey,
            'local_key' => $this->localKey,
            'pivot_table' => $this->pivotTable,
            'through_model' => $this->throughModel,
            'to_many' => $this->type->isToMany(),
            'polymorphic' => $this->type->isPolymorphic(),
            'line' => $this->line,
        ];
    }
}
