<?php

declare(strict_types=1);

// Run with ./v3 render-definitions; all scripts: scripts/README.md.

/**
 * ./v3 render-definitions [--check]
 *
 * Compiles templates/definitions/*.html into the PHP partials and the browser's JavaScript
 * (render_definitions cycle). With --check, writes nothing and exits 1 when a compiled file is stale.
 */

require __DIR__ . '/../autoload.php';

use ForumRewrite\View\RenderDefinitions\DefinitionError;
use ForumRewrite\View\RenderDefinitions\RenderDefinitionCompiler;

$arguments = array_slice($argv, 1);
$check = in_array('--check', $arguments, true);
if (array_diff($arguments, ['--check']) !== []) {
    fwrite(STDERR, "Usage: ./v3 render-definitions [--check]\n");
    exit(2);
}

$compiler = new RenderDefinitionCompiler(dirname(__DIR__));
try {
    if ($check) {
        $stale = $compiler->stale();
        foreach ($stale as $path) {
            fwrite(STDERR, "stale: {$path} (run ./v3 render-definitions)\n");
        }
        exit($stale === [] ? 0 : 1);
    }
    foreach ($compiler->write() as $path) {
        echo "wrote {$path}\n";
    }
} catch (DefinitionError $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
