<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Models\DTOs\ModelData;
use CodeAtlas\Analyzers\Models\Enums\TableSource;
use CodeAtlas\Analyzers\Models\Extraction\ModelExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @param array<string, list<string>> $observers
 */
function extractModel(string $model, array $observers = []): ModelData
{
    $parsed = (new PhpParser())->parse(__DIR__ . '/../Fixtures/app-models/app/Models/' . $model . '.php');
    assert($parsed instanceof ParsedFile);

    $data = (new ModelExtractor($parsed))->extract($observers);
    assert($data instanceof ModelData);

    return $data;
}

describe('ModelExtractor — identity', function (): void {
    it('extracts identity and hierarchy', function (): void {
        $model = extractModel('Order');

        expect($model->fqcn)->toBe('App\\Models\\Order');
        expect($model->name)->toBe('Order');
        expect($model->namespace)->toBe('App\\Models');
        expect($model->parent)->toBe('Illuminate\\Database\\Eloquent\\Model');
        expect($model->abstract)->toBeFalse();
        expect($model->line)->toBeGreaterThan(0);
    });

    it('resolves trait names to FQCNs', function (): void {
        expect(extractModel('Order')->traits)->toBe([
            'Illuminate\\Database\\Eloquent\\Factories\\HasFactory',
            'App\\Support\\Concerns\\Sluggable',
            'Illuminate\\Database\\Eloquent\\SoftDeletes',
        ]);
    });

    it('marks an abstract model abstract', function (): void {
        expect(extractModel('AbstractModel')->abstract)->toBeTrue();
    });
});

describe('ModelExtractor — table', function (): void {
    it('reads a declared table', function (): void {
        $model = extractModel('Order');

        expect($model->table)->toBe('orders');
        expect($model->tableSource)->toBe(TableSource::Declared);
    });

    it('derives an undeclared table and says it derived it', function (): void {
        $model = extractModel('Customer');

        expect($model->table)->toBe('customers');
        expect($model->tableSource)->toBe(TableSource::Convention);
    });

    it('derives an irregular plural', function (): void {
        expect(extractModel('Person')->table)->toBe('people');
    });

    it('derives a multi-word name', function (): void {
        expect(extractModel('OrderItem')->table)->toBe('order_items');
    });
});

describe('ModelExtractor — casts', function (): void {
    it('reads the $casts property', function (): void {
        expect(extractModel('Order')->casts)->toBe([
            'placed_at' => 'datetime',
            'total' => 'decimal:2',
        ]);
    });

    /**
     * Laravel 11 moved casts from a property to a method. A
     * property-only reader reports nothing at all for a current model,
     * which looks identical to a model that casts nothing.
     */
    it('reads a Laravel 11 casts() method', function (): void {
        expect(extractModel('Customer')->casts)->toBe([
            'verified_at' => 'immutable_datetime',
            'preferences' => 'array',
        ]);
    });

    it('reports no casts as an empty array', function (): void {
        expect(extractModel('Person')->casts)->toBe([]);
    });
});

describe('ModelExtractor — mass assignment', function (): void {
    it('reads $fillable, $hidden and $appends', function (): void {
        $model = extractModel('Order');

        expect($model->fillable)->toBe(['reference', 'status', 'total']);
        expect($model->hidden)->toBe(['internal_note']);
        expect($model->appends)->toBe(['display_total']);
    });

    /**
     * An undeclared $fillable is null, not []: "this model says nothing
     * about mass assignment" and "this model permits nothing" are
     * different states, and the second is a deliberate lock.
     */
    it('distinguishes an undeclared list from an empty one', function (): void {
        expect(extractModel('Order')->guarded)->toBeNull();
        expect(extractModel('Customer')->guarded)->toBe([]);
        expect(extractModel('Customer')->fillable)->toBeNull();
    });

    it('flags a model that has turned protection off', function (): void {
        expect(extractModel('Customer')->massAssignable())->toBeTrue();
    });

    it('does not flag a model that guards a column', function (): void {
        expect(extractModel('AbstractModel')->guarded)->toBe(['id']);
        expect(extractModel('AbstractModel')->massAssignable())->toBeFalse();
    });

    it('does not flag a model that declares $fillable', function (): void {
        expect(extractModel('Order')->massAssignable())->toBeFalse();
    });
});

describe('ModelExtractor — scopes, events and factories', function (): void {
    it('reports scopes under the name a caller writes', function (): void {
        expect(extractModel('Order')->scopes)->toBe(['open', 'recent']);
    });

    it('reads $dispatchesEvents', function (): void {
        expect(extractModel('Order')->events)->toBe(['created' => 'App\\Events\\OrderPlaced']);
    });

    it('names the factory of a model that uses HasFactory', function (): void {
        expect(extractModel('Order')->factory)->toBe('Database\\Factories\\OrderFactory');
        expect(extractModel('OrderItem')->factory)->toBe('Database\\Factories\\OrderItemFactory');
    });

    /**
     * The convention is what HasFactory applies. Naming a factory for a
     * model without the trait would invent a class that need not exist.
     */
    it('names no factory for a model without HasFactory', function (): void {
        expect(extractModel('Customer')->factory)->toBeNull();
    });
});

describe('ModelExtractor — observers', function (): void {
    it('reads the #[ObservedBy] attribute', function (): void {
        expect(extractModel('Order')->observers)->toBe(['App\\Observers\\OrderObserver']);
    });

    it('accepts observers registered in a provider', function (): void {
        $model = extractModel('Customer', [
            'App\\Models\\Customer' => ['App\\Observers\\CustomerObserver'],
        ]);

        expect($model->observers)->toBe(['App\\Observers\\CustomerObserver']);
    });

    it('ignores provider registrations for other models', function (): void {
        $model = extractModel('Person', [
            'App\\Models\\Customer' => ['App\\Observers\\CustomerObserver'],
        ]);

        expect($model->observers)->toBe([]);
    });

    it('merges attribute and provider registrations without repeating one', function (): void {
        $model = extractModel('Order', [
            'App\\Models\\Order' => ['App\\Observers\\OrderObserver', 'App\\Observers\\CustomerObserver'],
        ]);

        expect($model->observers)->toBe([
            'App\\Observers\\OrderObserver',
            'App\\Observers\\CustomerObserver',
        ]);
    });
});

describe('ModelExtractor — related models', function (): void {
    it('lists each related model once, in declaration order', function (): void {
        // Order declares two relationships to OrderItem.
        expect(extractModel('Order')->relatedModels())->toBe([
            'App\\Models\\Customer',
            'App\\Models\\OrderItem',
            'App\\Models\\Tag',
            'App\\Models\\Comment',
        ]);
    });

    it('groups every relationship reaching one target', function (): void {
        $relationships = extractModel('Order')->relationshipsTo('App\\Models\\OrderItem');

        expect($relationships)->toHaveCount(2);
        expect(array_map(static fn($r): string => $r->name, $relationships))
            ->toBe(['items', 'shippedItems']);
    });

    it('omits a relationship with no known target', function (): void {
        $model = extractModel('Comment');

        expect($model->relationships)->toHaveCount(1);
        expect($model->relatedModels())->toBe([]);
    });
});
