<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Jobs\DTOs\JobData;
use CodeAtlas\Analyzers\Jobs\Enums\UniquenessKind;
use CodeAtlas\Analyzers\Jobs\Extraction\JobExtractor;
use CodeAtlas\Core\Parser\ParsedFile;
use CodeAtlas\Core\Parser\PhpParser;

/**
 * @return list<JobData>
 */
function jobsIn(string $code): array
{
    $parsed = (new PhpParser())->parseString($code);
    assert($parsed instanceof ParsedFile);

    return (new JobExtractor($parsed))->extractAll();
}

function job(string $body, string $implements = '', string $uses = ''): JobData
{
    $impl = $implements === '' ? '' : ' implements ' . $implements;
    $code = <<<PHP
        <?php
        namespace App\Jobs;
        use Illuminate\Bus\Batchable;
        use Illuminate\Contracts\Queue\ShouldQueue;
        use Illuminate\Contracts\Queue\ShouldBeUnique;
        use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
        use Illuminate\Queue\Middleware\RateLimited;
        class SendInvoice{$impl} { {$uses} {$body} }
        PHP;

    $jobs = jobsIn($code);
    expect($jobs)->toHaveCount(1);

    return $jobs[0];
}

describe('JobExtractor — identity', function (): void {
    it('reads the FQCN, name and namespace', function (): void {
        $job = job('public function handle(): void {}');

        expect($job->fqcn)->toBe('App\\Jobs\\SendInvoice');
        expect($job->name)->toBe('SendInvoice');
        expect($job->namespace)->toBe('App\\Jobs');
        expect($job->id())->toBe('job::App\\Jobs\\SendInvoice');
    });

    it('lists the methods the class declares', function (): void {
        $job = job('public function handle(): void {} public function failed(): void {}');

        expect($job->methods)->toBe(['handle', 'failed']);
    });

    it('marks an abstract base job', function (): void {
        $code = <<<'PHP'
            <?php
            namespace App\Jobs;
            use Illuminate\Contracts\Queue\ShouldQueue;
            abstract class BaseJob implements ShouldQueue { abstract public function handle(): void; }
            PHP;

        expect(jobsIn($code)[0]->abstract)->toBeTrue();
    });
});

describe('JobExtractor — queue configuration', function (): void {
    it('reads the queue and connection', function (): void {
        $job = job("public \$queue = 'invoices'; public \$connection = 'redis';");

        expect($job->queue)->toBe('invoices');
        expect($job->connection)->toBe('redis');
    });

    it('reads tries and timeout as numbers, not strings', function (): void {
        $job = job('public $tries = 5; public $timeout = 120;');

        expect($job->tries)->toBe(5);
        expect($job->timeout)->toBe(120);
    });

    it('reads a backoff list', function (): void {
        $job = job('public $backoff = [10, 30, 60];');

        expect($job->backoff)->toBe([10, 30, 60]);
    });

    it('reads a bare backoff as a single-element list', function (): void {
        // Laravel accepts $backoff = 15 and $backoff = [15] alike.
        $job = job('public $backoff = 15;');

        expect($job->backoff)->toBe([15]);
    });

    it('leaves undeclared configuration null rather than inventing a default', function (): void {
        // Laravel's own defaults live in config, which static analysis of
        // the class cannot see; reporting 3 here would be a guess.
        $job = job('public function handle(): void {}');

        expect($job->queue)->toBeNull();
        expect($job->connection)->toBeNull();
        expect($job->tries)->toBeNull();
        expect($job->timeout)->toBeNull();
        expect($job->backoff)->toBe([]);
    });
});

describe('JobExtractor — contracts', function (): void {
    it('recognises a queued job', function (): void {
        expect(job('public function handle(): void {}', 'ShouldQueue')->queued)->toBeTrue();
    });

    it('does not call a plain dispatchable class queued', function (): void {
        expect(job('public function handle(): void {}')->queued)->toBeFalse();
    });

    it('recognises ShouldBeUnique', function (): void {
        $job = job('public function handle(): void {}', 'ShouldQueue, ShouldBeUnique');

        expect($job->uniqueness)->toBe(UniquenessKind::Unique);
    });

    it('keeps UniqueUntilProcessing apart from plain uniqueness', function (): void {
        // The suffix test for ShouldBeUnique also matches
        // ShouldBeUniqueUntilProcessing, so order of checking decides
        // whether the distinction survives — and it is the distinction
        // that says whether a crashed worker blocks the job forever.
        $job = job('public function handle(): void {}', 'ShouldQueue, ShouldBeUniqueUntilProcessing');

        expect($job->uniqueness)->toBe(UniquenessKind::UntilProcessing);
    });

    it('recognises the Batchable trait', function (): void {
        $job = job('public function handle(): void {}', 'ShouldQueue', 'use Batchable;');

        expect($job->batchable)->toBeTrue();
    });

    it('does not call an ordinary job batchable', function (): void {
        expect(job('public function handle(): void {}', 'ShouldQueue')->batchable)->toBeFalse();
    });
});

describe('JobExtractor — middleware', function (): void {
    it('reads the classes returned by middleware()', function (): void {
        $job = job(
            'public function middleware(): array { return [new RateLimited("invoices"), new \App\Support\Throttle()]; }',
            'ShouldQueue',
        );

        expect($job->middleware)->toBe([
            'Illuminate\\Queue\\Middleware\\RateLimited',
            'App\\Support\\Throttle',
        ]);
    });

    it('keeps an already-absolute middleware name absolute', function (): void {
        // Name::toString() drops the leading backslash, so resolving the
        // raw string would prepend App\Jobs and invent
        // App\Jobs\App\Support\Throttle.
        $job = job(
            'public function middleware(): array { return [new \App\Support\Throttle()]; }',
            'ShouldQueue',
        );

        expect($job->middleware)->toBe(['App\\Support\\Throttle']);
    });

    it('reports no middleware when the method is absent', function (): void {
        expect(job('public function handle(): void {}', 'ShouldQueue')->middleware)->toBe([]);
    });

    it('leaves a dynamically built list alone rather than half-reading it', function (): void {
        $job = job(
            'public function middleware(): array { $m = []; $m[] = $this->limiter(); return $m; }',
            'ShouldQueue',
        );

        expect($job->middleware)->toBe([]);
    });
});
