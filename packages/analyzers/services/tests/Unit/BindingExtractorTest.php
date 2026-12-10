<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Services\Extraction\BindingExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

function bindingsFrom(string $code): array
{
    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return (new BindingExtractor($parsed))->extract();
}

function providerWith(string $body): string
{
    return <<<PHP
    <?php
    namespace App\Providers;

    use App\Services\OrderService;
    use App\Support\Contracts\OrderServiceInterface;
    use Illuminate\Support\ServiceProvider;

    class AppServiceProvider extends ServiceProvider
    {
        public function register(): void
        {
            {$body}
        }
    }
    PHP;
}

describe('BindingExtractor — container registrations', function (): void {
    it('reads a bind() of interface to implementation', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->bind(OrderServiceInterface::class, OrderService::class);',
        ));

        expect($bindings)->toBe([
            'App\\Support\\Contracts\\OrderServiceInterface' => 'App\\Services\\OrderService',
        ]);
    });

    it('reads every binding method the container exposes', function (string $method): void {
        $bindings = bindingsFrom(providerWith(
            "\$this->app->{$method}(OrderServiceInterface::class, OrderService::class);",
        ));

        expect($bindings)->toHaveKey('App\\Support\\Contracts\\OrderServiceInterface');
    })->with(['bind', 'singleton', 'scoped', 'bindIf', 'singletonIf', 'instance']);

    it('resolves the class instantiated by a factory closure', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->singleton(OrderServiceInterface::class, function () { return new OrderService(); });',
        ));

        expect($bindings['App\\Support\\Contracts\\OrderServiceInterface'])
            ->toBe('App\\Services\\OrderService');
    });

    it('resolves an arrow-function factory', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->singleton(OrderServiceInterface::class, fn () => new OrderService());',
        ));

        expect($bindings['App\\Support\\Contracts\\OrderServiceInterface'])
            ->toBe('App\\Services\\OrderService');
    });

    it('accepts fully qualified string literals', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->bind("App\\\\Contracts\\\\Thing", "App\\\\Services\\\\Thing");',
        ));

        expect($bindings['App\\Contracts\\Thing'])->toBe('App\\Services\\Thing');
    });

    it('resolves absolute class references without prepending the file namespace', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->bind(\\App\\Contracts\\Far::class, \\App\\Services\\Near::class);',
        ));

        expect($bindings)->toBe(['App\\Contracts\\Far' => 'App\\Services\\Near']);
    });
});

describe('BindingExtractor — what it refuses to guess', function (): void {
    it('skips a closure whose result is built dynamically', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->singleton(OrderServiceInterface::class, function ($app) { return $app->make("x"); });',
        ));

        expect($bindings)->toBe([]);
    });

    it('skips a binding with only one argument', function (): void {
        $bindings = bindingsFrom(providerWith('$this->app->singleton(OrderService::class);'));

        expect($bindings)->toBe([]);
    });

    it('skips a self-binding, which names no contract', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->bind(OrderService::class, OrderService::class);',
        ));

        expect($bindings)->toBe([]);
    });

    it('skips unqualified string literals, which cannot be a class', function (): void {
        $bindings = bindingsFrom(providerWith('$this->app->bind("cache", "redis");'));

        expect($bindings)->toBe([]);
    });

    it('ignores container methods that are not bindings', function (): void {
        $bindings = bindingsFrom(providerWith(
            '$this->app->when(OrderService::class, OrderServiceInterface::class);',
        ));

        expect($bindings)->toBe([]);
    });

    it('returns nothing for a provider that registers nothing', function (): void {
        expect(bindingsFrom(providerWith('//')))->toBe([]);
    });
});
