<?php

declare(strict_types=1);

use CodeAtlas\Analyzers\Policies\DTOs\PolicyData;
use CodeAtlas\Analyzers\Policies\Enums\ModelSource;
use CodeAtlas\Analyzers\Policies\Extraction\ModelInference;
use CodeAtlas\Analyzers\Policies\Extraction\PolicyExtractor;
use CodeAtlas\Core\Parser\PhpParser;

function policyNamed(string $name, string $body = ''): PolicyData
{
    $code = "<?php\nnamespace App\\Policies;\nuse App\\Models\\User;\nclass {$name}\n{\n{$body}\n}\n";

    return (new PolicyExtractor((new PhpParser())->parseString($code)))->extractAll()[0];
}

describe('ModelInference', function (): void {
    it('prefers a registration over everything else', function (): void {
        $policy = policyNamed('OrderPolicy', 'public function view(User $u, \App\Models\Legacy $l): bool { return true; }');

        $inference = new ModelInference(
            registered: ['App\Models\Order' => 'App\Policies\OrderPolicy'],
            attributed: [],
            models: ['Order' => 'App\Models\Order'],
        );

        expect($inference->for($policy))->toBe(['App\Models\Order', ModelSource::Registered]);
        expect($inference->isRegistered($policy))->toBeTrue();
    });

    it('takes an attribute pairing when nothing registers the policy', function (): void {
        $policy = policyNamed('InvoicePolicy');

        $inference = new ModelInference(
            registered: [],
            attributed: ['App\Models\Invoice' => 'App\Policies\InvoicePolicy'],
            models: [],
        );

        expect($inference->for($policy))->toBe(['App\Models\Invoice', ModelSource::Attribute]);
        expect($inference->isRegistered($policy))->toBeTrue();
    });

    it("reads the model from an ability's second parameter", function (): void {
        $policy = policyNamed('CommentPolicy', 'public function view(User $u, \App\Models\Comment $c): bool { return true; }');

        $inference = new ModelInference([], [], []);

        expect($inference->for($policy))->toBe(['App\Models\Comment', ModelSource::TypeHint]);
        expect($inference->isRegistered($policy))->toBeFalse();
    });

    it('skips a class-level ability that takes only the user', function (): void {
        $policy = policyNamed(
            'TagPolicy',
            "public function viewAny(User \$u): bool { return true; }\n"
            . 'public function view(User $u, \App\Models\Tag $t): bool { return true; }',
        );

        expect($inference = (new ModelInference([], [], []))->for($policy))
            ->toBe(['App\Models\Tag', ModelSource::TypeHint]);
    });

    it('falls back to the naming convention, resolved against the models that exist', function (): void {
        $policy = policyNamed('TagPolicy', 'public function viewAny(User $u): bool { return true; }');

        $inference = new ModelInference([], [], ['Tag' => 'App\Models\Tag']);

        expect($inference->for($policy))->toBe(['App\Models\Tag', ModelSource::Convention]);
    });

    it('reports no model when the convention names nothing that was scanned', function (): void {
        $policy = policyNamed('ReportPolicy', 'public function view(User $u): bool { return true; }');

        $inference = new ModelInference([], [], ['Order' => 'App\Models\Order']);

        expect($inference->for($policy))->toBe([null, null]);
    });

    it('honours a model namespace that is not App\Models', function (): void {
        $policy = policyNamed('OrderPolicy', 'public function viewAny(User $u): bool { return true; }');

        $inference = new ModelInference([], [], ['Order' => 'App\Order']);

        expect($inference->for($policy))->toBe(['App\Order', ModelSource::Convention]);
    });

    it('reports no model for a class whose name does not end in Policy', function (): void {
        $policy = policyNamed('Authorization', 'public function view(User $u): bool { return true; }');

        $inference = new ModelInference([], [], ['Authorization' => 'App\Models\Authorization']);

        expect($inference->for($policy))->toBe([null, null]);
    });

    it('marks only the convention as a guess', function (): void {
        expect(ModelSource::Registered->isDeclared())->toBeTrue();
        expect(ModelSource::Attribute->isDeclared())->toBeTrue();
        expect(ModelSource::TypeHint->isDeclared())->toBeTrue();
        expect(ModelSource::Convention->isDeclared())->toBeFalse();
    });

    it('orders the four routes by confidence', function (): void {
        expect(ModelSource::byConfidence())->toBe([
            ModelSource::Registered,
            ModelSource::Attribute,
            ModelSource::TypeHint,
            ModelSource::Convention,
        ]);
    });
});
