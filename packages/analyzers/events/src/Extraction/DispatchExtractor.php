<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events\Extraction;

use CodeAtlas\Analyzers\Events\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Events\Enums\DispatchStyle;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Finds the places a file dispatches an event.
 *
 * This runs over every parsed file rather than only events and listeners,
 * because a dispatch happens wherever the work happens — a controller, a
 * service, a job. It is what fills `dispatched_by`, and it is the only way
 * to tell an event that fires from one that is merely declared.
 *
 * Four forms are recognised, all of which Laravel treats alike:
 *
 *   event(new OrderPlaced($order))          helper
 *   OrderPlaced::dispatch($order)           static, via Dispatchable
 *   Event::dispatch(new OrderPlaced($o))    facade
 *   $dispatcher->dispatch(new OrderPlaced)  instance
 *
 * The facade and instance forms are only read when their argument is a
 * `new` expression naming a class. `$dispatcher->dispatch($event)` passes
 * a variable, and naming the class behind it would mean tracking its
 * assignment — an inference this analyzer does not make.
 */
final class DispatchExtractor
{
    private const HELPER = 'event';

    private const DISPATCH_METHODS = ['dispatch', 'dispatchIf', 'dispatchUnless'];

    /**
     * Classes whose `::dispatch()` is a facade call rather than an event
     * dispatching itself.
     */
    private const DISPATCHER_CLASSES = [
        'Illuminate\\Support\\Facades\\Event',
        'Event',
    ];

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        $this->types = new TypeRenderer($file);
    }

    /**
     * Every dispatch site in the file.
     *
     * @return list<DispatchSite>
     */
    public function extract(): array
    {
        $sites = [];

        foreach ($this->classes() as $class => $methods) {
            foreach ($methods as $method => $node) {
                foreach ($this->sitesIn($node, $class, $method === '' ? null : $method) as $site) {
                    $sites[] = $site;
                }
            }
        }

        return $sites;
    }

    /**
     * Class FQCN => method name => the node to search. The empty method
     * name holds statements outside any method, so a dispatch in a
     * property initialiser is still attributed to its class.
     *
     * @return array<string, array<string, Node>>
     */
    private function classes(): array
    {
        $map = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $namespace = $this->file->namespace();
            $fqcn = $namespace === null ? $class->name->toString() : $namespace . '\\' . $class->name->toString();

            $map[$fqcn] = [];

            foreach ($class->stmts as $statement) {
                if ($statement instanceof ClassMethod) {
                    $map[$fqcn][$statement->name->toString()] = $statement;
                }
            }
        }

        return $map;
    }

    /**
     * @return list<DispatchSite>
     */
    private function sitesIn(Node $scope, string $class, ?string $method): array
    {
        $sites = [];

        /** @var list<Expr> $calls */
        $calls = $this->finder->find([$scope], static fn(Node $n): bool => $n instanceof FuncCall
            || $n instanceof StaticCall
            || $n instanceof MethodCall);

        foreach ($calls as $call) {
            $found = $this->siteFor($call, $class, $method);

            if ($found !== null) {
                $sites[] = $found;
            }
        }

        return $sites;
    }

    private function siteFor(Expr $call, string $class, ?string $method): ?DispatchSite
    {
        if ($call instanceof FuncCall) {
            return $this->helperSite($call, $class, $method);
        }

        if ($call instanceof StaticCall) {
            return $this->staticSite($call, $class, $method);
        }

        if ($call instanceof MethodCall) {
            return $this->instanceSite($call, $class, $method);
        }

        return null;
    }

    /** `event(new OrderPlaced($order))` */
    private function helperSite(FuncCall $call, string $class, ?string $method): ?DispatchSite
    {
        if (!$call->name instanceof Name || $call->name->toString() !== self::HELPER) {
            return null;
        }

        $event = $this->firstInstantiated($call->getArgs());

        return $event === null
            ? null
            : new DispatchSite($event, $class, $method, DispatchStyle::Helper, $call->getStartLine());
    }

    /** `OrderPlaced::dispatch(...)`, or `Event::dispatch(new OrderPlaced)`. */
    private function staticSite(StaticCall $call, string $class, ?string $method): ?DispatchSite
    {
        if (!$call->name instanceof Identifier || !$this->isDispatch($call->name->toString())) {
            return null;
        }

        if (!$call->class instanceof Name) {
            return null;
        }

        $receiver = $this->types->resolve($call->class);

        if (in_array($receiver, self::DISPATCHER_CLASSES, true) || $call->class->toString() === 'Event') {
            $event = $this->firstInstantiated($call->getArgs());

            return $event === null
                ? null
                : new DispatchSite($event, $class, $method, DispatchStyle::Facade, $call->getStartLine());
        }

        // The event dispatching itself through the Dispatchable trait.
        return new DispatchSite($receiver, $class, $method, DispatchStyle::Static_, $call->getStartLine());
    }

    /** `$dispatcher->dispatch(new OrderPlaced($order))` */
    private function instanceSite(MethodCall $call, string $class, ?string $method): ?DispatchSite
    {
        if (!$call->name instanceof Identifier || !$this->isDispatch($call->name->toString())) {
            return null;
        }

        $event = $this->firstInstantiated($call->getArgs());

        return $event === null
            ? null
            : new DispatchSite($event, $class, $method, DispatchStyle::Instance, $call->getStartLine());
    }

    private function isDispatch(string $name): bool
    {
        return in_array($name, self::DISPATCH_METHODS, true);
    }

    /**
     * The class instantiated by the first argument that is a `new`
     * expression, or named by the first `::class` reference.
     *
     * `dispatchIf($condition, new OrderPlaced(...))` puts the event
     * second, so the arguments are scanned rather than only the first
     * read.
     *
     * Keyed arbitrarily rather than as a list: a named argument gives
     * getArgs() a string key, and this only iterates — foreach keeps
     * insertion order whatever the keys are, which is all "first" needs.
     *
     * @param array<Arg> $args
     */
    private function firstInstantiated(array $args): ?string
    {
        foreach ($args as $arg) {
            if ($arg->value instanceof New_ && $arg->value->class instanceof Name) {
                return $this->types->resolve($arg->value->class);
            }

            if ($arg->value instanceof ClassConstFetch
                && $arg->value->name instanceof Identifier
                && $arg->value->name->toString() === 'class'
                && $arg->value->class instanceof Name) {
                return $this->types->resolve($arg->value->class);
            }
        }

        return null;
    }
}
