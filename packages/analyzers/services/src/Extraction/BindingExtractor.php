<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Services\Extraction;

use CodeAtlas\Core\Ast\ClassPairExtractor;
use CodeAtlas\Core\Parser\ParsedFile;

/**
 * Extracts interface => implementation bindings from a service provider:
 *
 *   $this->app->bind(UserServiceInterface::class, UserService::class);
 *   $this->app->singleton(PaymentGateway::class, StripeGateway::class);
 *   $this->app->scoped(TenantContext::class, fn () => new TenantContext());
 *
 * This is the second half of service detection. The app/Services/
 * convention finds services by where they live; bindings find them by
 * how they are resolved, which catches services that live elsewhere and
 * supplies the `interface` field of the Services result schema.
 *
 * The AST work lives in CodeAtlas\Core\Ast\ClassPairExtractor. What
 * belongs to this analyzer is the list below: which method names count
 * as a container registration is a Laravel convention, and core holds no
 * framework knowledge.
 */
final class BindingExtractor
{
    /**
     * Container methods that register an abstract => concrete binding.
     */
    private const BINDING_METHODS = ['bind', 'singleton', 'scoped', 'bindIf', 'singletonIf', 'instance'];

    public function __construct(private readonly ParsedFile $file) {}

    /**
     * Abstract (interface) FQCN => concrete implementation FQCN.
     *
     * @return array<string, string>
     */
    public function extract(): array
    {
        return (new ClassPairExtractor($this->file))->extract(self::BINDING_METHODS);
    }
}
