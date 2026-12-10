<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/RenderDefinitionFixtures.php';

/**
 * The board rows' HTML, saved before render definitions replaced the hand-written templates
 * (render_definitions cycle). Themes rely on this markup byte for byte, so any change to it is
 * deliberate: rerun with V3_UPDATE_RENDER_GOLDEN=1 and review the diff of the saved files.
 */
final class RenderDefinitionsGoldenTest
{
    private const DIRECTORY = __DIR__ . '/fixtures/render_definitions';

    public function testBoardRowsMatchTheSavedHtml(): void
    {
        $update = getenv('V3_UPDATE_RENDER_GOLDEN') === '1';
        $templateRoot = dirname(__DIR__) . '/templates';
        $mismatches = [];
        foreach (RenderDefinitionFixtures::cases() as $name => $case) {
            $html = RenderDefinitionFixtures::render($templateRoot, $case);
            $path = self::DIRECTORY . '/' . $name . '.html';
            if ($update) {
                file_put_contents($path, $html);
                continue;
            }
            if (!is_file($path)) {
                $mismatches[] = $name . ' (no saved file)';
            } elseif (file_get_contents($path) !== $html) {
                $mismatches[] = $name;
            }
        }

        assertSame([], $mismatches);
    }

    public function testEverySavedFileHasACase(): void
    {
        $saved = array_map(static fn (string $path): string => basename($path, '.html'), glob(self::DIRECTORY . '/*.html') ?: []);
        sort($saved);
        $cases = array_keys(RenderDefinitionFixtures::cases());
        sort($cases);

        assertSame($cases, $saved);
    }
}
