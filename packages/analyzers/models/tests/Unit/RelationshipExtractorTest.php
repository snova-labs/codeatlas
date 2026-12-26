<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Models\DTOs\RelationshipData;
use CodeAtlas\Analyzers\Models\Enums\RelationType;
use CodeAtlas\Analyzers\Models\Extraction\RelationshipExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;
use PhpParser\Node\Stmt\Class_;

function modelsApp(): string
{
    return __DIR__ . '/../Fixtures/app-models';
}

/**
 * @return list<RelationshipData>
 */
function relationshipsOf(string $model): array
{
    $parsed = (new PhpParser())->parse(modelsApp() . '/app/Models/' . $model . '.php');
    assert($parsed instanceof ParsedFile);

    $class = $parsed->findNodes(Class_::class)[0];
    assert($class instanceof Class_);

    return (new RelationshipExtractor($parsed))->extract($class, 'App\\Models\\' . $model);
}

function relationshipNamed(string $model, string $name): RelationshipData
{
    foreach (relationshipsOf($model) as $relationship) {
        if ($relationship->name === $name) {
            return $relationship;
        }
    }

    throw new RuntimeException("No relationship {$name} on {$model}");
}

describe('RelationshipExtractor — discovery', function (): void {
    it('finds every relationship a model declares', function (): void {
        $names = array_map(
            static fn(RelationshipData $r): string => $r->name,
            relationshipsOf('Order'),
        );

        expect($names)->toBe(['customer', 'items', 'shippedItems', 'tags', 'comments']);
    });

    it('ignores methods that declare no relationship', function (): void {
        $names = array_map(
            static fn(RelationshipData $r): string => $r->name,
            relationshipsOf('Order'),
        );

        expect($names)->not->toContain('notARelationship');
        expect($names)->not->toContain('scopeOpen');
    });

    /**
     * `$this->hasMany(...)->where(...)` still declares a hasMany: the
     * relationship call is inside the chain, not at its head.
     */
    it('sees a relationship through a chained call', function (): void {
        $relationship = relationshipNamed('Order', 'shippedItems');

        expect($relationship->type)->toBe(RelationType::HasMany);
        expect($relationship->relatedModel)->toBe('App\\Models\\OrderItem');
    });

    it('records the declaring line', function (): void {
        expect(relationshipNamed('Order', 'customer')->line)->toBeGreaterThan(0);
    });
});

describe('RelationshipExtractor — arguments', function (): void {
    it('reads the related model, foreign key and local key of a belongsTo', function (): void {
        $relationship = relationshipNamed('Order', 'customer');

        expect($relationship->type)->toBe(RelationType::BelongsTo);
        expect($relationship->relatedModel)->toBe('App\\Models\\Customer');
        expect($relationship->foreignKey)->toBe('customer_id');
        expect($relationship->localKey)->toBe('id');
    });

    it('leaves undeclared keys null rather than inventing conventions', function (): void {
        $relationship = relationshipNamed('Customer', 'orders');

        expect($relationship->relatedModel)->toBe('App\\Models\\Order');
        expect($relationship->foreignKey)->toBeNull();
        expect($relationship->localKey)->toBeNull();
    });

    /**
     * belongsToMany's second argument is the pivot table, not a foreign
     * key. Reading it positionally as one would mislabel it.
     */
    it('reads belongsToMany position 1 as the pivot table, not a foreign key', function (): void {
        $relationship = relationshipNamed('Order', 'tags');

        expect($relationship->type)->toBe(RelationType::BelongsToMany);
        expect($relationship->relatedModel)->toBe('App\\Models\\Tag');
        expect($relationship->pivotTable)->toBe('order_tag');
        expect($relationship->foreignKey)->toBeNull();
    });

    it('reads the through model of a hasManyThrough', function (): void {
        $relationship = relationshipNamed('Customer', 'invoices');

        expect($relationship->type)->toBe(RelationType::HasManyThrough);
        expect($relationship->relatedModel)->toBe('App\\Models\\Invoice');
        expect($relationship->throughModel)->toBe('App\\Models\\Order');
    });

    /**
     * morphTo names no class: its target is whatever the type column
     * holds at runtime. Reporting a related model would be a
     * fabrication.
     */
    it('reports no related model for morphTo', function (): void {
        $relationship = relationshipNamed('Comment', 'commentable');

        expect($relationship->type)->toBe(RelationType::MorphTo);
        expect($relationship->relatedModel)->toBeNull();
        expect($relationship->type->hasKnownTarget())->toBeFalse();
    });

    it('reads the related model of a morphMany, which does name one', function (): void {
        $relationship = relationshipNamed('Order', 'comments');

        expect($relationship->type)->toBe(RelationType::MorphMany);
        expect($relationship->relatedModel)->toBe('App\\Models\\Comment');
    });
});

describe('RelationshipExtractor — identity and shape', function (): void {
    it('builds the documented node ID', function (): void {
        expect(relationshipNamed('Order', 'items')->id())
            ->toBe('model_relationship::App\\Models\\Order::items');
    });

    it('reports cardinality and polymorphism in its array form', function (): void {
        $array = relationshipNamed('Order', 'items')->toArray();

        expect($array['to_many'])->toBeTrue();
        expect($array['polymorphic'])->toBeFalse();

        $morph = relationshipNamed('Order', 'comments')->toArray();

        expect($morph['to_many'])->toBeTrue();
        expect($morph['polymorphic'])->toBeTrue();
    });

    it('relates a model to itself without special-casing', function (): void {
        $relationship = relationshipNamed('Category', 'children');

        expect($relationship->modelFqcn)->toBe('App\\Models\\Category');
        expect($relationship->relatedModel)->toBe('App\\Models\\Category');
    });
});
