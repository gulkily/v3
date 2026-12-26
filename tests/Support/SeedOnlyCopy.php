<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Security\GpgHomeCleaner;
use ForumRewrite\Support\LocalRepositoryBootstrap;

/**
 * A local copy exactly as `./v3 start` makes it from resources/local_seed, with an Application over
 * it and a helper that links a fresh signing key the way a browser's first action does.
 */
final class SeedOnlyCopy
{
    public readonly string $projectRoot;
    public readonly string $repositoryRoot;
    public readonly string $databasePath;
    public readonly string $artifactRoot;
    public readonly Application $application;

    public function __construct()
    {
        $this->projectRoot = dirname(__DIR__, 2);
        $base = sys_get_temp_dir() . '/seed-only-copy-' . bin2hex(random_bytes(6));
        $this->repositoryRoot = $base . '/repository';
        $this->databasePath = $base . '/post_index.sqlite3';
        $this->artifactRoot = $base . '/public';
        mkdir($this->artifactRoot, 0777, true);
        LocalRepositoryBootstrap::initializeLocalRepository($this->projectRoot, $this->repositoryRoot);
        self::run($this->repositoryRoot, 'git config user.name "Seed Only Copy" && git config user.email "seed-only@example.invalid"');
        $this->application = new Application($this->projectRoot, $this->repositoryRoot, $this->databasePath, $this->artifactRoot);
        $this->render('GET', '/threads/');
    }

    /** Links a new ed25519 key to this copy and returns its identity id. */
    public function linkNewKey(string $username): string
    {
        $home = sys_get_temp_dir() . '/seed-only-copy-gpg-' . bin2hex(random_bytes(6));
        mkdir($home, 0700, true);
        $dir = escapeshellarg($home);
        self::run($home, 'gpg --batch --no-tty --pinentry-mode loopback --passphrase "" --homedir ' . $dir . ' --quick-generate-key ' . escapeshellarg($username) . ' ed25519 sign 0');
        $publicKey = trim(self::run($home, 'gpg --batch --no-tty --homedir ' . $dir . ' --armor --export')) . "\n";
        GpgHomeCleaner::dispose($home);
        $_POST = ['public_key' => $publicKey];
        $response = $this->render('POST', '/api/link_identity');
        $_POST = [];
        foreach (explode("\n", $response) as $line) {
            if (str_starts_with($line, 'identity_id=')) {
                return substr($line, strlen('identity_id='));
            }
        }
        $decoded = json_decode($response, true);
        if (is_array($decoded) && isset($decoded['identity_id'])) {
            return (string) $decoded['identity_id'];
        }
        throw new RuntimeException('link_identity gave no identity_id: ' . substr($response, 0, 300));
    }

    public function readModel(): PDO
    {
        return new PDO('sqlite:' . $this->databasePath);
    }

    public function render(string $method, string $path): string
    {
        ob_start();
        try {
            $this->application->handle($method, $path);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private static function run(string $workdir, string $command): string
    {
        $output = [];
        $exitCode = 0;
        exec('cd ' . escapeshellarg($workdir) . ' && ' . $command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Command failed: ' . $command . "\n" . implode("\n", $output));
        }

        return implode("\n", $output);
    }
}
