<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\DTOs\AbilityCheck;
use CodeAtlas\Analyzers\Policies\DTOs\GateData;
use CodeAtlas\Analyzers\Policies\DTOs\PolicyData;
use CodeAtlas\Analyzers\Policies\Enums\CheckStyle;
use CodeAtlas\Analyzers\Policies\Enums\ModelSource;
use CodeAtlas\Analyzers\Policies\Extraction\PolicyExtractor;
use CodeAtlas\Core\Parser\PhpParser;

function policyWith(array $abilities, array $checks = []): PolicyData
{
    $methods = implode("\n", array_map(
        static fn(string $a): string => "public function {$a}(\\App\\Models\\User \$u): bool { return true; }",
        $abilities,
    ));

    $code = "<?php\nnamespace App\\Policies;\nclass OrderPolicy\n{\n{$methods}\n}\n";
    $policy = (new PolicyExtractor((new PhpParser())->parseString($code)))->extractAll()[0];

    return $policy->with('App\Models\Order', ModelSource::Registered, true, $checks);
}

function check(string $ability, CheckStyle $style = CheckStyle::Authorize, string $class = 'App\Http\Controllers\OrderController'): AbilityCheck
{
    return new AbilityCheck($class, 'show', $ability, $style, 'App\Models\Order', 10);
}

describe('PolicyData findings', function (): void {
    it('names abilities that are checked but not declared', function (): void {
        $policy = policyWith(['view', 'update'], [check('view'), check('archive')]);

        expect($policy->unimplementedAbilities())->toBe(['archive']);
        expect($policy->declares('view'))->toBeTrue();
        expect($policy->declares('archive'))->toBeFalse();
    });

    it('names abilities that are declared but never checked', function (): void {
        $policy = policyWith(['view', 'update', 'delete'], [check('view')]);

        expect($policy->uncheckedAbilities())->toBe(['update', 'delete']);
    });

    it('claims no unchecked abilities for a policy nothing checks at all', function (): void {
        // Vacuous otherwise: every ability would be listed, burying the
        // one finding that matters, which is that the policy is dead.
        $policy = policyWith(['view', 'update'], []);

        expect($policy->uncheckedAbilities())->toBe([]);
        expect($policy->checked())->toBeFalse();
    });

    it('reports a policy reached only by boolean checks as advisory', function (): void {
        $policy = policyWith(['view'], [
            check('view', CheckStyle::GateAllows),
            check('view', CheckStyle::Can),
        ]);

        expect($policy->advisoryOnly())->toBeTrue();
    });

    it('is not advisory when any check enforces', function (): void {
        $policy = policyWith(['view'], [
            check('view', CheckStyle::GateAllows),
            check('view', CheckStyle::Authorize),
        ]);

        expect($policy->advisoryOnly())->toBeFalse();
    });

    it('is not advisory when nothing checks it', function (): void {
        // With no checks, "every check is advisory" is vacuously true,
        // which would report a dead policy as a softly-checked one.
        expect(policyWith(['view'], [])->advisoryOnly())->toBeFalse();
    });

    it('lists each checking class once, in first-seen order', function (): void {
        $policy = policyWith(['view'], [
            check('view', CheckStyle::Authorize, 'App\Http\Controllers\OrderController'),
            check('update', CheckStyle::Authorize, 'App\Http\Controllers\OrderController'),
            check('view', CheckStyle::Authorize, 'App\Services\OrderService'),
        ]);

        expect($policy->checkedBy())->toBe([
            'App\Http\Controllers\OrderController',
            'App\Services\OrderService',
        ]);
    });

    it('exports every field the Policies schema names', function (): void {
        $array = policyWith(['view'], [check('view')])->toArray();

        expect($array)->toHaveKeys([
            'id', 'fqcn', 'name', 'namespace', 'model', 'model_source', 'registered',
            'abilities', 'before_hook', 'after_hook', 'checked_by',
            'unimplemented_abilities', 'unchecked_abilities',
            'checks', 'parent', 'interfaces', 'traits', 'abstract', 'line_start', 'line_end',
        ]);
        expect($array['id'])->toBe('policy::App\Policies\OrderPolicy');
        expect($array['model_source'])->toBe('registered');
    });
});

describe('GateData', function (): void {
    it('builds its node ID from the ability name', function (): void {
        $gate = new GateData('view-reports', 'App\Providers\AuthServiceProvider', null, true, 20);

        expect($gate->id())->toBe('gate::view-reports');
        expect($gate->checked())->toBeFalse();
    });

    it('attaches checks and lists each checking class once', function (): void {
        $gate = (new GateData('view-reports', null, null, true, 20))->with([
            check('view-reports', CheckStyle::GateAllows, 'App\Services\AdminService'),
            check('view-reports', CheckStyle::Can, 'App\Services\AdminService'),
        ]);

        expect($gate->checked())->toBeTrue();
        expect($gate->checkedBy())->toBe(['App\Services\AdminService']);
    });

    it('exports every field the gates schema names', function (): void {
        $array = (new GateData('view-reports', 'App\Providers\AuthServiceProvider', 'App\Policies\ReportPolicy::view', false, 20))->toArray();

        expect($array)->toHaveKeys(['id', 'ability', 'defined_in', 'handler', 'closure', 'checked_by', 'checks', 'line']);
        expect($array['handler'])->toBe('App\Policies\ReportPolicy::view');
        expect($array['closure'])->toBeFalse();
    });
});

describe('AbilityCheck', function (): void {
    it('carries whether the check stops the request', function (): void {
        expect(check('view', CheckStyle::Authorize)->toArray()['enforces'])->toBeTrue();
        expect(check('view', CheckStyle::GateAllows)->toArray()['enforces'])->toBeFalse();
    });
});
