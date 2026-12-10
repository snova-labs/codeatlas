<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Services;

use CodeAtlas\Contracts\ContainerInterface;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\PluginInterface;

/**
 * Registers the service analyzer into the CodeAtlas container.
 */
final class ServiceAnalyzerPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(ServiceAnalyzer::class, static function (ContainerInterface $c): ServiceAnalyzer {
            return new ServiceAnalyzer($c->make(ParserInterface::class));
        });
    }
}
