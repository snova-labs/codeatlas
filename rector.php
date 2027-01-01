<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php83\Rector\ClassMethod\AddOverrideAttributeToOverriddenMethodsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictNativeCallRector;

return RectorConfig::configure()
    // Every package with a composer.json, taken from the same manifest the
    // split workflow reads, so a new package cannot be added to one and
    // forgotten in the other. PackageRegistrationTest asserts they agree.
    ->withPaths(array_map(
        static fn(string $path): string => __DIR__ . '/' . $path . '/src',
        array_keys((array) json_decode(
            (string) file_get_contents(__DIR__ . '/.github/split-packages.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        )),
    ))
    ->withPhpSets(php83: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        earlyReturn: true,
    )
    ->withRules([
        AddOverrideAttributeToOverriddenMethodsRector::class,
        ReturnTypeFromStrictNativeCallRector::class,
    ])
    ->withImportNames(importShortClasses: false);
