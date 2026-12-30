<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Extraction;

use CodeAtlas\Analyzers\Policies\DTOs\PolicyData;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\ClassShapeExtractor;
use CodeAtlas\Core\Ast\MethodShape;
use CodeAtlas\Core\Parser\ParsedFile;

/**
 * Reads one policy class: which abilities it declares, and whether it
 * short-circuits them.
 *
 * `before()` and `after()` are not abilities. `before()` runs ahead of
 * every ability and a truthy return grants all of them at once, which is
 * the single most consequential thing a policy can do and is invisible
 * from a route list. It is recorded as a property of the policy rather
 * than left in the ability list, where it would read as one more rule
 * among equals.
 */
final class PolicyExtractor
{
    /**
     * Methods that exist to hook the authorization lifecycle rather than
     * to answer an ability.
     */
    private const HOOKS = ['before', 'after'];

    private readonly ClassShapeExtractor $shapes;

    public function __construct(ParsedFile $file)
    {
        $this->shapes = new ClassShapeExtractor($file);
    }

    /**
     * Every policy class declared in the file.
     *
     * @return list<PolicyData>
     */
    public function extractAll(): array
    {
        $policies = [];

        foreach ($this->shapes->extractAll() as $shape) {
            $policies[] = $this->fromShape($shape);
        }

        return $policies;
    }

    private function fromShape(ClassShape $shape): PolicyData
    {
        return new PolicyData(
            fqcn: $shape->fqcn,
            name: $shape->name,
            namespace: $shape->namespace,
            model: null,
            modelSource: null,
            registered: false,
            abilities: $this->abilities($shape),
            beforeHook: $shape->hasMethod('before'),
            afterHook: $shape->hasMethod('after'),
            parent: $shape->parent,
            interfaces: $shape->interfaces,
            traits: $shape->traits,
            abstract: $shape->abstract,
            lineStart: $shape->lineStart,
            lineEnd: $shape->lineEnd,
        );
    }

    /**
     * Public methods that answer an ability.
     *
     * Only public ones: Laravel resolves an ability by calling the method,
     * so a protected helper named like an ability is not one. The
     * constructor is excluded for the same reason, and the two lifecycle
     * hooks because they are recorded separately.
     *
     * @return list<MethodShape>
     */
    private function abilities(ClassShape $shape): array
    {
        $abilities = [];

        foreach ($shape->declaredMethods() as $method) {
            if ($method->visibility !== 'public' || $method->static) {
                continue;
            }

            if ($method->name === '__construct' || in_array($method->name, self::HOOKS, true)) {
                continue;
            }

            $abilities[] = $method;
        }

        return $abilities;
    }
}
