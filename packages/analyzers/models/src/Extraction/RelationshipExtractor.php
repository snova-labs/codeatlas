<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models\Extraction;

use CodeAtlas\Analyzers\Models\DTOs\RelationshipData;
use CodeAtlas\Analyzers\Models\Enums\RelationType;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Finds the Eloquent relationships a model declares.
 *
 * A relationship is a method whose body calls `$this->hasMany(...)` or
 * one of its siblings. That call *is* the declaration, so this is
 * reading the code rather than inferring from it — unlike the table
 * name, a relationship needs no provenance flag.
 *
 * Which argument means what differs per relationship, and only some
 * positions are unambiguous. Keys are reported for the three relations
 * whose signatures place them plainly, and left null elsewhere, rather
 * than reading position 1 as a foreign key on `belongsToMany`, where it
 * is the pivot table.
 */
final class RelationshipExtractor
{
    /**
     * Argument positions, per relationship, for the values reported.
     * Absent entries are deliberate: see the class comment.
     *
     * @var array<string, array{foreign?: int, local?: int, pivot?: int, through?: int}>
     */
    private const ARGUMENT_POSITIONS = [
        'hasOne' => ['foreign' => 1, 'local' => 2],
        'hasMany' => ['foreign' => 1, 'local' => 2],
        'belongsTo' => ['foreign' => 1, 'local' => 2],
        'belongsToMany' => ['pivot' => 1],
        'hasOneThrough' => ['through' => 1],
        'hasManyThrough' => ['through' => 1],
    ];

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->types = new TypeRenderer($file);
    }

    /**
     * @return list<RelationshipData>
     */
    public function extract(Class_ $class, string $modelFqcn): array
    {
        $relationships = [];

        foreach ($class->stmts as $stmt) {
            if (!$stmt instanceof ClassMethod) {
                continue;
            }

            $relationship = $this->fromMethod($stmt, $modelFqcn);

            if ($relationship !== null) {
                $relationships[] = $relationship;
            }
        }

        return $relationships;
    }

    /**
     * The relationship a method declares, if it declares one.
     *
     * The first relationship call in the body wins: a method that
     * returns `$this->hasMany(...)->where(...)` still declares a
     * hasMany, and the finder reaches it inside the chain.
     */
    private function fromMethod(ClassMethod $method, string $modelFqcn): ?RelationshipData
    {
        foreach ((new NodeFinder())->findInstanceOf($method, MethodCall::class) as $call) {
            if (!$call instanceof MethodCall || !$call->name instanceof Identifier) {
                continue;
            }

            if (!$call->var instanceof Variable || $call->var->name !== 'this') {
                continue;
            }

            $type = RelationType::tryFrom($call->name->toString());

            if ($type === null) {
                continue;
            }

            return $this->build($method, $call, $type, $modelFqcn);
        }

        return null;
    }

    private function build(
        ClassMethod $method,
        MethodCall $call,
        RelationType $type,
        string $modelFqcn,
    ): RelationshipData {
        $args = $this->positionalArgs($call);
        $positions = self::ARGUMENT_POSITIONS[$type->value] ?? [];

        return new RelationshipData(
            modelFqcn: $modelFqcn,
            name: $method->name->toString(),
            type: $type,
            // morphTo names no class at all: its target is decided at
            // runtime by a stored type column, so there is nothing to
            // report and nothing to draw an edge to.
            relatedModel: $type->hasKnownTarget() ? $this->classArg($args, 0) : null,
            foreignKey: $this->stringArg($args, $positions['foreign'] ?? null),
            localKey: $this->stringArg($args, $positions['local'] ?? null),
            pivotTable: $this->stringArg($args, $positions['pivot'] ?? null),
            throughModel: $this->classArg($args, $positions['through'] ?? null),
            line: $method->getStartLine(),
        );
    }

    /**
     * Named arguments are skipped: their position carries no meaning, so
     * reading them positionally would attach the wrong value to a key.
     *
     * @return list<Expr>
     */
    private function positionalArgs(MethodCall $call): array
    {
        $args = [];

        foreach ($call->args as $arg) {
            if ($arg instanceof Arg && $arg->name === null) {
                $args[] = $arg->value;
            }
        }

        return $args;
    }

    /**
     * @param list<Expr> $args
     */
    private function classArg(array $args, ?int $position): ?string
    {
        if ($position === null || !isset($args[$position])) {
            return null;
        }

        $expr = $args[$position];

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

    /**
     * @param list<Expr> $args
     */
    private function stringArg(array $args, ?int $position): ?string
    {
        if ($position === null || !isset($args[$position])) {
            return null;
        }

        $expr = $args[$position];

        return $expr instanceof String_ ? $expr->value : null;
    }
}
