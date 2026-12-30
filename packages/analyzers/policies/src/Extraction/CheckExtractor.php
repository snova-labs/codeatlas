<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Extraction;

use CodeAtlas\Analyzers\Policies\DTOs\AbilityCheck;
use CodeAtlas\Analyzers\Policies\Enums\CheckStyle;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Finds every place the application checks an authorization ability.
 *
 * Laravel offers many spellings of the same question, and they are not
 * interchangeable: `authorize()` throws, `allows()` returns a boolean.
 * Which was used is kept, because a boolean nobody branches on grants
 * access while looking exactly like a check that works.
 *
 * Resolving the **subject** is what makes a check useful. A bare
 * `view` belongs to no policy in particular; `view` against
 * `App\Models\Order` belongs to whatever guards orders. Two readings give
 * a subject without running anything:
 *
 *   authorize('view', Order::class)   — named outright
 *   public function show(Order $order) { $this->authorize('view', $order); }
 *
 * The second is route-model binding, which is how most controllers are
 * written, so the containing method's parameter types are matched against
 * the variable passed. A subject reached any other way is left null
 * rather than guessed: an unresolved subject still proves the ability is
 * checked somewhere, which is the weaker but honest claim.
 */
final class CheckExtractor
{
    /**
     * Instance-call method names, by the style each spells.
     */
    private const INSTANCE_STYLES = [
        'authorize' => CheckStyle::Authorize,
        'can' => CheckStyle::Can,
        'cannot' => CheckStyle::Cannot,
        'cant' => CheckStyle::Cannot,
    ];

    /**
     * Static-call method names on the Gate facade.
     */
    private const GATE_STYLES = [
        'authorize' => CheckStyle::GateAuthorize,
        'allows' => CheckStyle::GateAllows,
        'denies' => CheckStyle::GateDenies,
        'any' => CheckStyle::GateAny,
        'none' => CheckStyle::GateNone,
        'check' => CheckStyle::GateAllows,
    ];

