<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories\Extraction;

use CodeAtlas\Analyzers\Repositories\Enums\ModelSource;
use CodeAtlas\Core\Ast\CallChain;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Property;

/**
 * Infers which model a repository speaks for, and records how.
 *
 * Nothing in PHP declares "this repository is for that model", so the
 * answer has to be inferred — and the inference is only useful if it
 * carries its own provenance. A model read off a constructor signature
 * is a fact about the code; a model guessed from a method return type is
 * a reading of it. Both are worth having; conflating them is not.
 *
 * The four routes are tried in confidence order and the first result
 * wins. When none applies, the model is null — a repository whose model
 * cannot be determined is reported as such rather than attached to
 * whichever model happened to be mentioned nearby.
 */
final class ModelInference
{
    /**
     * The namespace prefix a class must carry to be treated as a model.
     * A Laravel convention, and the same one the controller and service
     * analyzers use for their DependsOn edges.
     */
    private const MODEL_NAMESPACE = 'App\\Models\\';

    /**
     * Property names conventionally holding a repository's model class.
     */
    private const MODEL_PROPERTIES = ['model', 'modelClass'];

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
    }

    /**
     * @param array<string, list<CallChain>> $chains Call chains per method
     *
     * @return array{0: ?string, 1: ?ModelSource}
     */
    public function infer(ClassShape $shape, Class_ $class, array $chains): array
    {
        foreach (ModelSource::byConfidence() as $source) {
            $model = match ($source) {
                ModelSource::Constructor => $this->fromConstructor($shape),
                ModelSource::Property => $this->fromProperty($class),
                ModelSource::StaticCall => $this->fromChains($chains),
                ModelSource::ReturnType => $this->fromReturnTypes($shape),
            };

            if ($model !== null) {
                return [$model, $source];
            }
        }

        return [null, null];
    }

    public static function isModel(string $fqcn): bool
    {
        return str_starts_with($fqcn, self::MODEL_NAMESPACE);
    }

    /**
     * `__construct(private readonly User $model)`.
     */
    private function fromConstructor(ClassShape $shape): ?string
    {
        foreach ($shape->dependencies as $dependency) {
            if (self::isModel($dependency->fqcn)) {
                return $dependency->fqcn;
            }
        }

        return null;
    }

    /**
     * `protected $model = User::class;` or `protected $model = 'App\Models\User';`
     */
    private function fromProperty(Class_ $class): ?string
    {
        foreach ($class->stmts as $stmt) {
            if (!$stmt instanceof Property) {
                continue;
            }

            foreach ($stmt->props as $prop) {
                if (!in_array($prop->name->toString(), self::MODEL_PROPERTIES, true)) {
                    continue;
                }

                $model = $prop->default === null ? null : $this->classReference($prop->default);

                if ($model !== null && self::isModel($model)) {
                    return $model;
                }
            }
        }

        return null;
    }

    /**
     * `User::query()->where(...)` in a method body. The first model
     * reached by a static chain wins — a repository that queries two
     * models is primarily about the one it queries first, and the rest
     * are still visible as Calls edges.
     *
     * @param array<string, list<CallChain>> $chains
     */
    private function fromChains(array $chains): ?string
    {
        foreach ($chains as $methodChains) {
            foreach ($methodChains as $chain) {
                if ($chain->kind === CallChain::KIND_STATIC && self::isModel($chain->rootFqcn)) {
                    return $chain->rootFqcn;
                }
            }
        }

        return null;
    }

    /**
     * `public function find(int $id): ?User`. Declared order, so the
     * repository's first model-returning method decides.
     */
    private function fromReturnTypes(ClassShape $shape): ?string
    {
        foreach ($shape->methods as $method) {
            if ($method->returnType === null) {
                continue;
            }

            $type = ltrim($method->returnType, '?');

            if (self::isModel($type)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * `Foo::class` or a qualified string literal, resolved through use
     * statements.
     */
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
