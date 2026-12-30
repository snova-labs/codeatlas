<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Extraction;

use CodeAtlas\Analyzers\Policies\DTOs\AbilityCheck;
use CodeAtlas\Analyzers\Policies\Enums\CheckStyle;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * Reads `can:` authorization off route definitions.
 *
 *   Route::get('/orders/{order}', ...)->middleware('can:view,order');
 *   Route::get('/orders/{order}', ...)->can('view', 'order');
 *
 * This is the third place an application authorizes, after controllers
 * and gates, and the only one that does so without any code in a class.
 * Leaving it out would report a policy used exclusively this way as
 * never checked, which is the opposite of true — and a false finding is
 * worse than a missing one, because it invites someone to delete a rule
 * that is load-bearing.
 *
 * The subject is a route parameter name, not a class. `order` is matched
 * against the models the scanner found, the same way the policy naming
 * convention is, and left null when nothing matches.
 */
final class RouteCheckExtractor
{
    private const MIDDLEWARE_METHODS = ['middleware', 'withoutMiddleware'];

    private const CAN_PREFIX = 'can:';

    /** Router verbs that declare a route, in the forms the ID uses. */
    private const VERBS = ['get', 'post', 'put', 'patch', 'delete', 'options', 'any', 'match'];

    private readonly NodeFinder $finder;

    /**
     * @param array<string, string> $models Short name => model FQCN
     */
    public function __construct(
        private readonly ParsedFile $file,
        private readonly array $models = [],
    ) {
        $this->finder = new NodeFinder();
    }

    /**
     * Every `can:` check in the file.
     *
     * The containing class is the route file itself, which has none, so
     * checks are attributed to a pseudo-class named for the file. A route
     * file is not a class and inventing one would put a node in the graph
     * that no analyzer owns.
     *
     * @return list<AbilityCheck>
     */
    public function extract(string $routeFile): array
    {
        $checks = [];

        /** @var list<Node> $calls */
        $calls = $this->finder->find(
            $this->file->ast(),
            static fn(Node $n): bool => $n instanceof MethodCall || $n instanceof StaticCall,
        );

        foreach ($calls as $call) {
            if (!$call instanceof MethodCall && !$call instanceof StaticCall) {
                continue;
            }

            if (!$call->name instanceof Identifier) {
                continue;
            }

            $method = $call->name->toString();

            if ($method === 'can') {
                foreach ($this->fromCanCall($call, $routeFile) as $check) {
                    $checks[] = $check;
                }

                continue;
            }

            if (!in_array($method, self::MIDDLEWARE_METHODS, true)) {
                continue;
            }

            foreach ($this->fromMiddleware($call, $routeFile) as $check) {
                $checks[] = $check;
            }
        }

        return $checks;
    }

    /**
     * `->middleware('can:view,order')`, or an array holding one.
     *
     * @return list<AbilityCheck>
     */
    private function fromMiddleware(MethodCall|StaticCall $call, string $routeFile): array
    {
        $checks = [];

        foreach ($call->args as $arg) {
            if (!$arg instanceof Arg) {
                continue;
            }

            foreach ($this->stringsOf($arg->value) as $value) {
                if (!str_starts_with($value, self::CAN_PREFIX)) {
                    continue;
                }

                $parts = explode(',', substr($value, strlen(self::CAN_PREFIX)));
                $ability = trim($parts[0]);

                if ($ability === '') {
                    continue;
                }

                $checks[] = new AbilityCheck(
                    class: $routeFile,
                    method: null,
                    ability: $ability,
                    style: CheckStyle::Middleware,
                    subject: $this->subjectOf(array_slice($parts, 1)),
                    line: $call->getStartLine(),
                    route: $this->routeOf($call),
                );
            }
        }

        return $checks;
    }

