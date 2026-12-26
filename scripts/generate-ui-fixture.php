<?php

declare(strict_types=1);

/**
 * Regenerate the UI's demo fixture from the real analysis pipeline.
 *
 * The frontend consumes JSON and nothing else (CLAUDE.md rule 5), so its
 * fixture has to come from the backend rather than be written by hand —
 * otherwise the two drift and the UI tests pass against a shape no
 * analyzer actually emits.
 *
 * Usage: composer fixture:ui
 */

use CodeAtlas\Contracts\ValueObjects\ExportConfig;
use CodeAtlas\Exporters\Json\JsonExporter;
use CodeAtlas\Laravel\CodeAtlasFactory;

require __DIR__ . '/../vendor/autoload.php';

/**
 * The demo project.
 *
 * Its own fixture, not a package's test fixture. A test fixture is written to
 * pin down one analyzer's edge cases, and borrowing one for the demo puts two
 * jobs in tension: the repository analyzer wants bare model stubs to infer
 * from, while the UI wants models with relationships to draw. It also made the
 * cross-analyzer join test weaker, since that test's point is to run over an
 * application none of the analyzers was written for.
 *
 * This app exercises the whole chain instead — route → middleware →
 * controller → service → repository → model → related models — and every
 * analyzer added from here should extend it.
 */
const SOURCE_APP = __DIR__ . '/../fixtures/demo-app';
const TARGET = __DIR__ . '/../apps/web/src/fixtures/analysis.json';

/**
 * Absolute paths and wall-clock values are replaced with fixed ones so that
 * regenerating on another machine produces an identical file. Without this
 * every run rewrites the fixture with a new checkout path and duration, and
 * the diff hides whatever actually changed.
 */
const STABLE_ROOT = '/demo/atlas-demo';
const STABLE_TIMESTAMP = '2026-01-01T00:00:00+00:00';
const STABLE_DURATION_MS = 0;

$realRoot = realpath(SOURCE_APP);

if ($realRoot === false) {
    fwrite(STDERR, 'Source app not found: ' . SOURCE_APP . PHP_EOL);

    exit(1);
}

['runner' => $runner] = CodeAtlasFactory::make();

$result = $runner->run(
    projectPath: $realRoot,
    exporters: [JsonExporter::class],
    exportConfig: new ExportConfig(prettyPrint: true),
);

$document = json_decode($result->exports['json']->content, true, 512, JSON_THROW_ON_ERROR);

$document = normalize($document, $realRoot);

$encoded = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

file_put_contents(TARGET, $encoded . PHP_EOL);

printf(
    'Wrote %s%s  analyzers: %s%s  nodes: %d  edges: %d  errors: %d%s',
    TARGET,
    PHP_EOL,
    implode(', ', $document['analysis']['analyzers']),
    PHP_EOL,
    count($document['graph']['nodes']),
    count($document['graph']['edges']),
    count($document['errors']),
    PHP_EOL,
);

if ($document['errors'] !== []) {
    fwrite(STDERR, 'Pipeline reported errors; fixture written anyway so they are visible.' . PHP_EOL);

    exit(1);
}

/**
 * @param array<string, mixed> $document
 *
 * @return array<string, mixed>
 */
function normalize(array $document, string $realRoot): array
{
    $walk = static function (mixed $value) use (&$walk, $realRoot): mixed {
        if (is_string($value)) {
            return str_replace($realRoot, STABLE_ROOT, $value);
        }

        if (is_array($value)) {
            return array_map($walk, $value);
        }

        return $value;
    };

    /** @var array<string, mixed> $normalized */
    $normalized = $walk($document);

    $normalized['analysis']['timestamp'] = STABLE_TIMESTAMP;
    $normalized['analysis']['duration_ms'] = STABLE_DURATION_MS;

    return $normalized;
}
