<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\Extraction;

use CodeAtlas\Analyzers\Jobs\DTOs\DispatchSite;
use CodeAtlas\Analyzers\Jobs\Enums\DispatchStyle;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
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
 * Finds the places a job is dispatched.
 *
 * Laravel offers a lot of spellings, and two of them — dispatchSync and
 * dispatchAfterResponse — do not queue at all. They are recorded with the
 * style that says so rather than folded in with the rest.
 *
 * A dispatch whose job cannot be named without executing the application,
 * such as `dispatch($job)` with a variable, yields nothing. Naming the
 * class would mean tracking the assignment, and a wrong edge in an
 * architecture map is worse than an absent one.
 */
final class DispatchExtractor
{
    private const HELPER = 'dispatch';

    private const HELPER_SYNC = 'dispatch_sync';

    /** Static and instance method names, mapped to what they mean. */
    private const METHODS = [
        'dispatch' => DispatchStyle::Static_,
        'dispatchIf' => DispatchStyle::Static_,
        'dispatchUnless' => DispatchStyle::Static_,
        'dispatchSync' => DispatchStyle::Sync,
        'dispatchNow' => DispatchStyle::Sync,
        'dispatchAfterResponse' => DispatchStyle::AfterResponse,
    ];

    private const BUS_CLASSES = ['Illuminate\Support\Facades\Bus', 'Bus'];

