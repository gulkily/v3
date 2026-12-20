<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\PresentationSlotRegistry;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\View\TemplateRenderer;

final class AppNavigationPlacementTest
{
    private const VIEWERS = [
        'guest' => null,
        'unapproved' => ['is_approved' => 0, 'profile_slug' => 'mouse'],
        'approved' => ['is_approved' => 1, '_authenticated_identity' => true, 'username_token' => 'alice', 'profile_slug' => 'alice'],
    ];

    public function testZenmemesSelectsTheAppShellAndOtherSitesKeepTheirs(): void
    {
        $profiles = SiteProfileRegistry::all();
        assertSame('app', PresentationSlotRegistry::resolve($profiles['zenmemes'], 'navigation'));
        assertSame('forum', PresentationSlotRegistry::resolve($profiles['chouse'], 'navigation'));
        assertSame('qdb', PresentationSlotRegistry::resolve($profiles['qdb'], 'navigation'));
        assertSame('forum', PresentationSlotRegistry::resolve($profiles['mitrapclub'], 'navigation'));
        PresentationSlotRegistry::validate($profiles['zenmemes']['presentationSlots'], 'zenmemes');
    }

    public function testEveryViewerKeepsEveryDestinationWithAPlacement(): void
    {
        $this->withSite('zenmemes', function (): void {
            foreach ([false, true] as $messages) {
                $renderer = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => $messages]);
                foreach (self::VIEWERS as $name => $viewer) {
                    $items = $renderer->navigationItems($viewer);
                    $placements = array_column($items, 'placement', 'href');
                    assertSame(count($items), count($placements), $name);
                    assertSame('main', $placements['/threads/'], $name);
                    assertSame('main', $placements['/recent/'], $name);
                    assertSame('main', $placements['/users/'], $name);
                    // Desktop bar holds every destination that is not about the viewer.
                    foreach (['/search', '/about/', '/tools/'] as $href) {
                        assertSame('main', $placements[$href], $name . ' ' . $href);
                    }
                    assertSame('menu', $placements['/account/key/'], $name);
                    // Phones: the first bar destinations are fixed tabs; the rest of the bar is in More.
                    $phones = array_column($items, 'phone', 'href');
                    assertSame('tab', $phones['/threads/'], $name);
                    assertSame('tab', $phones['/recent/'], $name);
                    foreach (['/users/', '/search', '/about/', '/tools/'] as $href) {
                        assertSame('more', $phones[$href], $name . ' ' . $href);
                    }
                    assertSame(null, $phones['/account/key/'] ?? null, $name);
                    // Member-only links are rendered for every viewer and shown before paint by the client.
                    assertSame($messages ? 'main' : null, $placements['/messages'] ?? null, $name);
                    assertSame('menu', $placements['/invites/'] ?? null, $name);
                    foreach ($items as $item) {
                        assertSame(in_array($item['href'], ['/messages', '/invites/'], true), $item['member_only'] ?? false, $name . ' ' . $item['href']);
                    }
                }
            }
        });
    }

    public function testInboxSitsBeforeMessagesOnTheBarOnlyWhileItsFlagIsOn(): void
    {
        $this->withSite('zenmemes', function (): void {
            $off = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true]);
            $placements = array_column($off->navigationItems(self::VIEWERS['approved']), 'placement', 'href');
            assertSame(null, $placements['/unread'] ?? null);
            assertSame('main', $placements['/messages']);

            $on = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true, FeatureFlagRegistry::INBOX_ENABLED => true]);
            $items = $on->navigationItems(self::VIEWERS['approved']);
            $placements = array_column($items, 'placement', 'href');
            assertSame('main', $placements['/unread']);
            assertSame('main', $placements['/messages'], 'Messages stays on the bar with Inbox on.');
            $hrefs = array_values(array_column(array_filter($items, static fn (array $item): bool => $item['placement'] === 'main'), 'href'));
            assertSame(array_search('/unread', $hrefs, true) + 1, array_search('/messages', $hrefs, true), 'Inbox sits just before Messages.');
            assertSame('more', array_column($items, 'phone', 'href')['/messages']);
            assertSame('more', array_column($items, 'phone', 'href')['/unread']);
            assertSame(false, array_column($items, 'member_only', 'href')['/unread'] ?? false, 'Unread is not approved-only.');
            assertSame(true, array_column($items, 'key_only', 'href')['/unread'], 'Unread shows for a browser with a saved key.');
            // Unread and Messages show or hide in the browser, so they never take a fixed phone tab.

            $withoutMessages = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => false, FeatureFlagRegistry::INBOX_ENABLED => true]);
            $placements = array_column($withoutMessages->navigationItems(self::VIEWERS['approved']), 'placement', 'href');
            assertSame('main', $placements['/unread']);
            assertSame(null, $placements['/messages'] ?? null);

            $state = $on->navigationState(self::VIEWERS['approved'], 'inbox');
            assertStringContains('href="/unread"', $state['html']);
            // The unread count and history sync start from the Messages link on the bar.
            assertSame(1, substr_count($state['html'], 'data-private-message-unread '));
        });
    }

    public function testMembersOnlyViewersGetLobbyInTheMainBarAndTheRestInTheMenu(): void
    {
        $this->withSite('zenmemes', function (): void {
            $renderer = $this->renderer([FeatureFlagRegistry::APPROVED_MEMBERS_ONLY => true]);
            $placements = array_column($renderer->navigationItems(self::VIEWERS['unapproved']), 'placement', 'href');
            assertSame(['/lobby/' => 'main', '/profiles/mouse' => 'menu', '/account/key/' => 'menu'], $placements);
            assertSame(['/lobby/' => 'tab'], array_column($renderer->navigationItems(self::VIEWERS['unapproved']), 'phone', 'href'));
        });
    }

    public function testOtherSitesGetNoPlacementsAndUnchangedHeaders(): void
    {
        foreach (['chouse', 'qdb', 'mitrapclub'] as $site) {
            $this->withSite($site, function () use ($site): void {
                $items = $this->renderer()->navigationItems(self::VIEWERS['approved']);
                // Board search is linked from the app navigation only; QDB keeps its own Search.
                assertSame($site === 'qdb' ? 1 : 0, count(array_filter($items, static fn (array $item): bool => $item['href'] === '/search')), $site);
                foreach ($items as $item) {
                    assertSame(false, array_key_exists('placement', $item), $site);
                }
            });
        }
    }

    public function testMusicFollowsGalleryOnlyOnSitesWithTheMusicPage(): void
    {
        $this->withSite('mitrapclub', function (): void {
            $hrefs = array_column($this->renderer([FeatureFlagRegistry::IMAGE_GALLERY_ENABLED => true, FeatureFlagRegistry::IMAGE_CONTENT_ENABLED => true])->navigationItems(self::VIEWERS['approved']), 'href');
            assertSame(array_search('/gallery/', $hrefs, true) + 1, array_search('/tracks/', $hrefs, true), 'Music right after Gallery');
            $withoutGallery = array_column($this->renderer()->navigationItems(self::VIEWERS['approved']), 'href');
            assertSame(array_search('/recent/', $withoutGallery, true) + 1, array_search('/tracks/', $withoutGallery, true), 'after Recent when Gallery is off');
        });
        foreach (['zenmemes', 'chouse', 'qdb'] as $site) {
            $this->withSite($site, function () use ($site): void {
                $hrefs = array_column($this->renderer([FeatureFlagRegistry::IMAGE_GALLERY_ENABLED => true, FeatureFlagRegistry::IMAGE_CONTENT_ENABLED => true])->navigationItems(self::VIEWERS['approved']), 'href');
                assertSame(false, in_array('/tracks/', $hrefs, true), $site);
            });
        }
    }

    public function testAppHeaderSplitsDestinationsBetweenTheBarAndTheAccountMenu(): void
    {
        $this->withSite('zenmemes', function (): void {
            $html = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true])
                ->renderLayout('Board', '', 'board', viewerProfile: self::VIEWERS['approved']);
            preg_match('/<nav class="nav">.*?<\/nav>/s', $html, $bar);
            preg_match('/<details class="account-menu".*?<\/details>/s', $html, $menu);
            foreach (['/threads/', '/recent/', '/agent/start/', '/users/', '/messages', '/search', '/about/', '/tools/'] as $href) {
                assertStringContains('href="' . $href . '"', $bar[0]);
            }
            // Prompts follows the content destinations, before Users.
            assertSame(true, strpos($bar[0], 'href="/recent/"') < strpos($bar[0], 'href="/agent/start/"'));
            assertSame(true, strpos($bar[0], 'href="/agent/start/"') < strpos($bar[0], 'href="/users/"'));
            // Bar order follows the Step 2 layout: Users before Messages before Search.
            assertSame(true, strpos($bar[0], 'href="/users/"') < strpos($bar[0], 'href="/messages"'));
            assertSame(true, strpos($bar[0], 'href="/messages"') < strpos($bar[0], 'href="/search"'));
            foreach (['/account/key/', '/invites/'] as $href) {
                assertSame(false, str_contains($bar[0], 'href="' . $href . '"'), $href);
                assertStringContains('href="' . $href . '"', $menu[0]);
            }
            assertStringContains('data-tab="board"', $bar[0]);
            assertStringContains('data-tab="board" data-phone="tab"', $bar[0]);
            assertStringContains('data-tab="recent" data-phone="tab"', $bar[0]);
            assertStringContains('data-tab="agent" data-phone="tab"', $bar[0]);
            assertStringContains('data-tab="profiles" data-phone="more"', $bar[0]);
            // The same panel lists the phone-only More destinations once more, for every viewer;
            // destinations with their own phone tab aren't repeated there.
            assertStringContains('class="account-menu__links account-menu__more"', $menu[0]);
            foreach (['/users/', '/messages', '/search', '/about/', '/tools/'] as $href) {
                assertStringContains('href="' . $href . '"', $menu[0]);
            }
            foreach (['/threads/', '/recent/', '/agent/start/'] as $href) {
                assertSame(false, str_contains($menu[0], 'href="' . $href . '"'), $href);
            }
            assertStringContains('account-menu__label--more">More<', $menu[0]);
            // The More tab and the panel's Messages link mirror the unread count on phones.
            assertStringContains('aria-label="Menu" data-private-message-unread-mirror', $menu[0]);
            // Phone tabs are fixed by the server: no earned slots, no slot script or state.
            assertSame(false, str_contains($html, '__forumNavSlots'));
            assertSame(false, str_contains($html, 'data-nav-slots'));
            assertSame(false, str_contains($html, '/assets/nav_slots.'));
            assertStringContains("localStorage.removeItem('forum_nav_slots')", $html);
            assertSame(false, str_contains($menu[0], 'nav-pin'));
            // Board has its own tab, so the More tab isn't told the current page.
            assertSame(false, str_contains($menu[0], 'data-current="board"'));
            assertSame(false, str_contains($menu[0], 'data-current-menu'));
            assertSame(false, str_contains($menu[0], 'aria-current'));
            assertStringContains('href="/messages" data-member-only data-private-message-unread-mirror', $menu[0]);
            assertStringContains('data-invite-navigation', $menu[0]);
            assertStringContains('data-role="theme-menu"', $menu[0]);
            assertStringContains('class="new-post-button" href="/compose/thread"', $html);
            assertStringContains('<div class="shell-sky" aria-hidden="true"></div>', $html);
            assertStringContains('/assets/account_menu.', $html);
            assertStringContains('/assets/tab_bar_scroll.', $html);
        });
    }

    public function testMoreTabTakesTheNameOfAPageListedInThePanel(): void
    {
        $this->withSite('zenmemes', function (): void {
            $renderer = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true]);
            foreach ([['about', 'About'], ['profiles', 'Users'], ['messages', 'Messages'], ['account', 'Account']] as [$section, $label]) {
                $html = $renderer->renderLayout($label, '', $section, viewerProfile: self::VIEWERS['approved']);
                assertStringContains('data-tab="account" data-current="' . $section . '"', $html);
                assertStringContains('account-menu__label--more">More</span><span class="account-menu__label account-menu__label--current">' . $label . '</span></summary>', $html);
            }
        });
    }

    public function testYouButtonIsSelectedOnPagesListedInTheAccountMenu(): void
    {
        $this->withSite('zenmemes', function (): void {
            $renderer = $this->renderer([FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true]);
            foreach (['account', 'invite'] as $section) {
                $html = $renderer->renderLayout('Page', '', $section, viewerProfile: self::VIEWERS['approved']);
                assertStringContains('data-current-menu="' . $section . '">', $html);
                assertStringContains('<summary class="account-menu__trigger" aria-label="Menu" aria-current="page"', $html);
            }
            // Bar destinations, including phone-only More ones, leave the You button alone on desktop.
            foreach (['board', 'about', 'messages', 'tools'] as $section) {
                $html = $renderer->renderLayout('Page', '', $section, viewerProfile: self::VIEWERS['approved']);
                preg_match('/<details class="account-menu".*?>/s', $html, $menuTag);
                assertSame(false, str_contains($menuTag[0], 'data-current-menu'), $section);
                assertSame(false, str_contains($html, 'aria-current="page"'), $section);
            }
        });
    }

    public function testPhoneTabsAreTheFirstThreeBarDestinationsTheServerAlwaysShows(): void
    {
        $tabs = static fn (array $items): array => array_values(array_column(array_filter($items, static fn (array $item): bool => ($item['phone'] ?? null) === 'tab'), 'section'));
        $this->withSite('zenmemes', function () use ($tabs): void {
            assertSame(3, TemplateRenderer::PHONE_TAB_COUNT);
            assertSame(['board', 'recent', 'agent'], $tabs($this->renderer()->navigationItems(self::VIEWERS['approved'])));
            $events = $this->renderer([FeatureFlagRegistry::EVENT_SUPPORT_ENABLED => true]);
            assertSame(['board', 'recent', 'calendar'], $tabs($events->navigationItems(self::VIEWERS['approved'])));
            // The same tabs for every viewer: browser-gated Unread and Messages are skipped.
            $gated = $this->renderer([FeatureFlagRegistry::AGENT_PROMPT_ENABLED => false, FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true, FeatureFlagRegistry::INBOX_ENABLED => true]);
            foreach (self::VIEWERS as $name => $viewer) {
                assertSame(['board', 'recent', 'profiles'], $tabs($gated->navigationItems($viewer)), $name);
            }
            $lobby = $this->renderer([FeatureFlagRegistry::APPROVED_MEMBERS_ONLY => true]);
            assertSame(['lobby'], $tabs($lobby->navigationItems(self::VIEWERS['unapproved'])));
        });
        $this->withSite('chouse', function () use ($tabs): void {
            assertSame([], $tabs($this->renderer()->navigationItems(self::VIEWERS['approved'])));
        });
    }

    public function testMembersOnlyViewersGetNoNewPostButton(): void
    {
        $this->withSite('zenmemes', function (): void {
            $html = $this->markup($this->renderer([FeatureFlagRegistry::APPROVED_MEMBERS_ONLY => true])
                ->renderLayout('Lobby', '', 'lobby', viewerProfile: self::VIEWERS['unapproved']));
            assertSame(false, str_contains($html, 'new-post-button'));
            assertStringContains('href="/profiles/mouse"', $html);
        });
    }

    public function testForumSlotKeepsTodaysHeaderForZenmemes(): void
    {
        $profiles = SiteProfileRegistry::all();
        $profiles['zenmemes']['presentationSlots']['navigation'] = 'forum';
        SiteProfileRegistry::setProfilesForTesting($profiles);
        try {
            $this->withSite('zenmemes', function (): void {
                $html = $this->markup($this->renderer()->renderLayout('Board', '', 'board', viewerProfile: self::VIEWERS['approved']));
                assertStringContains('<header class="site-header">', $html);
                foreach (['account-menu', 'new-post-button', 'data-tab=', 'shell-sky', '/assets/account_menu.', '/assets/tab_bar_scroll.'] as $marker) {
                    assertSame(false, str_contains($html, $marker), $marker);
                }
            });
        } finally {
            SiteProfileRegistry::setProfilesForTesting(null);
        }
    }

    /** The page without its inline critical CSS, which names every shell class. */
    private function markup(string $html): string
    {
        return (string) preg_replace('/<style data-role="critical-css">.*?<\/style>/s', '', $html);
    }

    /** @param array<string, bool> $flags */
    private function renderer(array $flags = []): TemplateRenderer
    {
        return new TemplateRenderer(dirname(__DIR__) . '/templates', featureFlags: new FeatureFlagEvaluator(siteValues: $flags));
    }

    private function withSite(string $site, callable $test): void
    {
        $previous = getenv('FORUM_SITE_ID');
        putenv('FORUM_SITE_ID=' . $site);
        try {
            $test();
        } finally {
            putenv($previous === false ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $previous);
        }
    }
}
