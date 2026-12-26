<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\Extraction;

use CodeAtlas\Analyzers\Models\DTOs\ModelData;
use CodeAtlas\Core\Ast\ClassShapeExtractor;
use CodeAtlas\Core\Ast\PropertyReader;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;

/**
 * Maps one model class onto the Models result schema.
 *
 * The AST work lives in CodeAtlas\Core\Ast (class shape, property
 * values); what is specific here is the Laravel vocabulary: which
 * property names mean what, that a method called `scopeActive` declares
 * a scope named `active`, and that a factory follows a namespace
 * convention when nothing declares one.
 *
 * Typed against the concrete ParsedFile because the core extractors
 * need its AST helpers, which ParsedFileInterface omits to keep the
 * contracts package free of a PhpParser import.
 */
final class ModelExtractor
{
    /**
     * Laravel 11 replaced `protected $casts` with a `casts()` method.
     * Both are read, with the method taking precedence, since a model
     * that has migrated declares only the method.
     */
    private const CASTS_METHOD = 'casts';

    /** `#[ObservedBy([OrderObserver::class])]` — the Laravel 11 form. */
    private const OBSERVED_BY = 'Illuminate\\Database\\Eloquent\\Attributes\\ObservedBy';

    /** Where `HasFactory` looks for a model's factory when nothing says otherwise. */
    private const FACTORY_NAMESPACE = 'Database\\Factories\\';

    private readonly PropertyReader $properties;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->properties = new PropertyReader($file);
        $this->types = new TypeRenderer($file);
    }

    /**
     * @param array<string, list<string>> $observers Model FQCN => observer FQCNs,
     *                                               as registered in providers
     */
    public function extract(array $observers = []): ?ModelData
    {
        $class = $this->file->findNodes(Class_::class)[0] ?? null;

        if ($class === null) {
            return null;
        }

        $shape = (new ClassShapeExtractor($this->file))->shape($class);

        if ($shape === null) {
            return null;
        }

        [$table, $tableSource] = (new TableInference())->infer(
            $shape->name,
            $this->properties->string($class, 'table'),
        );

        return ModelData::fromShape(
            shape: $shape,
            table: $table,
            tableSource: $tableSource,
            relationships: (new RelationshipExtractor($this->file))->extract($class, $shape->fqcn),
            scopes: $this->scopes($class),
            casts: $this->casts($class),
            fillable: $this->properties->strings($class, 'fillable'),
            guarded: $this->properties->strings($class, 'guarded'),
            hidden: $this->properties->strings($class, 'hidden') ?? [],
            appends: $this->properties->strings($class, 'appends') ?? [],
            observers: $this->observers($class, $shape->fqcn, $observers),
            events: $this->properties->map($class, 'dispatchesEvents') ?? [],
            factory: $this->factory($shape->fqcn, $shape->name, $shape->traits),
        );
    }

    /**
     * Local scopes: `public function scopeActive($query)` declares a
     * scope used as `Order::active()`. The name reported is the one a
     * caller writes, without the prefix.
     *
     * @return list<string>
     */
    private function scopes(Class_ $class): array
    {
        $scopes = [];

        foreach ($class->getMethods() as $method) {
            $name = $method->name->toString();

            if (!str_starts_with($name, 'scope') || strlen($name) <= 5) {
                continue;
            }

            $scopes[] = lcfirst(substr($name, 5));
        }

        return $scopes;
    }

    /**
     * Casts from either form, the Laravel 11 method winning when both
     * are present.
     *
     * @return array<string, string>
     */
    private function casts(Class_ $class): array
    {
        return $this->properties->mapFromMethod($class, self::CASTS_METHOD)
            ?? $this->properties->map($class, 'casts')
            ?? [];
    }

    /**
     * Observers, from the three places Laravel accepts them: the
     * `#[ObservedBy]` attribute, an `$observers` property, and
     * `Model::observe(...)` in a service provider (passed in, since that
     * lives in a different file).
     *
     * @param array<string, list<string>> $registered
     *
     * @return list<string>
     */
    private function observers(Class_ $class, string $fqcn, array $registered): array
    {
        $observers = $this->observedByAttribute($class);

        foreach ($this->properties->strings($class, 'observers') ?? [] as $observer) {
            $observers[] = $observer;
        }

        foreach ($registered[$fqcn] ?? [] as $observer) {
            $observers[] = $observer;
        }

        return array_values(array_unique($observers));
    }

    /**
     * `#[ObservedBy(OrderObserver::class)]` or
     * `#[ObservedBy([OrderObserver::class, AuditObserver::class])]`.
     *
     * Attribute arguments are read here rather than in core: core's
     * ClassShape carries attribute names only, and one analyzer needing
     * their values is not yet reason to widen a type every analyzer
     * depends on. The second one that needs it is.
     *
     * @return list<string>
     */
    private function observedByAttribute(Class_ $class): array
    {
        $observers = [];

        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($this->types->resolve($attribute->name) !== self::OBSERVED_BY) {
                    continue;
                }

                foreach ($attribute->args as $arg) {
                    if (!$arg instanceof Arg) {
                        continue;
                    }

                    if ($arg->value instanceof Array_) {
                        foreach ($arg->value->items as $item) {
                            if ($item instanceof ArrayItem) {
                                $observers = [...$observers, ...$this->classRef($item->value)];
                            }
                        }

                        continue;
                    }

                    $observers = [...$observers, ...$this->classRef($arg->value)];
                }
            }
        }

        return $observers;
    }

    /**
     * @return list<string>
     */
    private function classRef(mixed $expr): array
    {
        if (!$expr instanceof ClassConstFetch) {
            return [];
        }

        if (!$expr->name instanceof Identifier || $expr->name->toString() !== 'class') {
            return [];
        }

        if (!$expr->class instanceof Name) {
            return [];
        }

        $fqcn = $this->types->resolve($expr->class);

        return TypeRenderer::isBuiltin($fqcn) ? [] : [$fqcn];
    }

    /**
     * The model's factory.
     *
     * Only reported for a model that actually uses HasFactory: the
     * convention is what that trait applies, so naming a factory for a
     * model without it would invent a class that need not exist. A
     * `newFactory()` override is not followed — it returns a factory at
     * runtime, and guessing which would be executing the code.
     *
     * @param list<string> $traits
     */
    private function factory(string $fqcn, string $name, array $traits): ?string
    {
        $usesHasFactory = false;

        foreach ($traits as $trait) {
            if (str_ends_with($trait, '\\HasFactory') || $trait === 'HasFactory') {
                $usesHasFactory = true;

                break;
            }
        }

        if (!$usesHasFactory) {
            return null;
        }

        return self::FACTORY_NAMESPACE . $name . 'Factory';
    }
}