    private const DELAY_METHOD = 'delay';

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        // See ChainExtractor: resolve(Name) keeps an absolute name absolute.
        $this->types = new TypeRenderer($file);
    }

    /**
     * @return list<DispatchSite>
     */
    public function extract(): array
    {
        $sites = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $fqcn = $this->fqcn($class->name->toString());

            foreach ($class->getMethods() as $method) {
                foreach ($this->inMethod($method, $fqcn) as $site) {
                    $sites[] = $site;
                }
            }
        }

        return $sites;
    }

    /**
     * @return list<DispatchSite>
     */
    private function inMethod(ClassMethod $method, string $class): array
    {
        $sites = [];
        $name = $method->name->toString();
        $delayed = $this->delayedCalls($method);

        /** @var list<FuncCall> $calls */
        $calls = $this->finder->findInstanceOf($method, FuncCall::class);

        foreach ($calls as $call) {
            $site = $this->fromHelper($call, $class, $name, $delayed);

            if ($site !== null) {
                $sites[] = $site;
            }
        }

        /** @var list<StaticCall> $statics */
        $statics = $this->finder->findInstanceOf($method, StaticCall::class);

        foreach ($statics as $static) {
            $site = $this->fromStatic($static, $class, $name, $delayed);

            if ($site !== null) {
                $sites[] = $site;
            }
        }

        /** @var list<MethodCall> $instances */
        $instances = $this->finder->findInstanceOf($method, MethodCall::class);

        foreach ($instances as $instance) {
            $site = $this->fromInstance($instance, $class, $name, $delayed);

            if ($site !== null) {
                $sites[] = $site;
            }
        }

        return $sites;
    }

    /**
     * `dispatch(new SendInvoice($order))` and `dispatch_sync(...)`.
     *
     * @param array<int, true> $delayed
     */
    private function fromHelper(FuncCall $call, string $class, string $method, array $delayed): ?DispatchSite
    {
        if (!$call->name instanceof Name) {
            return null;
        }

        $name = $call->name->toString();

        if ($name !== self::HELPER && $name !== self::HELPER_SYNC) {
            return null;
        }

        $job = $this->firstInstantiated($call->args);

        if ($job === null) {
            return null;
        }

        return new DispatchSite(
            job: $job,
            class: $class,
            method: $method,
            style: $name === self::HELPER_SYNC ? DispatchStyle::Sync : DispatchStyle::Helper,
            line: $call->getStartLine(),
            delayed: isset($delayed[spl_object_id($call)]),
        );
    }

    /**
     * `SendInvoice::dispatch(...)` and `Bus::dispatch(new SendInvoice(...))`.
     *
     * @param array<int, true> $delayed
     */
    private function fromStatic(StaticCall $call, string $class, string $method, array $delayed): ?DispatchSite
    {
        if (!$call->name instanceof Identifier || !$call->class instanceof Name) {
            return null;
        }

        $called = $call->name->toString();
        $style = self::METHODS[$called] ?? null;

        if ($style === null) {
            return null;
        }

        $receiver = ltrim($this->types->resolve($call->class), '\\');

        // Bus::dispatch(new SendInvoice(...)) — the job is the argument,
        // and the facade itself must not be reported as a job.
        if (in_array($receiver, self::BUS_CLASSES, true) || str_ends_with($receiver, '\\Bus')) {
            $job = $this->firstInstantiated($call->args);

            if ($job === null) {
                return null;
            }

            return new DispatchSite(
                job: $job,
                class: $class,
                method: $method,
                style: $style === DispatchStyle::Static_ ? DispatchStyle::Facade : $style,
                line: $call->getStartLine(),
                delayed: isset($delayed[spl_object_id($call)]),
            );
        }

        if (TypeRenderer::isBuiltin($receiver)) {
            return null;
        }

        // SendInvoice::dispatch($order) — the job dispatches itself.
        return new DispatchSite(
            job: $receiver,
            class: $class,
            method: $method,
            style: $style,
            line: $call->getStartLine(),
            delayed: isset($delayed[spl_object_id($call)]),
        );
    }

    /**
     * `$this->bus->dispatch(new SendInvoice($order))`.
     *
     * @param array<int, true> $delayed
     */
    private function fromInstance(MethodCall $call, string $class, string $method, array $delayed): ?DispatchSite
    {
        if (!$call->name instanceof Identifier) {
            return null;
        }

        $called = $call->name->toString();
        $style = self::METHODS[$called] ?? null;

        if ($style === null) {
            return null;
        }

        $job = $this->firstInstantiated($call->args);

        if ($job === null) {
            return null;
        }

        return new DispatchSite(
            job: $job,
            class: $class,
            method: $method,
            style: $style === DispatchStyle::Static_ ? DispatchStyle::Instance : $style,
            line: $call->getStartLine(),
            delayed: isset($delayed[spl_object_id($call)]),
        );
    }

    /**
     * The first `new Something(...)` among the arguments.
     *
     * Scans all of them rather than only the first, because dispatchIf
     * puts its condition ahead of the job.
     *
     * Keyed arbitrarily rather than by position: a named argument gives
     * getArgs() a string key, and this only iterates — foreach keeps
     * insertion order whatever the keys are.
     *
     * @param array<Arg|\PhpParser\Node\VariadicPlaceholder> $args
     */
    private function firstInstantiated(array $args): ?string
    {
        foreach ($args as $arg) {
            if (!$arg instanceof Arg) {
                continue;
            }

            if (!$arg->value instanceof New_) {
                continue;
            }

            $new = $arg->value;

            if (!$new->class instanceof Name) {
                continue;
            }

            $fqcn = ltrim($this->types->resolve($new->class), '\\');

            if (!TypeRenderer::isBuiltin($fqcn)) {
                return $fqcn;
            }
        }

        return null;
    }

    /**
     * The dispatch calls in this method that have `->delay(...)` chained
     * onto them, keyed by object id.
     *
     * This walks *down* a delay call's receiver chain rather than up from
     * the dispatch. The parser attaches no `parent` attribute — checked,
     * rather than assumed — so looking upwards would have compiled, run,
     * and silently reported every dispatch as undelayed.
     *
     * @return array<int, true>
     */
    private function delayedCalls(ClassMethod $method): array
    {
        $delayed = [];

        /** @var list<MethodCall> $calls */
        $calls = $this->finder->findInstanceOf($method, MethodCall::class);

        foreach ($calls as $call) {
            if (!$call->name instanceof Identifier || $call->name->toString() !== self::DELAY_METHOD) {
                continue;
            }

            $receiver = $call->var;

            // ->dispatch(...)->onQueue('x')->delay($t) is one chain, so
            // descend past any intermediate calls to the dispatch itself.
            while ($receiver instanceof MethodCall) {
                if ($receiver->name instanceof Identifier
                    && isset(self::METHODS[$receiver->name->toString()])) {
                    $delayed[spl_object_id($receiver)] = true;
                }

                $receiver = $receiver->var;
            }

            if ($receiver instanceof StaticCall || $receiver instanceof FuncCall) {
                $delayed[spl_object_id($receiver)] = true;
            }
        }

        return $delayed;
    }

    private function fqcn(string $name): string
    {
        $namespace = $this->file->namespace();

        return $namespace === null ? $name : $namespace . '\\' . $name;
    }
}
