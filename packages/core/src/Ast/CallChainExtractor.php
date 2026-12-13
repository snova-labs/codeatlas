<?php

declare(strict_types=1);

namespace CodeAtlas\Core\Ast;

use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Extracts fluent call chains from a class's method bodies.
 *
 * A query builder is invisible to per-call resolution: in
 * `User::query()->where(...)->first()`, only `query()` has a receiver
 * that can be typed — `where()` is called on whatever `query()` returned
 * and `first()` on whatever `where()` returned. Following return types
 * would mean resolving the whole framework; CodeAtlas does not. So the
 * chain is read syntactically instead, from its root outward, which is
 * exactly as much as a static map can honestly claim.
 *
 * Roots resolve two ways, both already proven in CallSiteExtractor:
 * a static call on a class name (`User::query()`), and a property on
 * $this whose type is known (`$this->model->newQuery()`).
 *
 * Only maximal chains are returned. Every inner link of a chain is also
 * a MethodCall node in the AST, so reporting each one would turn one
 * three-call chain into three chains of decreasing length.
 *
 * Typed against the concrete ParsedFile because it needs the AST
 * helpers, which ParsedFileInterface intentionally omits to keep the
 * contracts package free of a PhpParser\Node import.
 */
final class CallChainExtractor
{
    private readonly TypeRenderer $types;

    private readonly NodeFinder $finder;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
        $this->finder = new NodeFinder();
    }

    /**
     * Call chains per method name, in source order.
     *
     * @param array<string, string> $properties Property name => FQCN, as
     *                                          CallSiteExtractor::propertyTypes() builds it
     *
     * @return array<string, list<CallChain>>
     */
    public function extract(Class_ $class, array $properties): array
    {
        $chains = [];

        foreach ($class->getMethods() as $method) {
            $found = $this->methodChains($method, $properties);

            if ($found !== []) {
                $chains[$method->name->toString()] = $found;
            }
        }

        return $chains;
    }

    /**
     * @param array<string, string> $properties
     *
     * @return list<CallChain>
     */
    private function methodChains(ClassMethod $method, array $properties): array
    {
        if ($method->stmts === null) {
            return [];
        }

        /** @var list<Node> $nodes */
        $nodes = $this->finder->find(
            $method->stmts,
            static fn(Node $node): bool => $node instanceof MethodCall || $node instanceof StaticCall,
        );

        // Every inner link of a chain is itself a call node, so collect
        // the ones that are some other call's receiver and keep only the
        // calls nothing else is built on: the chain ends.
        $inner = [];

        foreach ($nodes as $node) {
            if ($node instanceof MethodCall) {
                $inner[spl_object_id($node->var)] = true;
            }
        }

        $chains = [];

        foreach ($nodes as $node) {
            if (isset($inner[spl_object_id($node)])) {
                continue;
            }

            $chain = $this->chain($node, $properties);

            if ($chain !== null) {
                $chains[] = $chain;
            }
        }

        return $chains;
    }

    /**
     * Walk a chain from its outermost call down to its root.
     *
     * @param array<string, string> $properties
     */
    private function chain(Node $node, array $properties): ?CallChain
    {
        if (!$node instanceof MethodCall && !$node instanceof StaticCall) {
            return null;
        }

        $line = $node->getStartLine();
        $methods = [];
        $current = $node;

        while ($current instanceof MethodCall) {
            if (!$current->name instanceof Identifier) {
                // A dynamic method name breaks the sequence; a partial
                // chain would read as a complete one.
                return null;
            }

            array_unshift($methods, $current->name->toString());
            $current = $current->var;
        }

        if ($current instanceof StaticCall) {
            return $this->staticRooted($current, $methods, $line);
        }

        return $this->propertyRooted($current, $methods, $line, $properties);
    }

    /**
     * `User::query()->where(...)` — the root is the class name itself.
     *
     * @param list<string> $methods
     */
    private function staticRooted(StaticCall $root, array $methods, int $line): ?CallChain
    {
        if (!$root->name instanceof Identifier || !$root->class instanceof Name) {
            return null;
        }

        // Checked on the written name: resolve() would turn "self" into
        // "App\Repositories\self", which no builtin check would catch.
        if (in_array(strtolower($root->class->toString()), ['self', 'static', 'parent'], true)) {
            return null;
        }

        $fqcn = $this->types->resolve($root->class);

        if (TypeRenderer::isBuiltin($fqcn)) {
            return null;
        }

        array_unshift($methods, $root->name->toString());

        return new CallChain(
            rootFqcn: $fqcn,
            methods: $methods,
            line: $line,
            kind: CallChain::KIND_STATIC,
            via: $root->class->toString(),
        );
    }

    /**
     * `$this->model->newQuery()->get()` — the root is a typed property.
     *
     * @param list<string> $methods
     * @param array<string, string> $properties
     */
    private function propertyRooted(Expr $root, array $methods, int $line, array $properties): ?CallChain
    {
        if ($methods === []) {
            return null;
        }

        if (!$root instanceof PropertyFetch || !$root->var instanceof Variable || $root->var->name !== 'this') {
            return null;
        }

        if (!$root->name instanceof Identifier) {
            return null;
        }

        $property = $root->name->toString();

        if (!isset($properties[$property])) {
            return null;
        }

        return new CallChain(
            rootFqcn: $properties[$property],
            methods: $methods,
            line: $line,
            kind: CallChain::KIND_INSTANCE,
            via: '$this->' . $property,
        );
    }
}
