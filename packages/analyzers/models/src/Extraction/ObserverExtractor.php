<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\Extraction;

use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;

/**
 * Finds `Order::observe(OrderObserver::class)` calls in a service
 * provider.
 *
 * Observers registered this way live in a different file from the model
 * they watch, so a model-only pass cannot see them — the analyzer reads
 * providers first and hands the result to ModelExtractor, the same way
 * the repository analyzer handles container bindings.
 *
 * This is not ClassPairExtractor's shape: that reads
 * `bind(Abstract::class, Concrete::class)`, two arguments to one call,
 * whereas here the model is the static receiver and the observer is the
 * only argument.
 */
final class ObserverExtractor
{
    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
    }

    /**
     * @return array<string, list<string>> Model FQCN => observer FQCNs
     */
    public function extract(): array
    {
        $observers = [];

        foreach ($this->file->findNodes(StaticCall::class) as $call) {
            if (!$call instanceof StaticCall) {
                continue;
            }

            if (!$call->name instanceof Identifier || $call->name->toString() !== 'observe') {
                continue;
            }

            if (!$call->class instanceof Name) {
                continue;
            }

            $model = $this->types->resolve($call->class);

            if (TypeRenderer::isBuiltin($model)) {
                continue;
            }

            foreach ($call->args as $arg) {
                if (!$arg instanceof Arg) {
                    continue;
                }

                foreach ($this->classReferences($arg->value) as $observer) {
                    $observers[$model] ??= [];

                    if (!in_array($observer, $observers[$model], true)) {
                        $observers[$model][] = $observer;
                    }
                }
            }
        }

        return $observers;
    }

    /**
     * The classes one argument names. `observe()` takes either a single
     * observer or an array of them, and both forms appear in real
     * providers.
     *
     * @return list<string>
     */
    private function classReferences(Expr $expr): array
    {
        if ($expr instanceof Array_) {
            $classes = [];

            foreach ($expr->items as $item) {
                if (!$item instanceof ArrayItem) {
                    continue;
                }

                $class = $this->classReference($item->value);

                if ($class !== null) {
                    $classes[] = $class;
                }
            }

            return $classes;
        }

        $class = $this->classReference($expr);

        return $class === null ? [] : [$class];
    }

    private function classReference(Expr $expr): ?string
    {
        if ($expr instanceof ClassConstFetch) {
            if (!$expr->name instanceof Identifier || $expr->name->toString() !== 'class') {
                return null;
            }

            if (!$expr->class instanceof Name) {
                return null;
            }

            $fqcn = $this->types->resolve($expr->class);

            return TypeRenderer::isBuiltin($fqcn) ? null : $fqcn;
        }

        if ($expr instanceof String_) {
            $value = ltrim($expr->value, '\\');

            return str_contains($value, '\\') ? $value : null;
        }

        return null;
    }
}
