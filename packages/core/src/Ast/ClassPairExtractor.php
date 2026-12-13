<?php

declare(strict_types=1);

namespace CodeAtlas\Core\Ast;

use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * Reads pairs of class references out of two-argument method calls:
 *
 *   ->bind(UserServiceInterface::class, UserService::class)
 *   ->singleton(Clock::class, fn () => new SystemClock())
 *   ->alias('App\Contracts\Mailer', 'App\Mail\SesMailer')
 *
 * The method names are supplied by the caller, so this class knows
 * nothing about any framework's container — it is the AST half of
 * reading a registration, and which method names constitute one is a
 * convention each analyzer owns.
 *
 * Only statically determinable references are returned. A factory
 * closure is read for the class it instantiates; a closure that builds
 * its result dynamically contributes nothing, since resolving it would
 * mean executing application code. A pair naming the same class twice is
 * dropped: a class mapped to itself is a registration, not a
 * relationship between two classes.
 *
 * Typed against the concrete ParsedFile because it needs the AST
 * helpers, which ParsedFileInterface intentionally omits to keep the
 * contracts package free of a PhpParser\Node import.
 */
final class ClassPairExtractor
{
    private readonly TypeRenderer $types;

    private readonly NodeFinder $finder;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
        $this->finder = new NodeFinder();
    }

    /**
     * First argument's class => second argument's class.
     *
     * @param list<string> $methods Method names whose calls carry a pair
     *
     * @return array<string, string>
     */
    public function extract(array $methods): array
    {
        $pairs = [];

        /** @var list<MethodCall> $calls */
        $calls = $this->finder->findInstanceOf($this->file->ast(), MethodCall::class);

        foreach ($calls as $call) {
            if (!$call->name instanceof Identifier) {
                continue;
            }

            if (!in_array($call->name->toString(), $methods, true)) {
                continue;
            }

            // Narrowed by hand rather than with array_filter: args are
            // Arg|VariadicPlaceholder, and a callback-based filter does
            // not narrow the result type, so $args[0]->value would not
            // be provably defined.
            $args = [];

            foreach ($call->args as $arg) {
                if ($arg instanceof Arg) {
                    $args[] = $arg;
                }
            }

            if (count($args) < 2) {
                continue;
            }

            $first = $this->classReference($args[0]->value);
            $second = $this->instantiated($args[1]->value);

            if ($first === null || $second === null || $first === $second) {
                continue;
            }

            $pairs[$first] = $second;
        }

        return $pairs;
    }

    /**
     * A class reference, or the class instantiated by a factory closure.
     */
    private function instantiated(Expr $expr): ?string
    {
        if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
            $new = $this->finder->findFirstInstanceOf(
                $expr instanceof Closure ? $expr->stmts : [$expr->expr],
                New_::class,
            );

            return $new instanceof New_ && $new->class instanceof Name
                ? $this->types->resolve($new->class)
                : null;
        }

        return $this->classReference($expr);
    }

    /**
     * `Foo::class` or a plain "App\Foo" string literal. An unqualified
     * string is not treated as a class: "mailer" is a container alias,
     * not a class name, and nothing in the AST distinguishes them.
     */
    private function classReference(Expr $expr): ?string
    {
        if ($expr instanceof ClassConstFetch) {
            if (!$expr->name instanceof Identifier || $expr->name->toString() !== 'class') {
                return null;
            }

            return $expr->class instanceof Name ? $this->types->resolve($expr->class) : null;
        }

        if ($expr instanceof String_) {
            $value = ltrim($expr->value, '\\');

            return str_contains($value, '\\') ? $value : null;
        }

        return null;
    }
}
