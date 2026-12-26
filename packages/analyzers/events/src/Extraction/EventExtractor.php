<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Extraction;

use CodeAtlas\Analyzers\Events\DTOs\EventData;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\ClassShapeExtractor;
use CodeAtlas\Core\Ast\ParameterShape;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Property;

/**
 * Reads one event class: the payload it carries and whether it broadcasts.
 *
 * An event is mostly a data carrier, so its constructor is the interesting
 * part. Laravel's own `make:event` promotes the payload into the
 * constructor signature, but plenty of codebases declare public properties
 * instead, so both are read and merged.
 */
final class EventExtractor
{
    /**
     * Interfaces that mark an event as broadcast. `ShouldBroadcastNow` is
     * a child of `ShouldBroadcast`, but a class naming only the child does
     * not list the parent among its own interfaces, so both are matched.
     */
    private const BROADCAST_INTERFACES = [
        'Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast',
        'Illuminate\\Contracts\\Broadcasting\\ShouldBroadcastNow',
    ];

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
    }

    public function extract(): ?EventData
    {
        $shape = (new ClassShapeExtractor($this->file))->extract();

        return $shape === null ? null : $this->fromShape($shape);
    }

    /**
     * Every event class in the file, for the rare file declaring more than
     * one.
     *
     * @return list<EventData>
     */
    public function extractAll(): array
    {
        $events = [];

        foreach ((new ClassShapeExtractor($this->file))->extractAll() as $shape) {
            $events[] = $this->fromShape($shape);
        }

        return $events;
    }

    private function fromShape(ClassShape $shape): EventData
    {
        return new EventData(
            fqcn: $shape->fqcn,
            name: $shape->name,
            namespace: $shape->namespace,
            properties: $this->properties($shape),
            interfaces: $shape->interfaces,
            traits: $shape->traits,
            broadcast: $this->broadcasts($shape),
            abstract: $shape->abstract,
            line: $shape->lineStart,
        );
    }

    /**
     * The event's payload: promoted constructor parameters, then public
     * declared properties.
     *
     * Both forms are read because both are in wide use — `make:event`
     * promotes into the constructor, while anything written before PHP 8.0
     * declares a public property and assigns it. Reading only the modern
     * form would report an empty payload for half the events in a mature
     * codebase.
     *
     * An *unpromoted* constructor parameter is deliberately not payload:
     * it is an argument, which may be transformed or discarded before
     * anything is stored, so listing it would state something the class
     * does not.
     *
     * @return list<array{name: string, type: string|null}>
     */
    private function properties(ClassShape $shape): array
    {
        $properties = [];
        $seen = [];
        $constructor = $shape->constructor();

        if ($constructor !== null) {
            foreach ($constructor->parameters as $parameter) {
                if (!$parameter instanceof ParameterShape || !$parameter->promoted) {
                    continue;
                }

                $properties[] = ['name' => $parameter->name, 'type' => $parameter->type];
                $seen[$parameter->name] = true;
            }
        }

        foreach ($this->declaredProperties($shape->name) as $declared) {
            if (isset($seen[$declared['name']])) {
                continue;
            }

            $properties[] = $declared;
            $seen[$declared['name']] = true;
        }

        return $properties;
    }

    /**
     * Public, non-static declared properties of the named class.
     *
     * Public because a payload a listener cannot reach is not payload, and
     * non-static because a static property belongs to the class rather
     * than to the dispatched instance.
     *
     * @return list<array{name: string, type: string|null}>
     */
    private function declaredProperties(string $className): array
    {
        $properties = [];

        /** @var list<Class_> $classes */
        $classes = $this->file->findNodes(Class_::class);

        foreach ($classes as $class) {
            if ($class->name === null || $class->name->toString() !== $className) {
                continue;
            }

            foreach ($class->stmts as $statement) {
                if (!$statement instanceof Property || !$statement->isPublic() || $statement->isStatic()) {
                    continue;
                }

                $type = $statement->type === null ? null : $this->types->render($statement->type);

                foreach ($statement->props as $property) {
                    $properties[] = ['name' => $property->name->toString(), 'type' => $type];
                }
            }
        }

        return $properties;
    }

    private function broadcasts(ClassShape $shape): bool
    {
        foreach ($shape->interfaces as $interface) {
            if (in_array($interface, self::BROADCAST_INTERFACES, true)) {
                return true;
            }
        }

        return false;
    }
}