    /**
     * `->can('view', 'order')`, the fluent form of the same middleware.
     *
     * @return list<AbilityCheck>
     */
    private function fromCanCall(MethodCall|StaticCall $call, string $routeFile): array
    {
        $args = [];

        foreach ($call->args as $arg) {
            if ($arg instanceof Arg) {
                $args[] = $arg;
            }
        }

        if ($args === [] || !$args[0]->value instanceof String_) {
            return [];
        }

        $ability = $args[0]->value->value;

        if ($ability === '') {
            return [];
        }

        $subject = count($args) > 1 && $args[1]->value instanceof String_
            ? $this->subjectOf([$args[1]->value->value])
            : null;

        return [new AbilityCheck(
            class: $routeFile,
            method: null,
            ability: $ability,
            style: CheckStyle::Middleware,
            subject: $subject,
            line: $call->getStartLine(),
            route: $this->routeOf($call),
        )];
    }

    /**
     * The route a chained call sits on, as the route analyzer's qualifier.
     *
     * `Route::get('/invoices/{invoice}', ...)->middleware('can:view,invoice')`
     * is one chain: walking back along its receivers reaches the
     * `Route::get` that names the verb and the URI. Without this the check
     * is real but edgeless, and a policy authorized only by route
     * middleware floats in the graph with nothing pointing at it — which
     * is the one finding this extractor exists to make visible.
     *
     * The `{verb}::{uri}` shape has to match what the route analyzer
     * builds. Rule 2 forbids importing that package, so the node ID
     * convention is the contract, and the graph-join test is what holds
     * the two to it.
     */
    private function routeOf(MethodCall|StaticCall $call): ?string
    {
        $node = $call;

        while (true) {
            if ($node instanceof StaticCall) {
                if (!$node->class instanceof Name || $node->class->getLast() !== 'Route') {
                    return null;
                }

                if (!$node->name instanceof Identifier) {
                    return null;
                }

                $verb = strtolower($node->name->toString());

                if (!in_array($verb, self::VERBS, true)) {
                    return null;
                }

                // Route::match(['get','post'], $uri, ...) puts the URI second.
                $uri = $verb === 'match'
                    ? $this->stringArg($node, 1)
                    : $this->stringArg($node, 0);

                if ($uri === null) {
                    return null;
                }

                if ($verb === 'match') {
                    $verbs = $this->argValue($node, 0);
                    $methods = $verbs === null ? [] : $this->stringsOf($verbs);
                } else {
                    $methods = [$verb];
                }

                if ($methods === []) {
                    return null;
                }

                return strtolower(implode('|', $methods)) . '::' . $uri;
            }

            // Only a MethodCall is left: the StaticCall branch above returns.
            $next = $node->var;

            if (!$next instanceof MethodCall && !$next instanceof StaticCall) {
                return null;
            }

            $node = $next;
        }
    }

    private function stringArg(StaticCall $call, int $index): ?string
    {
        $value = $this->argValue($call, $index);

        return $value instanceof String_ && $value->value !== '' ? $value->value : null;
    }

    private function argValue(StaticCall $call, int $index): ?Expr
    {
        $position = 0;

        foreach ($call->args as $arg) {
            if (!$arg instanceof Arg) {
                continue;
            }

            if ($position === $index) {
                return $arg->value;
            }

            $position++;
        }

        return null;
    }

    /**
     * A route parameter name matched against the scanned models.
     *
     * `can:view,order` names a route parameter, and `{order}` is bound to
     * a model by Laravel at request time. Matching the name is how that
     * binding is read without running anything; a parameter naming no
     * known model yields null.
     *
     * @param list<string> $parameters
     */
    private function subjectOf(array $parameters): ?string
    {
        foreach ($parameters as $parameter) {
            $name = trim($parameter);

            if ($name === '') {
                continue;
            }

            // `can:view,App\Models\Order` is also legal: a class name
            // rather than a parameter, used for class-level abilities.
            if (str_contains($name, '\\')) {
                return ltrim($name, '\\');
            }

            $short = ucfirst($name);

            if (isset($this->models[$short])) {
                return $this->models[$short];
            }
        }

        return null;
    }

    /**
     * Every string literal an expression holds, whether given directly or
     * inside an array.
     *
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
