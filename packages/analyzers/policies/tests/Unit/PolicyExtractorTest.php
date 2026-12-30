<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\Extraction\PolicyExtractor;
use CodeAtlas\Core\Parser\PhpParser;

function policyFrom(string $code): array
{
    $parsed = (new PhpParser())->parseString($code);

    return (new PolicyExtractor($parsed))->extractAll();
}

describe('PolicyExtractor', function (): void {
    it('reads a policy class and its abilities', function (): void {
        $policies = policyFrom(<<<'PHP'
            <?php
            namespace App\Policies;
            use App\Models\Order;
            use App\Models\User;
            class OrderPolicy
            {
                public function view(User $user, Order $order): bool { return true; }
                public function update(User $user, Order $order): bool { return true; }
            }
            PHP);

        expect($policies)->toHaveCount(1);
        expect($policies[0]->fqcn)->toBe('App\Policies\OrderPolicy');
        expect($policies[0]->name)->toBe('OrderPolicy');
        expect($policies[0]->namespace)->toBe('App\Policies');
        expect($policies[0]->abilityNames())->toBe(['view', 'update']);
    });

    it('records before and after as hooks rather than abilities', function (): void {
        $policies = policyFrom(<<<'PHP'
            <?php
            namespace App\Policies;
            use App\Models\User;
            class OrderPolicy
            {
                public function before(User $user, string $ability): ?bool { return null; }
                public function after(User $user, string $ability): ?bool { return null; }
                public function view(User $user): bool { return true; }
            }
            PHP);

        expect($policies[0]->beforeHook)->toBeTrue();
        expect($policies[0]->afterHook)->toBeTrue();
        expect($policies[0]->abilityNames())->toBe(['view'])
            ->and($policies[0]->abilityNames())->not->toContain('before');
    });

    it('reports no hooks when the policy declares neither', function (): void {
        $policies = policyFrom(<<<'PHP'
            <?php
            namespace App\Policies;
            use App\Models\User;
            class TagPolicy
            {
                public function viewAny(User $user): bool { return true; }
            }
            PHP);

        expect($policies[0]->beforeHook)->toBeFalse();
        expect($policies[0]->afterHook)->toBeFalse();
    });

    it('ignores non-public and static methods, which Laravel never calls as abilities', function (): void {
        $policies = policyFrom(<<<'PHP'
            <?php
            namespace App\Policies;
            use App\Models\User;
            class OrderPolicy
            {
                public function view(User $user): bool { return $this->tenant($user); }
                protected function tenant(User $user): bool { return true; }
                private function secret(User $user): bool { return true; }
                public static function make(): self { return new self(); }
            }
            PHP);

        expect($policies[0]->abilityNames())->toBe(['view']);
    });

    it('records the class shape a reader needs to judge an inherited ability', function (): void {
        $policies = policyFrom(<<<'PHP'
            <?php
            namespace App\Policies;
            use Illuminate\Auth\Access\HandlesAuthorization;
            abstract class BasePolicy extends Ancestor implements Guard
            {
                use HandlesAuthorization;
            }
            PHP);

        expect($policies[0]->abstract)->toBeTrue();
        expect($policies[0]->parent)->toBe('App\Policies\Ancestor');
        expect($policies[0]->interfaces)->toBe(['App\Policies\Guard']);
        expect($policies[0]->traits)->toBe(['Illuminate\Auth\Access\HandlesAuthorization']);
    });

    it('starts a policy with no model and no registration, which only the analyzer can settle', function (): void {
        $policies = policyFrom(<<<'PHP'
            <?php
            namespace App\Policies;
            class OrderPolicy { public function view(): bool { return true; } }
            PHP);

        expect($policies[0]->model)->toBeNull();
        expect($policies[0]->modelSource)->toBeNull();
        expect($policies[0]->registered)->toBeFalse();
        expect($policies[0]->checks)->toBe([]);
    });
});
