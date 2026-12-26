<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Extraction;

use CodeAtlas\Analyzers\Events\DTOs\ListenerData;
use CodeAtlas\Analyzers\Events\Enums\ListenerSource;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\ClassShapeExtractor;
use CodeAtlas\Core\Ast\MethodShape;
use CodeAtlas\Core\Ast\ParameterShape;
use CodeAtlas\Core\Ast\PropertyReader;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Stmt\Class_;

/**
 * Reads one listener class: which event its `handle()` takes, and whether
 * it is queued.
 *
 * The event comes from the `handle()` type-hint, which is how Laravel's
 * event auto-discovery pairs the two. That makes it an inference rather
 * than a declaration — auto-discovery can be switched off — so the result
 * is tagged ListenerSource::TypeHint and an EventServiceProvider's
 * `$listen` array overrides it later.
 */
final class ListenerExtractor
{
    private const HANDLE = 'handle';

    private const QUEUED_INTERFACE = 'Illuminate\\Contracts\\Queue\\ShouldQueue';

    public function __construct(private readonly ParsedFile $file) {}

    public function extract(): ?ListenerData
    {
        $shape = (new ClassShapeExtractor($this->file))->extract();

        return $shape === null ? null : $this->fromShape($shape);
    }

    /**
     * @return list<ListenerData>
     */
    public function extractAll(): array
    {
        $listeners = [];

        foreach ((new ClassShapeExtractor($this->file))->extractAll() as $shape) {
            $listeners[] = $this->fromShape($shape);
        }

        return $listeners;
    }

    private function fromShape(ClassShape $shape): ListenerData
    {
        $event = $this->handledEvent($shape);
        $reader = new PropertyReader($this->file);
        $class = $this->classNode($shape->name);

        return new ListenerData(
            fqcn: $shape->fqcn,
            name: $shape->name,
            namespace: $shape->namespace,
            handles: $event,
            source: $event === null ? null : ListenerSource::TypeHint,
            queued: in_array(self::QUEUED_INTERFACE, $shape->interfaces, true),
            queue: $class === null ? null : $reader->string($class, 'queue'),
            connection: $class === null ? null : $reader->string($class, 'connection'),
            abstract: $shape->abstract,
            methods: array_map(static fn(MethodShape $m): string => $m->name, $shape->declaredMethods()),
            line: $shape->lineStart,
        );
    }

    /**
     * The event named by `handle()`'s first typed parameter.
     *
     * Null when there is no `handle()`, when it takes nothing, or when its
     * parameter has no class type — a listener taking `array $payload`
     * handles something this analyzer cannot name without running the
     * application, and saying so beats guessing from the class name.
     */
    private function handledEvent(ClassShape $shape): ?string
    {
        foreach ($shape->declaredMethods() as $method) {
            if ($method->name !== self::HANDLE) {
                continue;
            }

            $first = $method->parameters[0] ?? null;

            if (!$first instanceof ParameterShape || $first->type === null) {
                return null;
            }

            // A builtin type is a payload, not an event class.
            return TypeRenderer::isBuiltin($first->type) ? null : ltrim($first->type, '?\\');
        }

        return null;
    }

    private function classNode(string $name): ?Class_
    {
        /** @var list<Class_> $classes */
        $classes = $this->file->findNodes(Class_::class);

        foreach ($classes as $class) {
            if ($class->name !== null && $class->name->toString() === $name) {
                return $class;
            }
        }

        return null;
    }
}
