<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Models;

use CodeAtlas\Contracts\ContainerInterface;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\PluginInterface;

/**
 * Registers the model analyzer into the CodeAtlas container.
 */
final class ModelAnalyzerPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(ModelAnalyzer::class, static function (ContainerInterface $c): ModelAnalyzer {
            return new ModelAnalyzer($c->make(ParserInterface::class));
        });
    }
}
