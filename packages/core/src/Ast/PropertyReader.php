<?php

declare(strict_types=1);

namespace CodeAtlas\Core\Ast;

use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;

/**
 * Reads the declared default values of a class's properties.
 *
 * Laravel puts a great deal of a class's configuration in plain property
 * defaults — `$table`, `$fillable`, `$casts`, `$dispatchesEvents` on a
 * model; `$queue` and `$tries` on a job; `$signature` on a command. All
 * of it is static, so it can be read without executing anything, but
 * every analyzer that wants it needs the same handling of class
 * constants, string literals and array shapes.
 *
 * That handling is what lives here. Which property *names* matter, and
 * what they mean, stays in the analyzer: core holds no framework
 * knowledge (CLAUDE.md rule 6).
 *
 * Values are read, not evaluated. A property whose default is a function
 * call or a concatenation reads as absent rather than as a guess.
 */
final class PropertyReader
{
    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
    }

    /**
     * Whether the class declares this property at all.
     *
     * Worth distinguishing from an empty value: `protected $guarded = []`
     * disables mass-assignment protection entirely, which is not the same
     * as a model that never mentions `$guarded`.
     */
    public function has(Class_ $class, string $name): bool
    {
        return $this->property($class, $name) !== null;
    }

    /**
     * A scalar string default: `protected $table = 'users';`, or a class
     * reference resolved through use statements.
     */
    public function string(Class_ $class, string $name): ?string
    {
        $default = $this->defaultOf($class, $name);

        return $default === null ? null : $this->scalar($default);
    }

    /**
     * A list default: `protected $fillable = ['name', 'email'];`.
     *
     * Entries that are not readable scalars are skipped rather than
     * guessed at, so a partially dynamic array yields the part that is
     * static.
     *
     * @return list<string>|null null when the property is not declared
     */
    public function strings(Class_ $class, string $name): ?array
    {
        $default = $this->defaultOf($class, $name);

        if ($default === null) {
            return null;
        }

        if (!$default instanceof Array_) {
            return [];
        }

        $values = [];

        foreach ($default->items as $item) {
            if (!$item instanceof ArrayItem) {
                continue;
            }

            $value = $this->scalar($item->value);

            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * A whole-number default: `public $tries = 3;`.
     *
     * Queue configuration is numeric, and `string()` would hand back "3"
     * for a literal 3 and for the string "3" alike. Reading it as an int
     * keeps the two apart and keeps the JSON contract's types honest.
     *
     * Returns null when the property is absent or is not a plain integer —
     * a computed default is left alone rather than half-interpreted.
     */
    public function int(Class_ $class, string $name): ?int
    {
        $default = $this->defaultOf($class, $name);

        return $default instanceof Int_ ? $default->value : null;
    }

    /**
     * A list of whole numbers: `public $backoff = [10, 30, 60];`.
     *
     * A bare `public $backoff = 10;` is read as the single-element list
     * `[10]`, because Laravel accepts both and they mean the same thing.
     *
     * @return list<int>|null null when the property is not declared
     */
    public function ints(Class_ $class, string $name): ?array
    {
        $default = $this->defaultOf($class, $name);

        if ($default === null) {
            return null;
        }

        if ($default instanceof Int_) {
            return [$default->value];
        }

        if (!$default instanceof Array_) {
            return [];
        }

        $values = [];

        foreach ($default->items as $item) {
            if ($item instanceof ArrayItem && $item->value instanceof Int_) {
                $values[] = $item->value->value;
            }
        }

        return $values;
    }

    /**
     * A keyed default: `protected $casts = ['verified_at' => 'datetime'];`.
     *
     * @return array<string, string>|null null when the property is not declared
     */
    public function map(Class_ $class, string $name): ?array
    {
        $default = $this->defaultOf($class, $name);

        if ($default === null) {
            return null;
        }

        return $default instanceof Array_ ? $this->mapOf($default) : [];
    }

    /**
     * A keyed value returned by a method rather than held in a property:
     * `protected function casts(): array { return [...]; }`.
     *
     * Laravel 11 moved `$casts` to a `casts()` method, so a reader that
     * only looked at properties would report nothing for a current model.
     * Only a direct `return [...]` is read; anything built up in
     * statements is left alone rather than half-interpreted.
     *
     * @return array<string, string>|null null when the method is absent
     *                                    or does not return a literal array
     */
    public function mapFromMethod(Class_ $class, string $name): ?array
    {
        foreach ($class->stmts as $stmt) {
            if (!$stmt instanceof ClassMethod || $stmt->name->toString() !== $name) {
                continue;
            }

            foreach ($stmt->stmts ?? [] as $inner) {
                if ($inner instanceof Return_ && $inner->expr instanceof Array_) {
                    return $this->mapOf($inner->expr);
                }
            }

            return null;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function mapOf(Array_ $array): array
    {
        $values = [];

        foreach ($array->items as $item) {
            if (!$item instanceof ArrayItem || $item->key === null) {
                continue;
            }

            $key = $this->scalar($item->key);
            $value = $this->scalar($item->value);

            if ($key !== null && $value !== null) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    private function property(Class_ $class, string $name): ?Property
    {
        foreach ($class->stmts as $stmt) {
            if (!$stmt instanceof Property) {
                continue;
            }

            foreach ($stmt->props as $prop) {
                if ($prop->name->toString() === $name) {
                    return $stmt;
                }
            }
        }

        return null;
    }

    private function defaultOf(Class_ $class, string $name): ?Expr
    {
        foreach ($class->stmts as $stmt) {
            if (!$stmt instanceof Property) {
                continue;
            }

            foreach ($stmt->props as $prop) {
                if ($prop->name->toString() === $name) {
                    return $prop->default;
                }
            }
        }

        return null;
    }

    /**
     * One readable value: a string, a number, a bool, null, or `Foo::class`.
     */
    private function scalar(Expr $expr): ?string
    {
        if ($expr instanceof String_) {
            return $expr->value;
        }

        if ($expr instanceof Int_ || $expr instanceof Float_) {
            return (string) $expr->value;
        }

        if ($expr instanceof ConstFetch) {
            $name = strtolower($expr->name->toString());

            return in_array($name, ['true', 'false', 'null'], true) ? $name : null;
        }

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

        return null;
    }
}