    /**
     * Facades whose static calls are authorization checks.
     *
     * Matched on the short name too, because a file that imports the
     * facade writes `Gate::allows(...)` while one that does not writes
     * the fully qualified name.
     */
    private const GATE_CLASSES = [
        'Gate',
        'Illuminate\\Support\\Facades\\Gate',
    ];

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        $this->types = new TypeRenderer($file);
    }

    /**
     * Every ability check in the file.
     *
     * @return list<AbilityCheck>
     */
    public function extract(): array
    {
        $checks = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            $fqcn = $this->fqcnOf($class);

            if ($fqcn === null) {
                continue;
            }

            foreach ($class->getMethods() as $method) {
                foreach ($this->inMethod($fqcn, $method) as $check) {
                    $checks[] = $check;
                }
            }
        }

        return $checks;
    }

    /**
     * Checks inside one method body.
     *
     * @return list<AbilityCheck>
     */
    private function inMethod(string $class, ClassMethod $method): array
    {
        $checks = [];
        $parameters = $this->parameterTypes($method);
        $name = $method->name->toString();

        $calls = $this->finder->find(
            $method->stmts ?? [],
            static fn(Node $n): bool => $n instanceof MethodCall || $n instanceof StaticCall,
        );

        foreach ($calls as $call) {
            // Narrowed by branch rather than by the finder's callback: the
            // finder is typed to return any node, and only the instanceof
            // tells the reader, and the analyser, which call this is.
            if ($call instanceof StaticCall) {
                $found = $this->fromStaticCall($call, $class, $name, $parameters);
            } elseif ($call instanceof MethodCall) {
                $found = $this->fromInstanceCall($call, $class, $name, $parameters);
            } else {
                continue;
            }

            foreach ($found as $check) {
                $checks[] = $check;
            }
        }

        return $checks;
    }

    /**
     * `Gate::allows('view', $order)` and its siblings.
     *
     * @param array<string, string> $parameters
     *
     * @return list<AbilityCheck>
     */
    private function fromStaticCall(
        StaticCall $call,
        string $class,
        string $method,
        array $parameters,
    ): array {
        if (!$call->class instanceof Name || !$call->name instanceof Identifier) {
            return [];
        }

        $facade = $this->types->resolve($call->class);

        if (!in_array($facade, self::GATE_CLASSES, true) && !in_array($call->class->toString(), self::GATE_CLASSES, true)) {
            return [];
        }

        $style = self::GATE_STYLES[$call->name->toString()] ?? null;

        if ($style === null) {
            return [];
        }

        return $this->build($call, $style, $class, $method, $parameters);
    }

    /**
     * `$this->authorize('view', $order)` and `$user->can('view', $order)`.
     *
     * @param array<string, string> $parameters
     *
     * @return list<AbilityCheck>
     */
    private function fromInstanceCall(
        MethodCall $call,
        string $class,
        string $method,
        array $parameters,
    ): array {
        if (!$call->name instanceof Identifier) {
            return [];
        }

        $style = self::INSTANCE_STYLES[$call->name->toString()] ?? null;

        if ($style === null) {
            return [];
        }

        return $this->build($call, $style, $class, $method, $parameters);
    }

    /**
     * Turn one matched call into the checks it makes.
     *
     * `Gate::any(['view', 'update'], $order)` asks about several abilities
     * in one call, so an array first argument yields one check each.
     *
     * @param array<string, string> $parameters
     *
     * @return list<AbilityCheck>
     */
    private function build(
        MethodCall|StaticCall $call,
        CheckStyle $style,
        string $class,
        string $method,
        array $parameters,
    ): array {
        $args = [];

        foreach ($call->args as $arg) {
            if ($arg instanceof Arg) {
                $args[] = $arg;
            }
        }

        if ($args === []) {
            return [];
        }

        $abilities = $this->abilitiesOf($args[0]->value);

        if ($abilities === []) {
            return [];
        }

        $subject = count($args) > 1
            ? $this->subjectOf($args[1]->value, $parameters)
            : null;

        $checks = [];

        foreach ($abilities as $ability) {
            $checks[] = new AbilityCheck(
                class: $class,
                method: $method,
                ability: $ability,
                style: $style,
                subject: $subject,
                line: $call->getStartLine(),
            );
        }

        return $checks;
    }

    /**
     * The ability names one argument asks about.
     *
     * A `view-reports` gate and a `view` policy ability are both plain
     * strings here; which it turns out to be is settled later, against
     * what the application actually declares.
     *
     * @return list<string>
     */
    private function abilitiesOf(Expr $expr): array
    {
        if ($expr instanceof String_) {
            return $expr->value === '' ? [] : [$expr->value];
        }

        if (!$expr instanceof Array_) {
            return [];
        }

        $abilities = [];

        foreach ($expr->items as $item) {
            if ($item instanceof ArrayItem && $item->value instanceof String_ && $item->value->value !== '') {
                $abilities[] = $item->value->value;
            }
        }

        return $abilities;
    }

    /**
     * The class a check was made against.
     *
     * @param array<string, string> $parameters variable name => FQCN
     */
    private function subjectOf(Expr $expr, array $parameters): ?string
    {
        if ($expr instanceof ClassConstFetch) {
            if (!$expr->name instanceof Identifier || $expr->name->toString() !== 'class') {
                return null;
            }

            return $expr->class instanceof Name ? $this->types->resolve($expr->class) : null;
        }

        if ($expr instanceof Variable && is_string($expr->name)) {
            return $parameters[$expr->name] ?? null;
        }

        // `[Order::class, $something]` — Laravel's form for an ability on a
        // class rather than an instance. Only the class half is read.
        if ($expr instanceof Array_) {
            foreach ($expr->items as $item) {
                if ($item instanceof ArrayItem) {
                    return $this->subjectOf($item->value, $parameters);
                }
            }
        }

        return null;
    }

    /**
     * Parameter name => declared class, for the containing method.
     *
     * This is what resolves `$order` in `authorize('view', $order)` back
     * to a model: route-model binding types the parameter, so the
     * signature already says what the variable holds.
     *
     * @return array<string, string>
     */
    private function parameterTypes(ClassMethod $method): array
    {
        $types = [];

        foreach ($method->params as $param) {
            if (!$param->var instanceof Variable || !is_string($param->var->name)) {
                continue;
            }

            if ($param->type === null) {
                continue;
            }

            $type = $this->types->render($param->type);
            $type = ltrim($type, '?');

            if ($type === '' || TypeRenderer::isBuiltin($type)) {
                continue;
            }

            $types[$param->var->name] = $type;
        }

        return $types;
    }

    /**
     * The FQCN of a class node, resolved against the file's namespace.
     */
    private function fqcnOf(Class_ $class): ?string
    {
        if ($class->name === null) {
            return null;
        }

        return $this->file->resolveClassName($class->name->toString());
    }
}
