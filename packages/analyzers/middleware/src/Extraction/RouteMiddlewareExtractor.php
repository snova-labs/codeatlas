<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Middleware\Extraction;

use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * Middleware names a route file refers to.
 *
 * Registration says what an application declares. This says what it
 * actually uses, which is not the same set: a route may name one of
 * Laravel's own aliases, which the app never declares and which the
 * analyzer would otherwise have no reason to produce a node for.
 *
 * Only the name is taken. Parameters (`throttle:60,1`, `can:view,order`)
 * belong to the call site, not to the middleware, and the policy
 * analyzer is what reads the `can:` arguments.
 */
final class RouteMiddlewareExtractor
{
    /** Chained calls that name middleware. */
    private const METHODS = ['middleware', 'withoutMiddleware'];

    private readonly NodeFinder $finder;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
    }

    /**
     * Middleware names referenced in this file, each once, in first-seen order.
     *
     * @return list<string>
     */
    public function extract(): array
    {
        $names = [];

        $calls = $this->finder->find(
            $this->file->ast(),
            static fn(Node $n): bool => $n instanceof MethodCall || $n instanceof StaticCall,
        );

        foreach ($calls as $call) {
            if (!$call instanceof MethodCall && !$call instanceof StaticCall) {
                continue;
            }

            if (!$call->name instanceof Identifier || !in_array($call->name->toString(), self::METHODS, true)) {
                continue;
            }

            foreach ($call->args as $arg) {
                if (!$arg instanceof Arg) {
                    continue;
                }

                foreach ($this->stringsOf($arg->value) as $value) {
                    // 'throttle:60,1' and 'can:view,order' name throttle and can.
                    $name = trim(explode(':', $value, 2)[0]);

                    // A fully qualified class is not an alias; the existing
                    // discovery path already covers those.
                    if ($name === '' || str_contains($name, '\\')) {
                        continue;
                    }

                    $names[$name] = true;
                }
            }
        }

        return array_keys($names);
    }

    /**
     * @return list<string>
     */
    private function stringsOf(Expr $expr): array
    {
        if ($expr instanceof String_) {
            return [$expr->value];
        }

        if (!$expr instanceof Array_) {
            return [];
        }

        $strings = [];

        foreach ($expr->items as $item) {
            if ($item instanceof ArrayItem && $item->value instanceof String_) {
                $strings[] = $item->value->value;
            }
        }

        return $strings;
    }
}
