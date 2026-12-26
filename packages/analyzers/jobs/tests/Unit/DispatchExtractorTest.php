<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Jobs\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Jobs\Enums\DispatchStyle;
use CodeAtlas\Analyzers\Jobs\Extraction\DispatchExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @return list<DispatchSite>
 */
function dispatchesIn(string $code): array
{
    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return (new DispatchExtractor($parsed))->extract();
}

/**
 * @return list<DispatchSite>
 */
function dispatchBody(string $body): array
{
    return dispatchesIn(<<<PHP
        <?php
        namespace App\Services;
        use App\Jobs\SendInvoice;
        use Illuminate\Support\Facades\Bus;
        class OrderService {
            public function place(): void { {$body} }
        }
        PHP);
}

describe('DispatchExtractor — the queueing forms', function (): void {
    it('reads the dispatch() helper', function (): void {
        $sites = dispatchBody('dispatch(new SendInvoice());');

        expect($sites)->toHaveCount(1);
        expect($sites[0]->job)->toBe('App\\Jobs\\SendInvoice');
        expect($sites[0]->style)->toBe(DispatchStyle::Helper);
    });

    it('reads a job dispatching itself', function (): void {
        $sites = dispatchBody('SendInvoice::dispatch($order);');

        expect($sites[0]->job)->toBe('App\\Jobs\\SendInvoice');
        expect($sites[0]->style)->toBe(DispatchStyle::Static_);
    });

    it('reads the Bus facade', function (): void {
        $sites = dispatchBody('Bus::dispatch(new SendInvoice());');

        expect($sites[0]->job)->toBe('App\\Jobs\\SendInvoice');
        expect($sites[0]->style)->toBe(DispatchStyle::Facade);
    });

    it('does not report the Bus facade itself as a job', function (): void {
        $sites = dispatchBody('Bus::dispatch(new SendInvoice());');

        expect($sites[0]->job)->not->toContain('Facades');
    });

    it('reads an injected dispatcher', function (): void {
        $sites = dispatchBody('$this->bus->dispatch(new SendInvoice());');

        expect($sites[0]->job)->toBe('App\\Jobs\\SendInvoice');
        expect($sites[0]->style)->toBe(DispatchStyle::Instance);
    });

    it('finds the job past a leading condition', function (): void {
        // dispatchIf puts the condition first, so reading only the first
        // argument would miss the job.
        $sites = dispatchBody('SendInvoice::dispatchIf($ready, $order);');

        expect($sites)->toHaveCount(1);
        expect($sites[0]->job)->toBe('App\\Jobs\\SendInvoice');
    });

    it('reads dispatchUnless too', function (): void {
        expect(dispatchBody('SendInvoice::dispatchUnless($done, $order);'))->toHaveCount(1);
    });
});

describe('DispatchExtractor — the forms that do not queue', function (): void {
    it('marks dispatchSync as running inline', function (): void {
        $sites = dispatchBody('SendInvoice::dispatchSync($order);');

        expect($sites[0]->style)->toBe(DispatchStyle::Sync);
        expect($sites[0]->style->isQueued())->toBeFalse();
    });

    it('marks dispatchAfterResponse as running inline', function (): void {
        $sites = dispatchBody('SendInvoice::dispatchAfterResponse($order);');

        expect($sites[0]->style)->toBe(DispatchStyle::AfterResponse);
        expect($sites[0]->style->isQueued())->toBeFalse();
    });

    it('reads the dispatch_sync helper', function (): void {
        $sites = dispatchBody('dispatch_sync(new SendInvoice());');

        expect($sites[0]->style)->toBe(DispatchStyle::Sync);
    });

    it('treats the legacy dispatchNow as inline', function (): void {
        expect(dispatchBody('SendInvoice::dispatchNow($order);')[0]->style)->toBe(DispatchStyle::Sync);
    });

    it('counts the queueing forms as queued', function (): void {
        foreach (['dispatch(new SendInvoice());', 'SendInvoice::dispatch($o);', 'Bus::dispatch(new SendInvoice());'] as $body) {
            expect(dispatchBody($body)[0]->style->isQueued())->toBeTrue();
        }
    });
});

describe('DispatchExtractor — delay', function (): void {
    it('notices a delay chained onto a dispatch', function (): void {
        // The parser attaches no `parent` attribute, so this is read by
        // descending the delay call's receiver chain. Looking upwards
        // would have reported every dispatch as undelayed, silently.
        $sites = dispatchBody('SendInvoice::dispatch($order)->delay(60);');

        expect($sites)->toHaveCount(1);
        expect($sites[0]->delayed)->toBeTrue();
    });

    it('notices a delay past an intermediate call', function (): void {
        $sites = dispatchBody("SendInvoice::dispatch(\$order)->onQueue('slow')->delay(60);");

        expect($sites[0]->delayed)->toBeTrue();
    });

    it('notices a delay on the helper form', function (): void {
        $sites = dispatchBody('dispatch(new SendInvoice())->delay(60);');

        expect($sites[0]->delayed)->toBeTrue();
    });

    it('reports an undelayed dispatch as undelayed', function (): void {
        expect(dispatchBody('SendInvoice::dispatch($order);')[0]->delayed)->toBeFalse();
    });

    it('does not mark a dispatch delayed because another one is', function (): void {
        $sites = dispatchBody('SendInvoice::dispatch($a); SendInvoice::dispatch($b)->delay(60);');

        expect($sites)->toHaveCount(2);
        expect(array_map(static fn(DispatchSite $s): bool => $s->delayed, $sites))->toBe([false, true]);
    });
});

describe('DispatchExtractor — what it refuses to guess', function (): void {
    it('skips a dispatch whose job is a variable', function (): void {
        expect(dispatchBody('dispatch($job);'))->toBe([]);
    });

    it('skips an instance dispatch with a variable', function (): void {
        expect(dispatchBody('$this->bus->dispatch($job);'))->toBe([]);
    });

    it('ignores an unrelated method named dispatch', function (): void {
        expect(dispatchBody('$this->courier->dispatch($parcel);'))->toBe([]);
    });

    it('ignores an unrelated function call', function (): void {
        expect(dispatchBody('report(new SendInvoice());'))->toBe([]);
    });
});

describe('DispatchExtractor — attribution', function (): void {
    it('attributes a site to the class and method it sits in', function (): void {
        $sites = dispatchBody('dispatch(new SendInvoice());');

        expect($sites[0]->class)->toBe('App\\Services\\OrderService');
        expect($sites[0]->method)->toBe('place');
        expect($sites[0]->origin())->toBe('App\\Services\\OrderService::place');
        expect($sites[0]->line)->toBeGreaterThan(0);
    });

    it('keeps an already-absolute job name absolute', function (): void {
        // Name::toString() drops the leading backslash, so resolving the
        // raw string prepends the current namespace and invents
        // App\Services\App\Jobs\SendInvoice — a node ID nothing matches.
        $sites = dispatchBody('dispatch(new \App\Jobs\SendInvoice());');

        expect($sites[0]->job)->toBe('App\\Jobs\\SendInvoice');
        expect($sites[0]->job)->not->toStartWith('App\\Services\\');
    });

    it('records every site in a method, not just the first', function (): void {
        $sites = dispatchBody('dispatch(new SendInvoice()); Bus::dispatch(new \App\Jobs\Settle());');

        expect(array_map(static fn(DispatchSite $s): string => $s->job, $sites))
            ->toBe(['App\\Jobs\\SendInvoice', 'App\\Jobs\\Settle']);
    });
});
