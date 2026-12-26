<?php

declare(strict_types=1);

// Run with ./v3 toys add <address> or ./v3 toys remove <name>; all scripts: scripts/README.md.
// Installs, updates or removes a toy pack. Exit status: 0 done, 1 failed with nothing changed,
// 2 usage. See docs/reference/toy_pack.md.

require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\Support\DeploymentSettings;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\ToyInstaller;

[$command, $target] = [$argv[1] ?? '', trim($argv[2] ?? '')];
if (!in_array($command, ['add', 'remove'], true) || $target === '' || $target[0] === '-' || count($argv) !== 3) {
    fwrite(STDERR, "Usage:\n  ./v3 toys add <Git address>   (again to update)\n  ./v3 toys remove <pack name>\n");
    exit(2);
}

$projectRoot = dirname(__DIR__);
$installer = new ToyInstaller(ActiveToyPacks::installFolder());
try {
    if ($command === 'remove') {
        $installer->remove($target);
        fwrite(STDOUT, "Removed {$target}.\n");
    } else {
        ['pack' => $pack, 'result' => $result] = $installer->add($target);
        $names = implode(', ', array_column($pack->toys(), 'name'));
        fwrite(STDOUT, ['added' => 'Added', 'updated' => 'Updated', 'unchanged' => 'Already up to date:'][$result] . " {$names}\n");
        foreach ($pack->toys() as $toy) {
            $hosts = $pack->externalHosts($toy['slug']);
            if ($hosts !== []) fwrite(STDOUT, "{$toy['name']} loads from " . implode(', ', $hosts) . " (not offline)\n");
        }
    }
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

$failed = false;
if ($command === 'add') {
    $publishError = ActiveToyPacks::publishError($projectRoot . '/public');
    if ($publishError !== null) {
        fwrite(STDERR, $publishError . "\n");
        $failed = true;
    }
    $repositoryRoot = DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: $projectRoot . '/state/local_repository';
    fwrite(STDOUT, FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled(FeatureFlagRegistry::TOYS_ENABLED)
        ? "Play: /toys/\n" : "Toys is turned off on this site. Turn it on in Tools, Feature flags.\n");
}

// Saved pages were made with or without the Toys link; they are made again as they are visited.
try {
    $static = DeploymentSettings::value('FORUM_STATIC_HTML_ROOT')
        ?: \ForumRewrite\PresentationPathResolver::staticHtmlRoot($projectRoot, \ForumRewrite\SiteProfileRegistry::active());
    if (is_dir($static)) (new \ForumRewrite\Write\StaticArtifactInvalidator($static))->invalidateAllGeneratedPresentation(false);
} catch (Throwable $error) {
    fwrite(STDERR, "Saved pages could not be refreshed, so some may show the old navigation until ./v3 build-static --shared-only.\n{$error->getMessage()}\n");
    $failed = true;
}
exit($failed ? 1 : 0);
