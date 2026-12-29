<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withSkip([
        // Vendor-published Octane stub — leave its imports as shipped.
        __DIR__.'/config/octane.php',
    ])
    ->withPhpSets()
    ->withComposerBased(laravel: true)
    ->withImportNames(removeUnusedImports: true);
