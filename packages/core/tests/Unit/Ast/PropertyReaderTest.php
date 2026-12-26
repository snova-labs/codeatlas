<?php

declare(strict_types=1);

use CodeAtlas\Core\Ast\PropertyReader;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;
use PhpParser\Node\Stmt\Class_;

function propertyFixture(): ParsedFile
{
    $code = (string) file_get_contents(__DIR__ . '/../../Fixtures/Ast/Properties.php.txt');
    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return $parsed;
}

function reader(): array
{
    $file = propertyFixture();
    $class = $file->findNodes(Class_::class)[0];
    assert($class instanceof Class_);

    return [new PropertyReader($file), $class];
}

describe('has', function (): void {
    it('distinguishes a declared empty value from an absent property', function (): void {
        [$reader, $class] = reader();

        // `protected $guarded = []` turns mass-assignment protection off;
        // a model that never mentions $guarded has not done that.
        expect($reader->has($class, 'guarded'))->toBeTrue();
        expect($reader->strings($class, 'guarded'))->toBe([]);
        expect($reader->has($class, 'appends'))->toBeFalse();
        expect($reader->strings($class, 'appends'))->toBeNull();
    });
});

describe('string', function (): void {
    it('reads a string literal default', function (): void {
        [$reader, $class] = reader();

        expect($reader->string($class, 'table'))->toBe('orders');
    });

    it('resolves a class reference through use statements', function (): void {
        [$reader, $class] = reader();

        expect($reader->string($class, 'connection'))->toBe('App\\Models\\Order');
    });

    it('reads numbers and booleans as strings', function (): void {
        [$reader, $class] = reader();

        expect($reader->string($class, 'perPage'))->toBe('25');
        expect($reader->string($class, 'timestamps'))->toBe('false');
    });

    it('reports an unreadable default as absent rather than guessing', function (): void {
        [$reader, $class] = reader();

        // `strtoupper('nope')` is a call: reading it would mean evaluating it.
        expect($reader->has($class, 'computed'))->toBeTrue();
        expect($reader->string($class, 'computed'))->toBeNull();
    });

    it('returns null for a property the class does not declare', function (): void {
        [$reader, $class] = reader();

        expect($reader->string($class, 'nothingHere'))->toBeNull();
    });
});

describe('strings', function (): void {
    it('reads a list of string literals', function (): void {
        [$reader, $class] = reader();

        expect($reader->strings($class, 'fillable'))->toBe(['reference', 'status', 'total']);
    });

    it('resolves class references inside a list', function (): void {
        [$reader, $class] = reader();

        expect($reader->strings($class, 'observers'))->toBe(['App\\Observers\\OrderObserver']);
    });

    it('keeps the readable entries of a partly dynamic list', function (): void {
        [$reader, $class] = reader();

        expect($reader->strings($class, 'mixedBag'))->toBe(['readable', 'also-readable']);
    });

    it('skips entries it cannot resolve statically', function (): void {
        [$reader, $class] = reader();

        // self::SECRET is a class constant, not `::class`, so it is not read.
        expect($reader->strings($class, 'hidden'))->toBe(['internal_note']);
    });

    it('returns an empty list when the declared default is not an array', function (): void {
        [$reader, $class] = reader();

        expect($reader->strings($class, 'notAnArray'))->toBe([]);
    });
});

describe('map', function (): void {
    it('reads a keyed array', function (): void {
        [$reader, $class] = reader();

        expect($reader->map($class, 'casts'))->toBe([
            'placed_at' => 'datetime',
            'total' => 'decimal:2',
            'meta' => 'array',
        ]);
    });

    it('resolves class references in values', function (): void {
        [$reader, $class] = reader();

        expect($reader->map($class, 'dispatchesEvents'))->toBe([
            'created' => 'App\\Events\\OrderPlaced',
        ]);
    });

    it('ignores entries without a key', function (): void {
        [$reader, $class] = reader();

        // $fillable is a list, so every item is keyless.
        expect($reader->map($class, 'fillable'))->toBe([]);
    });

    it('returns null for an undeclared property', function (): void {
        [$reader, $class] = reader();

        expect($reader->map($class, 'nothingHere'))->toBeNull();
    });
});

describe('mapFromMethod', function (): void {
    it('reads a literal array returned by a method', function (): void {
        [$reader, $class] = reader();

        // Laravel 11 moved $casts to a casts() method; a property-only
        // reader would report nothing for a current model.
        expect($reader->mapFromMethod($class, 'casts'))->toBe([
            'placed_at' => 'immutable_datetime',
            'flags' => 'collection',
        ]);
    });

    it('leaves a value built up in statements alone', function (): void {
        [$reader, $class] = reader();

        expect($reader->mapFromMethod($class, 'builtFromStatements'))->toBeNull();
    });

    it('returns null when the method is absent', function (): void {
        [$reader, $class] = reader();

        expect($reader->mapFromMethod($class, 'nothingHere'))->toBeNull();
    });
});

describe('int', function (): void {
    it('reads a whole-number default as an int', function (): void {
        [$reader, $class] = reader();

        expect($reader->int($class, 'tries'))->toBe(3);
        expect($reader->int($class, 'perPage'))->toBe(25);
    });

    it('keeps a literal int apart from a string that looks like one', function (): void {
        // string() hands back "3" for both, which would put the wrong type
        // in the JSON contract.
        [$reader, $class] = reader();

        expect($reader->int($class, 'stringyTries'))->toBeNull();
        expect($reader->string($class, 'stringyTries'))->toBe('3');
    });

    it('leaves a computed default alone rather than half-interpreting it', function (): void {
        [$reader, $class] = reader();

        expect($reader->int($class, 'computedTries'))->toBeNull();
    });

    it('returns null for an absent property', function (): void {
        [$reader, $class] = reader();

        expect($reader->int($class, 'neverDeclared'))->toBeNull();
    });

    it('returns null for a property that is not a number', function (): void {
        [$reader, $class] = reader();

        expect($reader->int($class, 'table'))->toBeNull();
    });
});

describe('ints', function (): void {
    it('reads a list of whole numbers', function (): void {
        [$reader, $class] = reader();

        expect($reader->ints($class, 'backoff'))->toBe([10, 30, 60]);
    });

    it('reads a bare number as a single-element list', function (): void {
        // Laravel accepts $backoff = 10 and $backoff = [10] alike.
        [$reader, $class] = reader();

        expect($reader->ints($class, 'singleBackoff'))->toBe([15]);
    });

    it('skips entries that are not numbers rather than guessing', function (): void {
        [$reader, $class] = reader();

        expect($reader->ints($class, 'mixedBackoff'))->toBe([10, 60]);
    });

    it('distinguishes an absent property from a declared empty list', function (): void {
        [$reader, $class] = reader();

        expect($reader->ints($class, 'neverDeclared'))->toBeNull();
        expect($reader->ints($class, 'guarded'))->toBe([]);
    });

    it('returns an empty list for a non-array, non-numeric default', function (): void {
        [$reader, $class] = reader();

        expect($reader->ints($class, 'table'))->toBe([]);
    });
});
