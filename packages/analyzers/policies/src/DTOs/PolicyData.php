<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\DTOs;

use CodeAtlas\Analyzers\Policies\Enums\ModelSource;
use CodeAtlas\Contracts\Enums\NodeType;
use CodeAtlas\Core\Ast\MethodShape;

/**
 * One authorization policy: the model it guards, the abilities it
 * declares, and every check that resolves to it.
 */
final readonly class PolicyData
{
    /**
     * @param list<MethodShape> $abilities
     * @param list<string> $interfaces
     * @param list<string> $traits
     * @param list<AbilityCheck> $checks
     */
    public function __construct(
        public string $fqcn,
        public string $name,
        public ?string $namespace,
        public ?string $model,
        public ?ModelSource $modelSource,
        public bool $registered,
        public array $abilities,
        public bool $beforeHook,
        public bool $afterHook,
        public ?string $parent,
        public array $interfaces,
        public array $traits,
        public bool $abstract,
        public int $lineStart,
        public int $lineEnd,
        public array $checks = [],
    ) {}

    public function id(): string
    {
        return NodeType::Policy->id($this->fqcn);
    }

    /**
     * The same policy with its model and its checks attached.
     *
     * Both are discovered outside the policy's own file — the model from a
     * registration or a convention, the checks from wherever the
     * application authorizes — so the extractor cannot know either.
     *
     * @param list<AbilityCheck> $checks
     */
    public function with(?string $model, ?ModelSource $source, bool $registered, array $checks): self
    {
        return new self(
            fqcn: $this->fqcn,
            name: $this->name,
            namespace: $this->namespace,
            model: $model,
            modelSource: $source,
            registered: $registered,
            abilities: $this->abilities,
            beforeHook: $this->beforeHook,
            afterHook: $this->afterHook,
            parent: $this->parent,
            interfaces: $this->interfaces,
            traits: $this->traits,
            abstract: $this->abstract,
            lineStart: $this->lineStart,
            lineEnd: $this->lineEnd,
            checks: $checks,
        );
    }

    /**
     * The ability names this policy declares.
     *
     * @return list<string>
     */
    public function abilityNames(): array
    {
        return array_map(static fn(MethodShape $m): string => $m->name, $this->abilities);
    }

    public function declares(string $ability): bool
    {
        return in_array($ability, $this->abilityNames(), true);
    }

    /**
     * Abilities checked against this policy that it declares no method for.
     *
     * Laravel does not error on these: the check falls through to
     * `before()` if one exists, and otherwise denies. Either way the
     * intent in the calling code is not implemented here, which is
     * invisible from either side alone.
     *
     * An inherited ability is not missing — a policy extending a base
     * class need not redeclare what the parent already handles — so this
     * is only trustworthy for a policy with no parent. With a parent, the
     * unresolved names are still reported, because a reader can see the
     * parent in the same view and judge.
     *
     * @return list<string>
     */
    public function unimplementedAbilities(): array
    {
        $missing = [];

        foreach ($this->checks as $check) {
            if (!$this->declares($check->ability)) {
                $missing[$check->ability] = true;
            }
        }

        return array_keys($missing);
    }

    /**
     * Abilities this policy declares that nothing checks.
     *
     * Dead authorization: a rule written and never consulted. Only
     * meaningful once checks have been attached, and never claimed for a
     * policy nothing checks at all, where every ability would be listed
     * and the useful signal is `never-checked` on the policy itself.
     *
     * @return list<string>
     */
    public function uncheckedAbilities(): array
    {
        if ($this->checks === []) {
            return [];
        }

        $checked = [];

        foreach ($this->checks as $check) {
            $checked[$check->ability] = true;
        }

        return array_values(array_filter(
            $this->abilityNames(),
            static fn(string $a): bool => !isset($checked[$a]),
        ));
    }

    public function checked(): bool
    {
        return $this->checks !== [];
    }

    /**
     * Whether every check that reaches this policy only reads a boolean.
     *
     * Guarded on there being checks at all: with none, "every check is
     * advisory" is vacuously true, which would report an unchecked policy
     * as a soft-checked one — the opposite of what is wrong with it.
     */
    public function advisoryOnly(): bool
    {
        if ($this->checks === []) {
            return false;
        }

        foreach ($this->checks as $check) {
            if ($check->style->enforces()) {
                return false;
            }
        }

        return true;
    }

    /**
     * The classes that check this policy, each once, in first-seen order.
     *
     * @return list<string>
     */
    public function checkedBy(): array
    {
        $classes = [];

        foreach ($this->checks as $check) {
            $classes[$check->class] = true;
        }

        return array_keys($classes);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'fqcn' => $this->fqcn,
            'name' => $this->name,
            'namespace' => $this->namespace,
            'model' => $this->model,
            'model_source' => $this->modelSource?->value,
            'registered' => $this->registered,
            'abilities' => array_map(static fn(MethodShape $m): array => $m->toArray(), $this->abilities),
            'before_hook' => $this->beforeHook,
            'after_hook' => $this->afterHook,
            'checked_by' => $this->checkedBy(),
            'checks' => array_map(static fn(AbilityCheck $c): array => $c->toArray(), $this->checks),
            'unimplemented_abilities' => $this->unimplementedAbilities(),
            'unchecked_abilities' => $this->uncheckedAbilities(),
            'parent' => $this->parent,
            'interfaces' => $this->interfaces,
            'traits' => $this->traits,
            'abstract' => $this->abstract,
            'line_start' => $this->lineStart,
            'line_end' => $this->lineEnd,
        ];
    }
}
