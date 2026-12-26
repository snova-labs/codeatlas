<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Events;

use CodeAtlas\Contracts\ContainerInterface;
use CodeAtlas\Contracts\ParserInterface;
use CodeAtlas\Contracts\PluginInterface;

/**
 * Registers the event analyzer into the CodeAtlas container.
 */
final class EventAnalyzerPlugin implements PluginInterface
{
    public function register(ContainerInterface $container): void
    {
        $container->singleton(EventAnalyzer::class, static function (ContainerInterface $c): EventAnalyzer {
            return new EventAnalyzer($c->make(ParserInterface::class));
        });
    }
}
