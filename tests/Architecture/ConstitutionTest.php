<?php

declare(strict_types=1);

use CodeAtlas\Contracts\AnalyzerInterface;

/**
 * The non-negotiable rules in CLAUDE.md, for the ones a machine can check
 * without inventing violations.
 *
 * Rules 2, 3, 6 and 7 held when this was written, but nothing enforced
 * them: they survived on discipline alone, across nine analyzer packages.
 * The tenth is where discipline fails.
 *
 * Four rules are deliberately NOT tested here:
 *
 *   Rule 1 (never parse PHP with regex) — a `preg_` ban would be a false
 *   alarm. Two real uses split a class name into words and read `{param}`
 *   from a URI; neither reads PHP. "Is this regex parsing PHP?" needs a
 *   reader, and a check that cries wolf teaches people to ignore it.
 *
 *   Rule 4 (JSON conforms to the schema) — JSON_SCHEMA.md is prose with
 *   examples, not a machine-readable schema. Each analyzer's own tests
 *   assert its shape.
 *
 *   Rule 5 (the UI only consumes JSON) and rule 10 (no Electron) hold by
 *   construction: there is no PHP in apps/web and no Electron dependency.
 *   Rule 9 (no `any`) is already enforced by ESLint and tsconfig strict.
 */

/**
 * @return list<string>
 */
function analyzerPackages(): array
{
    $dirs = glob(dirname(__DIR__, 2) . '/packages/analyzers/*', GLOB_ONLYDIR);

    return $dirs === false ? [] : array_values($dirs);
}

/**
 * The fully qualified name of the class a file of ours declares, if any.
 *
 * This reads CodeAtlas's own source to find a class name, not an analyzed
 * application's PHP, so rule 1 is not in play. It exists so rule 3 can be
 * asked of the class through reflection rather than of the file's text.
 */
function declaredClassIn(string $file): ?string
{
    $source = (string) file_get_contents($file);

    if (
        preg_match('/^namespace\s+([^;]+);/m', $source, $ns) !== 1
        || preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/m', $source, $class) !== 1
    ) {
        return null;
    }

    return trim($ns[1]) . '\\' . $class[1];
}

/**
 * Every PHP file under a directory.
 *
 * @return list<string>
 */
function phpFilesIn(string $dir): array
{
    if (!is_dir($dir)) {
        return [];
    }

    $files = [];

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($it as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

describe('rule 2 — every analyzer is independent', function (): void {
    it('imports no other analyzer', function (): void {
        $violations = [];

        foreach (analyzerPackages() as $dir) {
            // CodeAtlas\Analyzers\Routes\… for packages/analyzers/routes
            $own = 'CodeAtlas\\Analyzers\\' . ucfirst(basename($dir)) . '\\';

            foreach (phpFilesIn($dir . '/src') as $file) {
                preg_match_all(
                    '/^use (CodeAtlas\\\\Analyzers\\\\[^;]+);/m',
                    (string) file_get_contents($file),
                    $matches,
                );

                foreach ($matches[1] as $import) {
                    if (!str_starts_with($import, $own)) {
                        $violations[] = basename($dir) . ' imports ' . $import;
                    }
                }
            }
        }

        // Shared behaviour belongs in codeatlas/core, which every analyzer
        // already depends on. Reaching sideways instead makes one analyzer's
        // release the other's problem.
        expect($violations)->toBe([]);
    });
});

describe('rule 3 — every analyzer implements AnalyzerInterface', function (): void {
    it('has exactly one implementation per package', function (): void {
        $counts = [];

        foreach (analyzerPackages() as $dir) {
            $found = [];

            foreach (phpFilesIn($dir . '/src') as $file) {
                $fqcn = declaredClassIn($file);

                if ($fqcn === null || !class_exists($fqcn)) {
                    continue;
                }

                // Asked of the class, not of the file's text. A substring
                // check reports `implements AnalyzerInterfaceX` as a match,
                // which is how the first version of this test passed against
                // an analyzer that had stopped implementing the interface.
                if ((new ReflectionClass($fqcn))->implementsInterface(AnalyzerInterface::class)) {
                    $found[] = $fqcn;
                }
            }

            $counts[basename($dir)] = $found;
        }

        expect($counts)->not->toBe([]);

        foreach ($counts as $package => $found) {
            expect($found)->toHaveCount(1, "packages/analyzers/{$package}: " . implode(', ', $found));
        }
    });
});

describe('rule 6 — no framework code outside the Laravel bridge', function (): void {
    it('keeps Illuminate out of contracts, core and scanner', function (string $package): void {
        $imports = [];

        foreach (phpFilesIn(dirname(__DIR__, 2) . '/packages/' . $package . '/src') as $file) {
            preg_match_all(
                '/^use (Illuminate|Laravel)\\\\[^;]+;/m',
                (string) file_get_contents($file),
                $matches,
            );

            foreach ($matches[0] as $import) {
                $imports[] = basename($file) . ': ' . $import;
            }
        }

        expect($imports)->toBe([]);
    })->with(['contracts', 'core', 'scanner']);
});

describe('rule 7 — every package has Pest tests', function (): void {
    it('ships at least one test file', function (): void {
        $without = [];

        foreach (manifestPackages() as $package) {
            $tests = phpFilesIn(dirname(__DIR__, 2) . '/' . $package . '/tests');
            $cases = array_filter($tests, static fn(string $f): bool => str_ends_with($f, 'Test.php'));

            if ($cases === []) {
                $without[] = $package;
            }
        }

        expect($without)->toBe([]);
    });
});

describe('rule 8 — PHPStan level max', function (): void {
    it('is set to max, not to a number', function (): void {
        $neon = (string) file_get_contents(dirname(__DIR__, 2) . '/phpstan.neon.dist');

        // A numeric level silently lowers the bar the constitution sets.
        expect($neon)->toMatch('/^\s*level:\s*max\s*$/m');
    });
});
