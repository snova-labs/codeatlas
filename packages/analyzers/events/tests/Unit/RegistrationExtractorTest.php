<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Events\Enums\ListenerSource;
use CodeAtlas\Analyzers\Events\Extraction\RegistrationExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @return array<string, list<array{listener: string, source: ListenerSource}>>
 */
function registrations(string $code): array
{
    $path = tempnam(sys_get_temp_dir(), 'atlas') . '.php';
    file_put_contents($path, $code);

    try {
        $parsed = (new PhpParser())->parse($path);
        assert($parsed instanceof ParsedFile);

        return (new RegistrationExtractor($parsed))->extract();
    } finally {
        @unlink($path);
    }
}

/**
 * @param array<string, list<array{listener: string, source: ListenerSource}>> $registrations
 *
 * @return list<string>
 */
function listenersFor(array $registrations, string $event): array
{
    return array_map(
        static fn(array $entry): string => $entry['listener'],
        $registrations[$event] ?? [],
    );
}

describe('RegistrationExtractor — the $listen array', function (): void {
    it('reads an event mapped to a list of listeners', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced;
            use App\Listeners\SendMail;
            use App\Listeners\Audit;
            class EventServiceProvider {
                protected $listen = [
                    OrderPlaced::class => [SendMail::class, Audit::class],
                ];
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderPlaced'))
            ->toBe(['App\\Listeners\\SendMail', 'App\\Listeners\\Audit']);
    });

    it('reads an event mapped to one listener without an array', function (): void {
        // Laravel accepts the bare form, and real providers use it.
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderShipped;
            use App\Listeners\Track;
            class EventServiceProvider {
                protected $listen = [OrderShipped::class => Track::class];
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderShipped'))->toBe(['App\\Listeners\\Track']);
    });

    it('marks a $listen pairing as declared', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced;
            use App\Listeners\SendMail;
            class EventServiceProvider {
                protected $listen = [OrderPlaced::class => [SendMail::class]];
            }
            PHP);

        expect($found['App\\Events\\OrderPlaced'][0]['source'])->toBe(ListenerSource::Declared);
    });

    it('resolves class names through the file\'s imports', function (): void {
        // The unimported name must not be reported as a root-namespace
        // class, and the aliased one must resolve to what it aliases.
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced as Placed;
            class EventServiceProvider {
                protected $listen = [Placed::class => [\App\Listeners\SendMail::class]];
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderPlaced'))->toBe(['App\\Listeners\\SendMail']);
    });

    it('reads a string class name as well as a ::class reference', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            class EventServiceProvider {
                protected $listen = ['App\Events\OrderPlaced' => ['App\Listeners\SendMail']];
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderPlaced'))->toBe(['App\\Listeners\\SendMail']);
    });

    it('ignores a property that is not $listen', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced;
            use App\Listeners\SendMail;
            class EventServiceProvider {
                protected $subscribe = [OrderPlaced::class => [SendMail::class]];
            }
            PHP);

        expect($found)->toBe([]);
    });
});

describe('RegistrationExtractor — Event::listen calls', function (): void {
    it('reads a static listen call', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderShipped;
            use App\Listeners\LogIt;
            use Illuminate\Support\Facades\Event;
            class EventServiceProvider {
                public function boot(): void {
                    Event::listen(OrderShipped::class, LogIt::class);
                }
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderShipped'))->toBe(['App\\Listeners\\LogIt']);
    });

    it('marks a listen call as runtime, the weakest source', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderShipped;
            use App\Listeners\LogIt;
            use Illuminate\Support\Facades\Event;
            class P { public function boot(): void { Event::listen(OrderShipped::class, LogIt::class); } }
            PHP);

        expect($found['App\\Events\\OrderShipped'][0]['source'])->toBe(ListenerSource::Runtime);
    });

    it('reads an array of listeners passed in one call', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderShipped;
            use App\Listeners\One;
            use App\Listeners\Two;
            use Illuminate\Support\Facades\Event;
            class P { public function boot(): void { Event::listen(OrderShipped::class, [One::class, Two::class]); } }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderShipped'))
            ->toBe(['App\\Listeners\\One', 'App\\Listeners\\Two']);
    });

    it('skips a listen call whose listener is a closure', function (): void {
        // Nothing can be named for it without running the application.
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderShipped;
            use Illuminate\Support\Facades\Event;
            class P { public function boot(): void { Event::listen(OrderShipped::class, function ($e) {}); } }
            PHP);

        expect($found)->toBe([]);
    });

    it('skips a listen call with too few arguments', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderShipped;
            use Illuminate\Support\Facades\Event;
            class P { public function boot(): void { Event::listen(OrderShipped::class); } }
            PHP);

        expect($found)->toBe([]);
    });
});

describe('RegistrationExtractor — both sources together', function (): void {
    it('keeps declared and runtime pairings for the same event', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced;
            use App\Listeners\First;
            use App\Listeners\Second;
            use Illuminate\Support\Facades\Event;
            class EventServiceProvider {
                protected $listen = [OrderPlaced::class => [First::class]];
                public function boot(): void { Event::listen(OrderPlaced::class, Second::class); }
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderPlaced'))
            ->toBe(['App\\Listeners\\First', 'App\\Listeners\\Second']);
    });

    it('records the same pairing once, however often it is registered', function (): void {
        // Edge identity is source + target + type, so a duplicate would
        // collapse in the graph anyway — but the count would be wrong.
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced;
            use App\Listeners\First;
            use Illuminate\Support\Facades\Event;
            class EventServiceProvider {
                protected $listen = [OrderPlaced::class => [First::class]];
                public function boot(): void { Event::listen(OrderPlaced::class, First::class); }
            }
            PHP);

        expect(listenersFor($found, 'App\\Events\\OrderPlaced'))->toBe(['App\\Listeners\\First']);
    });

    it('keeps the stronger source when both name the same pairing', function (): void {
        $found = registrations(<<<'PHP'
            <?php
            namespace App\Providers;
            use App\Events\OrderPlaced;
            use App\Listeners\First;
            use Illuminate\Support\Facades\Event;
            class EventServiceProvider {
                protected $listen = [OrderPlaced::class => [First::class]];
                public function boot(): void { Event::listen(OrderPlaced::class, First::class); }
            }
            PHP);

        expect($found['App\\Events\\OrderPlaced'][0]['source'])->toBe(ListenerSource::Declared);
    });
});
