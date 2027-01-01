<?php

declare(strict_types=1);

/**
 * Every package must be registered everywhere that lists packages.
 *
 * This exists because the same failure has happened four times: a package
 * added to `composer.json` but not `phpunit.xml.dist`, so 33 tests never
 * ran (v0.2.0); a split manifest that grew seven entries with no
 * repositories behind them; a `rector.php` that listed six of thirteen
 * packages; and a `.prettierrc` that applied to nothing. A registry that
 * silently omits a package is worse than no registry, because the gap
 * reads as coverage.
 *
 * The manifest in `.github/split-packages.json` is the single list, and
 * these tests assert every other registry agrees with it.
 */
function repoRoot(): string
{
    return dirname(__DIR__, 2);
}

/**
 * Packages that actually exist on disk, by their repo-relative path.
 *
 * @return list<string>
 */
function packagesOnDisk(): array
{
    $found = [];

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(repoRoot() . '/packages', FilesystemIterator::SKIP_DOTS),
    );

    foreach ($it as $file) {
        if (!$file instanceof SplFileInfo || $file->getFilename() !== 'composer.json') {
            continue;
        }

        $path = str_replace(repoRoot() . '/', '', $file->getPath());

        // Fixture apps carry a composer.json of their own; they are test
        // data, not packages.
        if (str_contains($path, '/tests/') || str_contains($path, '/Fixtures/')) {
            continue;
        }

        $found[] = $path;
    }

    sort($found);

    return $found;
}

/**
 * @return list<string>
 */
function manifestPackages(): array
{
    $raw = file_get_contents(repoRoot() . '/.github/split-packages.json');
    expect($raw)->not->toBeFalse();

    /** @var array<string, string> $manifest */
    $manifest = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);

    $paths = array_keys($manifest);
    sort($paths);

    return $paths;
}

describe('the package manifest', function (): void {
    it('lists exactly the packages that exist on disk', function (): void {
        expect(manifestPackages())->toBe(packagesOnDisk());
    });

    it('gives each package a distinct mirror repository', function (): void {
        /** @var array<string, string> $manifest */
        $manifest = json_decode(
            (string) file_get_contents(repoRoot() . '/.github/split-packages.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $repos = array_values($manifest);

        expect($repos)->toBe(array_values(array_unique($repos)));
    });
});

describe('every registry agrees with the manifest', function (): void {
    it('runs each package\'s tests', function (): void {
        $xml = simplexml_load_string((string) file_get_contents(repoRoot() . '/phpunit.xml.dist'));
        expect($xml)->not->toBeFalse();

        $dirs = [];

        foreach ($xml->testsuites->testsuite as $suite) {
            // These repository-level tests are deliberately not a package.
            if ((string) $suite['name'] === 'architecture') {
                continue;
            }

            foreach ($suite->directory as $dir) {
                $dirs[] = str_replace('/tests', '', (string) $dir);
            }
        }

        sort($dirs);

        // A package absent here has its tests collected by nothing, and the
        // suite still reports green — which is exactly what happened in
        // v0.2.0, where 33 tests sat in two packages and never ran.
        expect(array_values(array_unique($dirs)))->toBe(manifestPackages());
    });

    it('analyses each package with PHPStan', function (): void {
        $neon = (string) file_get_contents(repoRoot() . '/phpstan.neon.dist');

        // Collected rather than asserted one at a time, so a failure names
        // every unanalysed package instead of stopping at the first.
        $missing = array_values(array_filter(
            manifestPackages(),
            static fn(string $package): bool => !str_contains($neon, $package . '/src'),
        ));

        expect($missing)->toBe([]);
    });

    it('covers each package with Rector, from the manifest itself', function (): void {
        // rector.php reads the manifest, so this asserts the wiring rather
        // than a copied list: it fails if rector.php stops deriving paths.
        $config = (string) file_get_contents(repoRoot() . '/rector.php');

        expect($config)->toContain('split-packages.json');
    });
});

describe('the tools the project declares', function (): void {
    it('can load every config it ships', function (string $command): void {
        $output = [];
        $exit = 0;
        exec(escapeshellcmd($command) . ' 2>&1', $output, $exit);

        // A config that errors out analyses nothing while appearing to be
        // configured. `rector.php` referenced a parameter and a rule that
        // Rector 2.x does not ship, so `composer rector` failed instead of
        // running — and nothing in CI called it, so nobody saw.
        expect($exit)->toBe(0, implode("\n", array_slice($output, -8)));
    })->with([
        'vendor/bin/phpstan analyse --help',
        'vendor/bin/rector list',
        'vendor/bin/pint --help',
    ]);
});
