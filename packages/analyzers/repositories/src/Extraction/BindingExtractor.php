<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories\Extraction;

use CodeAtlas\Core\Ast\ClassPairExtractor;
use CodeAtlas\Core\Parser\ParsedFile;

/**
 * Extracts interface => implementation bindings from a service provider:
 *
 *   $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
 *
 * Repositories are the layer services are supposed to depend on by
 * contract rather than by class, so the bound interface is often the
 * only name the rest of the application uses. It supplies the
 * `interface` field of the Repositories result schema.
 *
 * The AST work lives in CodeAtlas\Core\Ast\ClassPairExtractor. What
 * belongs to this analyzer is the list below: which method names count
 * as a container registration is a Laravel convention, and core holds no
 * framework knowledge.
 *
 * The service analyzer names the same methods for the same reason.
 * Deliberately not shared — rule 2 forbids one analyzer importing
 * another, and the shared part is the AST reading, which core now holds.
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
