<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\View\NavDefinition;
use ForumRewrite\View\TemplateRenderer;

/**
 * The app nav is an interface contract: what's on it, what it says, where it goes
 * and its order. Changing resources/nav.txt means changing this test in the same
 * commit, so the change is deliberate and shows in the diff.
 */
final class NavDefinitionTest
{
    /** Section => [Label, Href, Place, Needs], in bar order. */
    private const CONTRACT = [
        'board' => ['Board', '/threads/', 'bar', null],
        'lobby' => ['Lobby', '/lobby/', 'bar', 'members-only'],
        'recent' => ['Recent', '/recent/', 'bar', null],
        'calendar' => ['Calendar', '/calendar', 'bar', 'events'],
        'gallery' => ['Gallery', '/gallery/', 'bar', 'gallery'],
        'music' => ['Music', '/tracks/', 'bar', 'music'],
        'agent' => ['Agents', '/agent/start/', 'bar', 'agents'],
        'profiles' => ['Users', '/users/', 'bar', null],
        'inbox' => ['Unread', '/unread', 'bar', 'inbox'],
        'messages' => ['Messages', '/messages', 'bar', 'messages'],
        'search' => ['Search', '/search', 'bar', null],
        'about' => ['About', '/about/', 'bar', null],
        'tools' => ['Tools', '/tools/', 'bar', null],
        'toys' => ['Toys', '/toys/', 'bar', 'toys'],
        'account' => ['Account', '/account/key/', 'menu', null],
        'invite' => ['Invite', '/invites/', 'menu', null],
    ];

    public function testShippedNavMatchesTheContract(): void
    {
        $actual = [];
        foreach (NavDefinition::shipped()->items() as $item) {
            $actual[$item['section']] = [$item['label'], $item['href'], $item['place'], $item['needs']];
        }
        assertSame(self::CONTRACT, $actual, 'resources/nav.txt changed: update this contract in the same commit.');
    }

    public function testRenderedAppNavFollowsTheFileOrderLabelsAndPlaces(): void
    {
        $this->withSite('zenmemes', function (): void {
            $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates', featureFlags: new FeatureFlagEvaluator(siteValues: [
                FeatureFlagRegistry::EVENT_SUPPORT_ENABLED => true,
                FeatureFlagRegistry::INBOX_ENABLED => true,
                FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED => true,
                FeatureFlagRegistry::IMAGE_GALLERY_ENABLED => false,
                FeatureFlagRegistry::AGENT_PROMPT_ENABLED => false,
            ]));
            $items = $renderer->navigationItems(null);
            $expected = array_filter(self::CONTRACT, static fn (array $row): bool => !in_array($row[3], ['members-only', 'gallery', 'music', 'agents', 'toys'], true));
            assertSame(array_keys($expected), array_column($items, 'section'));
            foreach ($items as $item) {
                [$label, $href, $place] = self::CONTRACT[$item['section']];
                assertSame($label, $item['label'], $item['section']);
                assertSame($href, $item['href'], $item['section']);
                assertSame($place === 'bar' ? 'main' : 'menu', $item['placement'], $item['section']);
            }
        });
    }

    public function testAnEditedFileChangesTheNavWithoutCode(): void
    {
        $definition = NavDefinition::parse("Schema: nav-v1\n\nSection: recent\nLabel: Latest\nHref: /recent/\nPlace: bar\n\nSection: board\nLabel: Board\nHref: /threads/\nPlace: menu\n");
        assertSame(['recent', 'board'], array_column($definition->items(), 'section'));
        assertSame('Latest', $definition->items()[0]['label']);
        assertSame(0, $definition->position('recent'));
        assertSame('menu', $definition->place('board'));
        assertSame(null, $definition->place('tools'));
    }

    public function testBrokenFilesNameTheProblem(): void
    {
        $cases = [
            "Section: board\nLabel: Board\nHref: /threads/\nPlace: bar\n" => 'Schema: nav-v1',
            "Schema: nav-v1\n\nSection: board\nLabel: Board\nHref: /threads/\nPlace: side\n" => 'use bar or menu',
            "Schema: nav-v1\n\nSection: board\nLabel: Board\nHref: /threads/\nPlace: bar\nNeeds: moon\n" => 'unknown Needs',
            "Schema: nav-v1\n\nSection: board\nLabel: Board\nHref: threads\nPlace: bar\n" => 'Href starting with',
            "Schema: nav-v1\n\nSection: board\nLabel: Board\nHref: /threads/\nPlace: bar\n\nSection: board\nLabel: Again\nHref: /x/\nPlace: bar\n" => 'listed twice',
        ];
        foreach ($cases as $text => $needle) {
            $message = '';
            try {
                NavDefinition::parse($text);
            } catch (\InvalidArgumentException $error) {
                $message = $error->getMessage();
            }
            assertTrue(str_contains($message, $needle), 'Expected "' . $needle . '", got "' . $message . '"');
        }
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
