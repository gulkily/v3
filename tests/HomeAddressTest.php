<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

/** /home/ is the home page's word address: the same page as /, whichever home page a site chose. */
final class HomeAddressTest
{
    public function testHomeIsTheSamePageAsTheBareAddressOnEveryKindOfSite(): void
    {
        // Each site's own mark, so two equal error pages cannot pass.
        foreach (['plain' => 'thread-', 'zenmemes' => 'class="stack discoveries"', 'mitrapclub' => 'gallery', 'qdb' => 'qdb'] as $site => $mark) {
            $this->withSite($site, function (Application $application) use ($site, $mark): void {
                $bare = $this->render($application, '/');
                assertStringContains($mark, $this->withoutCss($bare), $site);
                assertSame($bare, $this->render($application, '/home/'), $site . ' /home/');
                assertSame($bare, $this->render($application, '/home'), $site . ' /home');
            });
        }
    }

    public function testViewsAndTheFeedWorkAtHome(): void
    {
        $this->withSite('zenmemes', function (Application $application): void {
            foreach (['?view=all', '?sort=newest', '?format=rss'] as $query) {
                $bare = $this->render($application, '/' . $query);
                assertStringContains($query === '?format=rss' ? '<feed' : 'href="/threads/root-001"', $bare, $query);
                assertSame($bare, $this->render($application, '/home/' . $query), $query);
            }
        });
    }

    public function testAMembersOnlySiteProtectsHomeAsItProtectsTheBareAddress(): void
    {
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        try {
            $this->withSite('plain', function (Application $application): void {
                $bare = $this->render($application, '/');
                assertStringContains('data-private-site-auth-state', $bare);
                assertStringNotContains('href="/threads/root-001"', $bare);
                $home = $this->render($application, '/home/');
                assertStringContains('data-auth-return-to="/home/"', $home, 'Signing in returns to the address asked for.');
                assertStringNotContains('href="/threads/root-001"', $home);
            });
        } finally {
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
        }
    }

    private function withSite(string $site, callable $test): void
    {
        $base = sys_get_temp_dir() . '/v3-home-address-' . bin2hex(random_bytes(6));
        mkdir($base . '/repo', 0777, true);
        $discovery = "Post-ID: discovery-one\nCreated-At: " . gmdate('Y-m-d\TH:i:s\Z', time() - 3600)
            . "\nBoard-Tags: discovery\nSubject: A discovery\n\nProof: it ran.\n";
        $commands = 'cp -R ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1/.') . ' ' . escapeshellarg($base . '/repo')
            . ' && printf %s ' . escapeshellarg($discovery) . ' > ' . escapeshellarg($base . '/repo/records/posts/discovery-one.txt')
            . ' && cd ' . escapeshellarg($base . '/repo')
            . ' && git init -q && git -c user.name=Test -c user.email=test@example.invalid add .'
            . ' && git -c user.name=Test -c user.email=test@example.invalid commit -q -m start';
        exec($commands . ' 2>&1', $output, $code);
        assertSame(0, $code, implode("\n", $output));
        putenv('FORUM_SITE_ID=' . $site);
        putenv('FORUM_DISCOVERIES_HOME_ENABLED=1');
        try {
            $application = new Application(dirname(__DIR__), $base . '/repo', $base . '/db.sqlite3');
            $this->render($application, '/threads/');
            // An approved member's signed discovery, as DiscoveriesHomeTest models it.
            $pdo = new PDO('sqlite:' . $base . '/db.sqlite3');
            $pdo->exec("INSERT INTO profiles (identity_id,profile_slug,username,username_token,fallback_label,signer_fingerprint,bootstrap_post_id,bootstrap_thread_id,public_key,is_approved,was_approved) VALUES ('id-finder','finder','finder','finder','finder','fp','b','b','k',1,1)");
            $pdo->exec("UPDATE posts SET author_identity_id = 'id-finder', attribution_counted = 1 WHERE post_id = 'discovery-one'");
            $pdo = null;
            $test($application);
        } finally {
            putenv('FORUM_SITE_ID');
            putenv('FORUM_DISCOVERIES_HOME_ENABLED');
            exec('rm -rf ' . escapeshellarg($base));
        }
    }

    private function withoutCss(string $html): string
    {
        return (string) preg_replace('/<style.*?<\/style>/s', '', $html);
    }

    private function render(Application $application, string $address): string
    {
        $_GET = [];
        parse_str((string) parse_url($address, PHP_URL_QUERY), $_GET);
        ob_start();
        $application->handle('GET', $address);

        return (string) ob_get_clean();
    }
}
