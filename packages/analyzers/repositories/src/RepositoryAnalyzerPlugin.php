<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Repositories;

use CodeAtlas\Contracts\ContainerInterface;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\PluginInterface;

/**
 * Registers the repository analyzer into the CodeAtlas container.
 */
final class RepositoryAnalyzerPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(RepositoryAnalyzer::class, static function (ContainerInterface $c): RepositoryAnalyzer {
            return new RepositoryAnalyzer($c->make(ParserInterface::class));
        });
    }
}
