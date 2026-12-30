<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Policies;

use CodeAtlas\Contracts\ContainerInterface;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\PluginInterface;

/**
 * Registers the policy analyzer into the CodeAtlas container.
 */
final class PolicyAnalyzerPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(PolicyAnalyzer::class, static function (ContainerInterface $c): PolicyAnalyzer {
            return new PolicyAnalyzer($c->make(ParserInterface::class));
        });
    }
}
