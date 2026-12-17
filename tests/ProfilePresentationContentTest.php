<?php

declare(strict_types=1);

use ForumRewrite\PresentationSlotRegistry;
use ForumRewrite\ProfilePresentationContent;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Application;

require __DIR__ . '/../autoload.php';

final class ProfilePresentationContentTest
{
    public function testKnownProfileSlotsSelectBoundedContent(): void
    {
        $profiles = SiteProfileRegistry::all();

        $zenmemes = ProfilePresentationContent::about($profiles['zenmemes']);
        $chouse = ProfilePresentationContent::about($profiles['chouse']);
        $qdb = ProfilePresentationContent::about($profiles['qdb']);

        assertSame('About zenmemes', $zenmemes['title']);
        assertSame([], $zenmemes['hackableParagraphs']);
        assertSame('About chouse', $chouse['title']);
        assertSame('Hackable by design', $chouse['hackableHeading']);
        assertSame(2, count($chouse['hackableParagraphs']));
        assertSame('About qdb', $qdb['title']);
        assertSame([], $qdb['hackableParagraphs']);
        $rapClub = ProfilePresentationContent::about($profiles['mitrapclub']);
        assertSame('short', $rapClub['variant']);
        assertSame(['Public records and API', 'Download a backup', 'Contribute', 'Connect an agent'], array_column($rapClub['advancedLinks'], 'label'));
        assertSame('full', $zenmemes['variant']);
        assertSame(false, isset($zenmemes['advancedLinks']));
        // From resources/about/mitrapclub.txt.
        assertSame([
            'We write, cypher and put on shows. Everyone is welcome, from MIT or not, whether you have never rapped or you have a full set.',
            '<strong>Cyphers:</strong> Fridays at 6 pm. Join our Facebook Messenger chat for the location.',
            '<strong>Contact:</strong> <a href="mailto:rap_club_exec@mit.edu">rap_club_exec@mit.edu</a>',
        ], $rapClub['shortParagraphs']);
        assertSame(['YouTube', 'Instagram', 'Facebook'], array_column($rapClub['socialLinks'], 'label'));
        assertSame('https://www.facebook.com/photo/?fbid=1560725412089676&set=a.290414092454154', $rapClub['socialLinks'][2]['url']);
        assertSame('Meme Oven Is Busy', ProfilePresentationContent::busy($profiles['zenmemes'])['heading']);
        assertSame('Temporarily Busy', ProfilePresentationContent::busy($profiles['chouse'])['heading']);
        assertSame('qdb Platform Docs', ProfilePresentationContent::platformDocs($profiles['qdb'])['heading']);
    }

    public function testInvalidContentSlotsUseTheRegisteredEditorialFallback(): void
    {
        $profile = SiteProfileRegistry::all()['chouse'];
        $profile['presentationSlots']['editorial'] = 'untrusted-content.php';

        assertSame('plain', PresentationSlotRegistry::resolve($profile, 'editorial'));
        assertSame('Temporarily Busy', ProfilePresentationContent::busy($profile)['heading']);
        assertSame('chouse public architecture', ProfilePresentationContent::platformDocs($profile)['architectureTitle']);
    }

    public function testAboutAndPlatformDocumentPagesRenderTheActiveProfileContent(): void
    {
        foreach (SiteProfileRegistry::all() as $profileId => $profile) {
            putenv('FORUM_SITE_ID=' . $profileId);
            try {
                $about = $this->render('/about/');
                $docs = $this->render('/docs/');

                assertStringContains('<h1 class="visually-hidden">About ' . $profile['displayName'] . '</h1>', $about);
                assertStringContains('<h1>' . $profile['displayName'] . ' Platform Docs</h1>', $docs);
                assertStringContains('<ol class="docs-flow" aria-label="' . htmlspecialchars($profile['displayName'], ENT_QUOTES) . ' public architecture">', $docs);
                assertSame($profileId === 'chouse', str_contains($about, 'Hackable by design'));
                $short = in_array($profileId, ['plain', 'mitrapclub', 'jetlag'], true);
                // Every site lists its source code under Find us (FORUM_SOURCE_REPOSITORY_URL's default here), after its own links.
                assertStringContains('data-about-section="social-links"', $about);
                assertStringContains('<li><a href="https://github.com/gulkily/v3">Source code</a></li>', $about);
                assertSame($profileId === 'plain', str_contains($about, 'This is a discussion board.'));
                assertSame(true, str_contains($about, 'data-about-section="intro"'));
                assertSame(!$short, str_contains($about, 'data-about-section="graph"'));
                assertSame($profileId === 'mitrapclub', str_contains($about, 'href="mailto:rap_club_exec@mit.edu"'));
                assertSame($profileId === 'jetlag', str_contains($about, 'href="https://jetlagfestival.com/"'));
            } finally {
                putenv('FORUM_SITE_ID');
            }
        }
    }

    public function testAboutHidesSourceCodeWhenTheSettingIsBlank(): void
    {
        $links = static function (?string $url): array {
            $controller = new \ForumRewrite\Http\AboutPageController(
                static fn (string $template, array $data): string => json_encode($data['aboutContent']['socialLinks']),
                [],
                $url,
            );
            putenv('FORUM_SITE_ID=zenmemes');
            try {
                return json_decode($controller->render(), true);
            } finally {
                putenv('FORUM_SITE_ID');
            }
        };

        assertSame([['label' => 'Source code', 'url' => 'https://example.org/code']], $links('https://example.org/code'));
        assertSame([], $links(null));
        assertSame(null, \ForumRewrite\Support\SourceRepository::url(['FORUM_SOURCE_REPOSITORY_URL' => '']));
    }

    private function render(string $path): string
    {
        $application = new Application(
            dirname(__DIR__),
            __DIR__ . '/fixtures/parity_minimal_v1',
            sys_get_temp_dir() . '/forum-rewrite-profile-content-' . bin2hex(random_bytes(6)) . '.sqlite3',
        );
        ob_start();
        $application->handle('GET', $path);

        return (string) ob_get_clean();
    }
}
