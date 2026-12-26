<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Models\Enums\TableSource;
use CodeAtlas\Analyzers\Models\Extraction\TableInference;

function inference(): TableInference
{
    return new TableInference();
}

describe('TableInference — provenance', function (): void {
    it('reports a declared table as declared', function (): void {
        [$table, $source] = inference()->infer('Order', 'orders');

        expect($table)->toBe('orders');
        expect($source)->toBe(TableSource::Declared);
        expect($source->isDeclared())->toBeTrue();
    });

    it('keeps a declared name that defies the convention', function (): void {
        [$table, $source] = inference()->infer('Invoice', 'billing_invoices');

        expect($table)->toBe('billing_invoices');
        expect($source)->toBe(TableSource::Declared);
    });

    it('marks a derived name as convention, not fact', function (): void {
        [$table, $source] = inference()->infer('Order', null);

        expect($table)->toBe('orders');
        expect($source)->toBe(TableSource::Convention);
        expect($source->isDeclared())->toBeFalse();
    });

    it('treats an empty declaration as absent rather than as a table called ""', function (): void {
        [$table, $source] = inference()->infer('Order', '');

        expect($table)->toBe('orders');
        expect($source)->toBe(TableSource::Convention);
    });
});

describe('TableInference — the Laravel naming convention', function (): void {
    it('pluralizes the last studly word only', function (): void {
        expect(inference()->conventionalName('OrderItem'))->toBe('order_items');
        expect(inference()->conventionalName('BlogPostComment'))->toBe('blog_post_comments');
    });

    it('keeps runs of capitals together', function (): void {
        expect(inference()->conventionalName('APIToken'))->toBe('api_tokens');
    });

    /**
     * Laravel snake-cases *after* pluralizing, so `Category` becomes
     * `Categories` and only then `categories`. Reversing the order
     * would give `categorys`.
     */
    it('pluralizes before snake-casing', function (): void {
        expect(inference()->conventionalName('Category'))->toBe('categories');
        expect(inference()->conventionalName('ProductCategory'))->toBe('product_categories');
    });

    it('handles a single word', function (): void {
        expect(inference()->conventionalName('User'))->toBe('users');
    });
});

describe('TableInference — pluralization rules', function (): void {
    it('applies the irregulars', function (string $singular, string $plural): void {
        expect(inference()->pluralize($singular))->toBe($plural);
    })->with([
        ['Person', 'people'],
        ['Child', 'children'],
        ['Man', 'men'],
        ['Tooth', 'teeth'],
        ['Analysis', 'analyses'],
        ['Medium', 'media'],
        ['Status', 'statuses'],
    ]);

    it('leaves uncountables alone', function (string $word): void {
        expect(inference()->pluralize($word))->toBe($word);
    })->with(['Equipment', 'Series', 'Fish', 'Sheep', 'News']);

    it('adds -es after a sibilant', function (string $singular, string $plural): void {
        expect(inference()->pluralize($singular))->toBe($plural);
    })->with([
        ['Address', 'Addresses'],
        ['Box', 'Boxes'],
        ['Branch', 'Branches'],
        ['Dish', 'Dishes'],
    ]);

    it('turns consonant + y into -ies but leaves vowel + y', function (): void {
        expect(inference()->pluralize('Company'))->toBe('Companies');
        expect(inference()->pluralize('Day'))->toBe('Days');
        expect(inference()->pluralize('Key'))->toBe('Keys');
    });

    it('turns -fe and -lf into -ves', function (): void {
        expect(inference()->pluralize('Knife'))->toBe('Knives');
        expect(inference()->pluralize('Shelf'))->toBe('Shelves');
    });

    /**
     * A bare -f is left alone on purpose: "roofs" and "chiefs" are
     * commoner in table names than "rooves" and "chieves".
     */
    it('leaves a bare -f alone', function (): void {
        expect(inference()->pluralize('Roof'))->toBe('Roofs');
        expect(inference()->pluralize('Chief'))->toBe('Chiefs');
    });

    it('does not pluralize a word that is already plural', function (): void {
        expect(inference()->pluralize('Categories'))->toBe('Categories');
        expect(inference()->pluralize('Statuses'))->toBe('Statuses');
    });

    it('falls back to a trailing -s', function (): void {
        expect(inference()->pluralize('Order'))->toBe('Orders');
        expect(inference()->pluralize('Widget'))->toBe('Widgets');
    });
});
