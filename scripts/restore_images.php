<?php

declare(strict_types=1);

// Run with ./v3 images; all scripts: scripts/README.md.
require dirname(__DIR__) . '/autoload.php';

$args = array_slice($argv, 1);
if ($args === [] || in_array('--help', $args, true)) {
    fwrite(STDOUT, "Usage: ./v3 images check [repository_root] [--image-root=/private/images]\n       ./v3 images verify|restore <images.zip> <repository_root> <database_path> [--image-root=/private/images]\nCheck is read-only: it lists every image that posts reference but the store cannot serve, with the posts, and exits 1 if there are any. ZIP and legacy TAR archives are supported. Verify checks a complete matching pair. Restore installs into a fresh private directory, or verifies an identical existing store. Rebuild the read model afterward.\n");
    exit($args === [] ? 1 : 0);
}
try {
    $mode = array_shift($args);
    $root = null; $positional = [];
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--image-root=')) { $root = substr($arg, 13); }
        elseif (str_starts_with($arg, '--')) { throw new RuntimeException('Unknown option: ' . $arg); }
        else { $positional[] = $arg; }
    }
    if ($mode === 'check') {
        if (count($positional) > 1) { throw new RuntimeException('Expected at most a repository path. Use --help.'); }
        $repository = $positional[0] ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: \ForumRewrite\Support\LocalRepositoryBootstrap::defaultRepositoryRoot(dirname(__DIR__)));
        $repository = realpath($repository) ?: throw new RuntimeException('Repository does not exist.');
        $store = new \ForumRewrite\Images\ImageStore($repository, $root);
        $problems = \ForumRewrite\Images\ImageBackup::problems($repository, $store);
        foreach ($problems as $problem) {
            fwrite(STDOUT, $problem['kind'] . ' ' . $problem['object'] . "\n");
            foreach ($problem['posts'] as $post) { fwrite(STDOUT, '  ' . $post . "\n"); }
        }
        fwrite(STDOUT, $problems === [] ? "All referenced images are present and valid.\n"
            : count($problems) . ' image(s) cannot be served. Restore the exact files from a verified image backup, or delete the posts with ./v3 delete-record or delete-thread.' . "\n");
        exit($problems === [] ? 0 : 1);
    }
    if (!in_array($mode, ['verify', 'restore'], true) || count($positional) !== 3) { throw new RuntimeException('Expected check, or verify|restore with image archive, repository, and database paths. Use --help.'); }
    [$archive, $repository, $database] = $positional;
    $repository = realpath($repository) ?: throw new RuntimeException('Repository does not exist.');
    $result = (new \ForumRewrite\Images\ImageRestore())->run($archive, $repository, $database, $root, $mode === 'verify');
    fwrite(STDOUT, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Image ' . ($mode ?? 'recovery') . ' failed: ' . $error->getMessage() . "\n");
    exit(1);
}
