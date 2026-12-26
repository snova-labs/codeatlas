<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Extraction;

use CodeAtlas\Analyzers\Events\Enums\ListenerSource;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;

/**
 * Reads event-to-listener wiring out of a service provider.
 *
 * Two forms, and they do not carry equal weight:
 *
 *   protected $listen = [OrderPlaced::class => [SendReceipt::class]];
 *   Event::listen(OrderPlaced::class, SendReceipt::class);
 *
 * The first states the pairing outright. The second is a call whose
 * arguments could be computed, so what is read there is only what is
 * written literally — see ListenerSource.
 */
final class RegistrationExtractor
{
    private const LISTEN_PROPERTY = 'listen';

    private const LISTEN_METHODS = ['listen'];

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        $this->types = new TypeRenderer($file);
    }

    /**
     * Event FQCN => the listeners registered for it, in declaration order,
     * each with the source that named it.
     *
     * @return array<string, list<array{listener: string, source: ListenerSource}>>
     */
    public function extract(): array
    {
        $registrations = $this->fromListenProperty();

        foreach ($this->fromListenCalls() as $event => $listeners) {
            foreach ($listeners as $listener) {
                $registrations[$event] ??= [];
                $registrations[$event][] = $listener;
            }
        }

        return $this->deduplicate($registrations);
    }

    /**
     * The `$listen` array of an EventServiceProvider.
     *
     * @return array<string, list<array{listener: string, source: ListenerSource}>>
     */
    private function fromListenProperty(): array
    {
        $registrations = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            foreach ($class->stmts as $statement) {
                if (!$statement instanceof Property) {
                    continue;
                }

                foreach ($statement->props as $property) {
                    if ($property->name->toString() !== self::LISTEN_PROPERTY) {
                        continue;
                    }

                    if (!$property->default instanceof Array_) {
                        continue;
                    }

                    foreach ($this->pairsOf($property->default) as $event => $listeners) {
                        foreach ($listeners as $listener) {
                            $registrations[$event] ??= [];
                            $registrations[$event][] = [
                                'listener' => $listener,
                                'source' => ListenerSource::Declared,
                            ];
                        }
                    }
                }
            }
        }

        return $registrations;
    }

    /**
     * `Event::listen(OrderPlaced::class, SendReceipt::class)` calls.
     *
     * Only static calls are read. The instance form reached through an
     * injected dispatcher is real but needs the receiver's type to tell it
     * apart from any other `listen()`, which is more inference than a
     * registration list is worth.
     *
     * @return array<string, list<array{listener: string, source: ListenerSource}>>
     */
    private function fromListenCalls(): array
    {
        $registrations = [];

        /** @var list<StaticCall> $calls */
        $calls = $this->finder->findInstanceOf($this->file->ast(), StaticCall::class);

        foreach ($calls as $call) {
            if (!$call->name instanceof Identifier) {
                continue;
            }

            if (!in_array($call->name->toString(), self::LISTEN_METHODS, true)) {
                continue;
            }

            $args = [];

            foreach ($call->args as $arg) {
                if ($arg instanceof Arg) {
                    $args[] = $arg;
                }
            }

            if (count($args) < 2) {
                continue;
            }

            $event = $this->classReference($args[0]->value);

            if ($event === null) {
                continue;
            }

            foreach ($this->classReferences($args[1]->value) as $listener) {
                $registrations[$event] ??= [];
                $registrations[$event][] = [
                    'listener' => $listener,
                    'source' => ListenerSource::Runtime,
                ];
            }
        }

        return $registrations;
    }

    /**
     * Event => listeners, from an array literal whose keys are events.
     *
     * A value may be one listener or an array of them; Laravel accepts
     * both, and so does this.
     *
     * @return array<string, list<string>>
     */
    private function pairsOf(Array_ $array): array
    {
        $pairs = [];

        foreach ($array->items as $item) {
            if (!$item instanceof ArrayItem || $item->key === null) {
                continue;
            }

            $event = $this->classReference($item->key);

            if ($event === null) {
                continue;
            }

            $listeners = $this->classReferences($item->value);

            if ($listeners === []) {
                continue;
            }

            $pairs[$event] = [...($pairs[$event] ?? []), ...$listeners];
        }

        return $pairs;
    }

    /**
     * The classes one expression names: a single reference, or every
     * reference in an array literal.
     *
     * @return list<string>
     */
    private function classReferences(Expr $expr): array
    {
        if (!$expr instanceof Array_) {
            $class = $this->classReference($expr);

            return $class === null ? [] : [$class];
        }

        $classes = [];

        foreach ($expr->items as $item) {
            if (!$item instanceof ArrayItem) {
                continue;
            }

            $class = $this->classReference($item->value);

            if ($class !== null) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * `Foo::class` or a literal class-name string, resolved against the
     * file's imports.
     */
    private function classReference(Expr $expr): ?string
    {
        if ($expr instanceof ClassConstFetch) {
            if (!$expr->name instanceof Identifier || $expr->name->toString() !== 'class') {
                return null;
            }

            return $expr->class instanceof Name ? $this->types->resolve($expr->class) : null;
        }

        if ($expr instanceof String_ && $expr->value !== '') {
            return ltrim($expr->value, '\\');
        }

        return null;
    }

    /**
     * Keep the first mention of each event/listener pair, so the same
     * listener registered twice does not produce two edges that would
     * collapse into one anyway.
     *
     * @param array<string, list<array{listener: string, source: ListenerSource}>> $registrations
     *
     * @return array<string, list<array{listener: string, source: ListenerSource}>>
     */
    private function deduplicate(array $registrations): array
    {
        $unique = [];

        foreach ($registrations as $event => $listeners) {
            $seen = [];
            $kept = [];

            foreach ($listeners as $listener) {
                if (isset($seen[$listener['listener']])) {
                    continue;
                }

                $seen[$listener['listener']] = true;
                $kept[] = $listener;
            }

            $unique[$event] = $kept;
        }

        return $unique;
    }
}
