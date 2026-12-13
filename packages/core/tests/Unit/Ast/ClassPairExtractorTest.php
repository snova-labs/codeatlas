<?php

declare(strict_types=1);

use CodeAtlas\Core\Ast\ClassPairExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @param list<string> $methods
 *
 * @return array<string, string>
 */
function pairsFrom(string $body, array $methods = ['register']): array
{
    $code = <<<PHP
    <?php

    namespace App\\Wiring;

    use App\\Contracts\\Clock;
    use App\\Support\\SystemClock;

    class Wiring
    {
        public function boot(): void
        {
    {$body}
        }
    }
    PHP;

    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return (new ClassPairExtractor($parsed))->extract($methods);
}

describe('ClassPairExtractor', function (): void {
    it('reads a pair of ::class references', function (): void {
        expect(pairsFrom('        $this->c->register(Clock::class, SystemClock::class);'))
            ->toBe(['App\\Contracts\\Clock' => 'App\\Support\\SystemClock']);
    });

    it('resolves both sides through use statements', function (): void {
        // Written as short names; only the imports make them qualified.
        $pairs = pairsFrom('        $this->c->register(Clock::class, SystemClock::class);');

        expect(array_key_first($pairs))->toBe('App\\Contracts\\Clock');
        expect(reset($pairs))->toBe('App\\Support\\SystemClock');
    });

    it('knows nothing about any framework: the caller names the methods', function (): void {
        $body = '        $this->c->wireUpSomething(Clock::class, SystemClock::class);';

        expect(pairsFrom($body, ['wireUpSomething']))
            ->toBe(['App\\Contracts\\Clock' => 'App\\Support\\SystemClock']);
        expect(pairsFrom($body, ['register']))->toBe([]);
    });

    it('accepts several method names at once', function (): void {
        $body = <<<'PHP'
                $this->c->bind(Clock::class, SystemClock::class);
                $this->c->singleton(\App\Contracts\Mailer::class, \App\Mail\SesMailer::class);
        PHP;

        expect(pairsFrom($body, ['bind', 'singleton']))->toBe([
            'App\\Contracts\\Clock' => 'App\\Support\\SystemClock',
            'App\\Contracts\\Mailer' => 'App\\Mail\\SesMailer',
        ]);
    });

    it('reads the class out of a closure factory', function (): void {
        $body = <<<'PHP'
                $this->c->register(Clock::class, function () {
                    return new SystemClock();
                });
        PHP;

        expect(pairsFrom($body))->toBe(['App\\Contracts\\Clock' => 'App\\Support\\SystemClock']);
    });

    it('reads the class out of an arrow-function factory', function (): void {
        expect(pairsFrom('        $this->c->register(Clock::class, fn () => new SystemClock());'))
            ->toBe(['App\\Contracts\\Clock' => 'App\\Support\\SystemClock']);
    });

    it('accepts a fully qualified string literal', function (): void {
        expect(pairsFrom("        \$this->c->register('App\\\\Contracts\\\\Clock', 'App\\\\Support\\\\SystemClock');"))
            ->toBe(['App\\Contracts\\Clock' => 'App\\Support\\SystemClock']);
    });

    it('strips a leading separator from a string literal', function (): void {
        expect(pairsFrom("        \$this->c->register('\\\\App\\\\Contracts\\\\Clock', SystemClock::class);"))
            ->toHaveKey('App\\Contracts\\Clock');
    });
});

describe('ClassPairExtractor — what it refuses to guess', function (): void {
    it('skips a factory that builds its result dynamically', function (): void {
        $body = <<<'PHP'
                $this->c->register(Clock::class, function ($app) {
                    return $app->make($app['config']['clock']);
                });
        PHP;

        expect(pairsFrom($body))->toBe([]);
    });

    it('skips a call with fewer than two arguments', function (): void {
        expect(pairsFrom('        $this->c->register(SystemClock::class);'))->toBe([]);
    });

    it('skips a class mapped to itself', function (): void {
        expect(pairsFrom('        $this->c->register(SystemClock::class, SystemClock::class);'))->toBe([]);
    });

    it('does not treat an unqualified string as a class name', function (): void {
        // "clock" is an alias; nothing in the AST distinguishes it from a
        // class name except the absence of a namespace separator.
        expect(pairsFrom("        \$this->c->register('clock', SystemClock::class);"))->toBe([]);
    });

    it('skips a constant fetch that is not ::class', function (): void {
        expect(pairsFrom('        $this->c->register(Clock::DEFAULT, SystemClock::class);'))->toBe([]);
    });

    it('returns nothing for a class with no such calls', function (): void {
        expect(pairsFrom('        $this->c->flush();'))->toBe([]);
    });
});
