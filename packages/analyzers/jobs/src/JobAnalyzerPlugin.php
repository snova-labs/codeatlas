<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs;

use CodeAtlas\Contracts\ContainerInterface;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\PluginInterface;

/**
 * Registers the job analyzer into the CodeAtlas container.
 */
final class JobAnalyzerPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(JobAnalyzer::class, static function (ContainerInterface $c): JobAnalyzer {
            return new JobAnalyzer($c->make(ParserInterface::class));
        });
    }
}
