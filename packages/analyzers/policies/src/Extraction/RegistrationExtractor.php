<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Extraction;

use CodeAtlas\Analyzers\Policies\DTOs\GateData;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;

/**
 * Reads authorization wiring out of a service provider.
 *
 * Three forms, all of which a Laravel application may use at once:
 *
 *   protected $policies = [Order::class => OrderPolicy::class];
 *   Gate::policy(Order::class, OrderPolicy::class);
 *   Gate::define('view-reports', [ReportPolicy::class, 'view']);
 *
 * The first two pair a model with a policy. The third declares a gate:
 * an ability with no policy class behind it, bound to a callable or an
 * inline closure. A closure's body is not read — deciding what it would
 * return means running it, and CodeAtlas does not execute application
 * code — so a closure gate is recorded as existing, with its handler
 * left null rather than guessed at.
 */
final class RegistrationExtractor
{
    private const POLICIES_PROPERTY = 'policies';

    private const POLICY_METHODS = ['policy'];

    private const DEFINE_METHODS = ['define'];

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        $this->types = new TypeRenderer($file);
    }

    /**
     * Model FQCN => policy FQCN, from both the property and the calls.
     *
     * Keyed by model because that is how Laravel resolves: given a model,
     * find its policy. A model registered twice keeps the first pairing,
     * which is also what the container does.
     *
     * @return array<string, string>
     */
    public function policies(): array
    {
        $pairs = $this->fromPoliciesProperty();

        foreach ($this->fromPolicyCalls() as $model => $policy) {
            $pairs[$model] ??= $policy;
        }

        return $pairs;
    }

    /**
     * Every gate defined in this file.
     *
     * @return list<GateData>
     */
    public function gates(): array
    {
        $gates = [];
        $seen = [];
        $provider = $this->declaringClass();

        /** @var list<StaticCall> $calls */
        $calls = $this->finder->findInstanceOf($this->file->ast(), StaticCall::class);

        foreach ($calls as $call) {
            if (!$call->name instanceof Identifier) {
                continue;
            }

            if (!in_array($call->name->toString(), self::DEFINE_METHODS, true)) {
                continue;
            }

            $args = $this->argsOf($call);

            if (count($args) < 2) {
                continue;
            }

            $ability = $args[0]->value instanceof String_ ? $args[0]->value->value : null;

            if ($ability === null || $ability === '' || isset($seen[$ability])) {
                continue;
            }

            $seen[$ability] = true;
            $handler = $args[1]->value;
            $isClosure = $handler instanceof Closure || $handler instanceof ArrowFunction;

            $gates[] = new GateData(
                ability: $ability,
                definedIn: $provider,
                handler: $isClosure ? null : $this->callable($handler),
                closure: $isClosure,
                line: $call->getStartLine(),
            );
        }

        return $gates;
    }

    /**
     * The `$policies` array of an AuthServiceProvider.
     *
     * @return array<string, string>
     */
    private function fromPoliciesProperty(): array
    {
        $pairs = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            foreach ($class->stmts as $statement) {
                if (!$statement instanceof Property) {
                    continue;
                }

                foreach ($statement->props as $property) {
                    if ($property->name->toString() !== self::POLICIES_PROPERTY) {
                        continue;
                    }

                    if (!$property->default instanceof Array_) {
                        continue;
                    }

                    foreach ($this->pairsOf($property->default) as $model => $policy) {
                        $pairs[$model] ??= $policy;
                    }
                }
            }
        }

        return $pairs;
    }

    /**
     * `Gate::policy(Order::class, OrderPolicy::class)` calls.
     *
     * @return array<string, string>
     */
    private function fromPolicyCalls(): array
    {
        $pairs = [];

        /** @var list<StaticCall> $calls */
        $calls = $this->finder->findInstanceOf($this->file->ast(), StaticCall::class);

        foreach ($calls as $call) {
            if (!$call->name instanceof Identifier) {
                continue;
            }

            if (!in_array($call->name->toString(), self::POLICY_METHODS, true)) {
                continue;
            }

            $args = $this->argsOf($call);

            if (count($args) < 2) {
                continue;
            }

            $model = $this->classReference($args[0]->value);
            $policy = $this->classReference($args[1]->value);

            if ($model === null || $policy === null || $model === $policy) {
                continue;
            }

            $pairs[$model] ??= $policy;
        }

        return $pairs;
    }

    /**
     * Model => policy, from an array literal keyed by model.
     *
     * @return array<string, string>
     */
    private function pairsOf(Array_ $array): array
    {
        $pairs = [];

        foreach ($array->items as $item) {
            if (!$item instanceof ArrayItem || $item->key === null) {
                continue;
            }

            $model = $this->classReference($item->key);
            $policy = $this->classReference($item->value);

            if ($model === null || $policy === null || $model === $policy) {
                continue;
            }

            $pairs[$model] ??= $policy;
        }

        return $pairs;
    }

    /**
     * `[ReportPolicy::class, 'view']` or `'ReportPolicy@view'` as a
     * `Class::method` string.
     */
    private function callable(Expr $expr): ?string
    {
        if ($expr instanceof Array_) {
            $parts = [];

            foreach ($expr->items as $item) {
                if ($item instanceof ArrayItem) {
                    $parts[] = $item->value;
                }
            }

            if (count($parts) < 2 || !$parts[1] instanceof String_) {
                return null;
            }

            $class = $this->classReference($parts[0]);

            return $class === null ? null : $class . '::' . $parts[1]->value;
        }

        if ($expr instanceof String_ && str_contains($expr->value, '@')) {
            [$class, $method] = explode('@', $expr->value, 2);

            return ltrim($class, '\\') . '::' . $method;
        }

        return null;
    }

    /**
     * The class this file declares, so a gate can say where it came from.
     */
    private function declaringClass(): ?string
    {
        // classNames() already returns qualified names. Resolving one again
        // prepends the file's namespace a second time, giving
        // App\Providers\App\Providers\AuthServiceProvider.
        $names = $this->file->classNames();

        return $names === [] ? null : $names[0];
    }

    /**
     * Positional arguments of a call.
     *
     * Narrowed by hand rather than with array_filter: args are
     * Arg|VariadicPlaceholder, and a callback-based filter does not
     * narrow the result type, so $args[0]->value would not be provably
     * defined.
     *
     * @return list<Arg>
     */
    private function argsOf(StaticCall $call): array
    {
        $args = [];

        foreach ($call->args as $arg) {
            if ($arg instanceof Arg) {
                $args[] = $arg;
            }
        }

        return $args;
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
}
