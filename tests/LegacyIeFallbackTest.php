<?php

declare(strict_types=1);

use ForumRewrite\View\TemplateRenderer;

/** IE6–8 ignore `hidden` and `<details>`; both layouts carry the old-IE fallback inside a conditional comment. */
final class LegacyIeFallbackTest
{
    public function testBothLayoutsIncludeTheOldIeFallback(): void
    {
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $pages = [
            $renderer->renderPageTemplate('account_key.php', ['notice' => null, 'error' => null], 'Account', 'account'),
            $renderer->renderStandalonePage('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title'),
        ];
        foreach ($pages as $html) {
            $start = strpos($html, '<!--[if lt IE 9]>');
            $end = strpos($html, '<![endif]-->');
            assertTrue($start !== false && $end !== false && $start < $end, 'old-IE conditional comment present');
            $block = substr($html, (int) $start, (int) $end - (int) $start);
            assertStringContains("getAttributeNode('hidden')", $block);
            assertStringContains('.account-menu__panel { position: static; }', $block);
            assertTrue($end < strpos($html, '</body>'), 'fallback runs after the page markup');
        }
    }
}
