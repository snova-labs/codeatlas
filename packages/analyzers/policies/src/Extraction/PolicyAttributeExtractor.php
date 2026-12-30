<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Extraction;

use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * Reads `#[UsePolicy(OrderPolicy::class)]` off a model class.
 *
 * Laravel 11 added this as an alternative to registering the pairing in
 * a provider, and it is the only one of the three forms that lives on the
 * model rather than next to the others. A reader that only looked at
 * providers would report a model with an attribute as having no policy.
 */
final class PolicyAttributeExtractor
{
    private const ATTRIBUTES = ['UsePolicy', 'Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy'];

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        $this->types = new TypeRenderer($file);
    }

    /**
     * Model FQCN => policy FQCN, for every attributed class in the file.
     *
     * @return array<string, string>
     */
    public function extract(): array
    {
        $pairs = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $policy = $this->policyOf($class);

            if ($policy === null) {
                continue;
            }

            $pairs[$this->file->resolveClassName($class->name->toString())] = $policy;
        }

        return $pairs;
    }

    private function policyOf(Class_ $class): ?string
    {
        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $name = $attribute->name->toString();

                if (!in_array($name, self::ATTRIBUTES, true)
                    && !in_array($this->types->resolve($attribute->name), self::ATTRIBUTES, true)) {
                    continue;
                }

                foreach ($attribute->args as $arg) {
                    if (!$arg instanceof Arg || !$arg->value instanceof ClassConstFetch) {
                        continue;
                    }

                    $value = $arg->value;

                    if (!$value->name instanceof Identifier || $value->name->toString() !== 'class') {
                        continue;
                    }

                    if ($value->class instanceof Name) {
                        return $this->types->resolve($value->class);
                    }
                }
            }
        }

        return null;
    }
}
