<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Extraction;

use CodeAtlas\Analyzers\Events\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Events\Enums\DispatchStyle;
use CodeAtlas\Core\Ast\PropertyReader;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * Reads the events an Eloquent model declares it dispatches.
 *
 *     protected $dispatchesEvents = ['created' => OrderPlaced::class];
 *
 * No call site says so, but Laravel fires these, so an event reached only
 * this way is dispatched — and without reading it the analyzer would
 * report such an event as never dispatched while the graph beside it
 * showed the model dispatching it.
 *
 * The *edge* for this belongs to the model analyzer, which already emits
 * it; this reads the same declaration to keep `dispatched_by` complete.
 * Both packages reading the same property is not a shared import, and the
 * node ID convention keeps them pointing at the same place.
 */
final class ModelDispatchExtractor
{
    private const PROPERTY = 'dispatchesEvents';

    private readonly NodeFinder $finder;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
    }

    /**
     * @return list<DispatchSite>
     */
    public function extract(): array
    {
        $reader = new PropertyReader($this->file);
        $sites = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $events = $reader->map($class, self::PROPERTY);

            if ($events === null || $events === []) {
                continue;
            }

            $namespace = $this->file->namespace();
            $fqcn = $namespace === null
                ? $class->name->toString()
                : $namespace . '\\' . $class->name->toString();

            foreach ($events as $hook => $event) {
                // Already an FQCN: PropertyReader resolves `::class`
                // against the file's imports when it reads the map.
                // Resolving again would prepend the model's own
                // namespace and invent App\Models\App\Events\OrderPlaced.
                if ($event === '' || TypeRenderer::isBuiltin($event)) {
                    continue;
                }

                $sites[] = new DispatchSite(
                    event: ltrim($event, '\\'),
                    class: $fqcn,
                    // The Eloquent hook — created, updated, deleted — is
                    // what fires it, and reads better than a method name
                    // that does not exist.
                    method: $hook,
                    style: DispatchStyle::ModelDeclaration,
                    line: $class->getStartLine(),
                );
            }
        }

        return $sites;
    }
}
