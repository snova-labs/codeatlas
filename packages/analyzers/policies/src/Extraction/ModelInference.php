<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies\Extraction;

use CodeAtlas\Analyzers\Policies\DTOs\PolicyData;
use CodeAtlas\Analyzers\Policies\Enums\ModelSource;
use CodeAtlas\Core\Ast\MethodShape;
use CodeAtlas\Core\Ast\TypeRenderer;

/**
 * Decides which model a policy guards, and says how it decided.
 *
 * Four routes, taken in confidence order, the first that yields a result
 * winning. A registration states the pairing; an attribute states it on
 * the model; a type hint states it in passing, in an ability's signature;
 * the naming convention states nothing at all and is inferred from a
 * name, which is why it comes last and is marked as a guess.
 *
 * The convention is resolved against the models the scanner actually
 * found rather than by assuming a namespace. `App\Policies\OrderPolicy`
 * becomes `App\Models\Order` in a default application, but the same
 * policy in an older one guards `App\Order`, and inventing a node ID for
 * a model that does not exist is worse than reporting no model at all.
 */
final class ModelInference
{
    /**
     * @param array<string, string> $registered Model FQCN => policy FQCN
     * @param array<string, string> $attributed Model FQCN => policy FQCN
     * @param array<string, string> $models Short name => model FQCN
     */
    public function __construct(
        private readonly array $registered,
        private readonly array $attributed,
        private readonly array $models,
    ) {}

    /**
     * The model this policy guards, with the route that found it.
     *
     * @return array{0: string|null, 1: ModelSource|null}
     */
    public function for(PolicyData $policy): array
    {
        foreach (ModelSource::byConfidence() as $source) {
            $model = match ($source) {
                ModelSource::Registered => $this->fromMap($this->registered, $policy->fqcn),
                ModelSource::Attribute => $this->fromMap($this->attributed, $policy->fqcn),
                ModelSource::TypeHint => $this->fromAbilities($policy),
                ModelSource::Convention => $this->fromConvention($policy),
            };

            if ($model !== null) {
                return [$model, $source];
            }
        }

        return [null, null];
    }

    /**
     * Whether anything registered this policy, by any of the two declared
     * routes. A policy nothing registers is still reachable through
     * Laravel's convention, so this is reported rather than treated as an
     * error.
     */
    public function isRegistered(PolicyData $policy): bool
    {
        return $this->fromMap($this->registered, $policy->fqcn) !== null
            || $this->fromMap($this->attributed, $policy->fqcn) !== null;
    }

    /**
     * The model a map pairs with this policy.
     *
     * The maps are keyed by model, because that is the direction Laravel
     * resolves in, so finding a policy's model means searching the values.
     *
     * @param array<string, string> $map
     */
    private function fromMap(array $map, string $policy): ?string
    {
        foreach ($map as $model => $paired) {
            if ($paired === $policy) {
                return $model;
            }
        }

        return null;
    }

    /**
     * The second parameter of an ability: `view(User $user, Order $order)`.
     *
     * The first parameter is the authenticated user, so the model is the
     * one after it. An ability like `viewAny(User $user)` has no second
     * parameter and contributes nothing — `create` and `viewAny` are
     * class-level abilities by design.
     *
     * The first ability that names one wins. Where abilities disagree the
     * disagreement is itself unusual, and picking the first keeps the
     * result deterministic rather than depending on a tally.
     */
    private function fromAbilities(PolicyData $policy): ?string
    {
        foreach ($policy->abilities as $ability) {
            $model = $this->secondParameterType($ability);

            if ($model !== null) {
                return $model;
            }
        }

        return null;
    }

    private function secondParameterType(MethodShape $ability): ?string
    {
        if (count($ability->parameters) < 2) {
            return null;
        }

        $type = $ability->parameters[1]->type;

        if ($type === null) {
            return null;
        }

        $type = ltrim($type, '?');

        return $type === '' || TypeRenderer::isBuiltin($type) ? null : $type;
    }

    /**
     * `OrderPolicy` => the model class named `Order`, if one was scanned.
     *
     * Matched on the short name against the models the scanner
     * classified, so the pairing holds whatever namespace the application
     * keeps its models in, and yields nothing when no such model exists.
     */
    private function fromConvention(PolicyData $policy): ?string
    {
        if (!str_ends_with($policy->name, 'Policy')) {
            return null;
        }

        $short = substr($policy->name, 0, -strlen('Policy'));

        if ($short === '') {
            return null;
        }

        return $this->models[$short] ?? null;
    }
}
