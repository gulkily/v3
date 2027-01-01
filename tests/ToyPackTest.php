<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\ToyPack;

final class ToyPackTest
{
    private const GOOD = __DIR__ . '/fixtures/toy_pack';
    private const BROKEN = __DIR__ . '/fixtures/toy_pack_broken';

    public function testAPackWithTwoToysReads(): void
    {
        $pack = ToyPack::fromFolder(self::GOOD . '/');
        assertSame([], $pack->problems());
        assertSame(self::GOOD, $pack->path());
        assertSame(['probe', 'spinner'], array_column($pack->toys(), 'slug'));
        assertSame(['slug' => 'spinner', 'name' => 'Spinner', 'entry' => 'spinner/index.html', 'icon' => 'icon.png', 'description' => 'A square that turns.'], $pack->toys()[1]);
        assertSame([['covers' => 'Everything here', 'licence' => 'CC0', 'file' => 'LICENSE.txt']], $pack->licenses());
        assertSame([], $pack->externalHosts('probe'));
        assertSame('thread', $pack->data('spinner'), 'the spinner reads a thread');
        assertSame(null, $pack->data('probe'), 'most toys read nothing');
        assertSame(null, $pack->commit());
    }

    public function testADocumentCarriesEveryFileItNames(): void
    {
        $html = ToyPack::fromFolder(self::GOOD)->document('probe');
        assertStringContains('<script src="data:text/javascript;base64,' . base64_encode((string) file_get_contents(self::GOOD . '/sub/probe.js')) . '"></script>', $html);
        assertStringContains('<img src="data:image/png;base64,' . base64_encode((string) file_get_contents(self::GOOD . '/icon.png')) . '"', $html);
        assertSame(1, preg_match('#<link rel="stylesheet" href="data:text/css;base64,([^"]+)">#', $html, $css), 'the query is dropped');
        assertStringContains('url("data:image/svg+xml;base64,', (string) base64_decode($css[1]), 'a stylesheet carries its own images');
        // Links, comments and script text are not files to load.
        assertStringContains('<a href="elsewhere.html">', $html);
        assertStringContains('<script src="commented-out.js">', $html);
        assertStringContains("'<img src=\"in-a-string.png\">'", $html);
    }

    public function testEveryMistakeIsOneMessageWithItsFileAndLine(): void
    {
        $pack = ToyPack::fromFolder(self::BROKEN);
        assertSame(false, $pack->isUsable());
        assertSame([
            "pack.txt line 2: toy slug 'Bad Slug' must be lowercase letters, digits and hyphens, starting with a letter, at most 40 characters.",
            "pack.txt line 3: toy 'gone' entry file 'gone.html' is not in the pack.",
            "index.html line 2: 'missing.js' is not in the pack.",
            "index.html line 3: '../../../v3' is not in the pack.",
            "index.html line 4: '/assets/site.css' is not in the pack.",
            "pack.txt line 5: unknown key 'Colour'; use Schema, Toy, License or Data.",
            "pack.txt line 6: licence file 'missing.txt' is not in the pack.",
            "pack.txt line 7: a Toy line is '<slug> | <name> | <entry>.html | <icon>.png | <one-line description>'.",
            "pack.txt line 8: expected 'Key: value' or a # comment.",
        ], $pack->problems());
        $refused = '';
        try {
            $pack->document('loose');
        } catch (RuntimeException $error) {
            $refused = $error->getMessage();
        }
        assertStringContains('No usable toy "loose"', $refused);
    }

    public function testMissingFoldersAndUnusualFilesAreProblemsNotCrashes(): void
    {
        $root = sys_get_temp_dir() . '/toy-pack-' . bin2hex(random_bytes(6));
        $problems = static fn (): string => implode("\n", ToyPack::fromFolder($root)->problems());
        try {
            assertStringContains('not a folder', $problems());
            mkdir($root . '/.git', 0700, true);
            assertStringContains('pack.txt: missing or unreadable', $problems());
            file_put_contents($root . '/pack.txt', "Schema: toy-pack-v2\n");
            assertStringContains('line 1: Schema must be toy-pack-v1', $problems());
            assertStringContains('no toys; add a Toy line', $problems());

            copy(self::GOOD . '/icon.png', $root . '/icon.png');
            file_put_contents($root . '/.git/config', 'secret');
            file_put_contents($root . '/icon.svg', '<svg/>');
            symlink('/etc/hostname', $root . '/outside.js');
            file_put_contents($root . '/a.html', "<p>\n<img\n  src=.git/config>\n<script src='outside.js'></script>\n<style>\np { background: url(gone.png) }\n</style>");
            file_put_contents($root . '/pack.txt', "Schema: toy-pack-v1\nToy: a | A | a.html | icon.png | One.\nToy: a | A | a.html | icon.png | Again.\nToy: b | B | a.html | icon.svg | An SVG icon can run scripts.\n");
            foreach ([
                "a.html line 3: '.git/config' is not in the pack.",
                "a.html line 4: 'outside.js' is not in the pack.",
                "a.html line 6: 'gone.png' is not in the pack.",
                "pack.txt line 3: toy 'a' is listed twice.",
                "pack.txt line 4: toy 'b' icon 'icon.svg' must be a .png or .ico file.",
            ] as $expected) assertStringContains($expected, $problems());

            // A page with a very long inline script, and one that loads from another site.
            file_put_contents($root . '/a.html', '<link rel="preconnect" href="https://hint.example"><link rel="stylesheet" href="https://fonts.example/a.css"><script>' . str_repeat('var a = 1; // <b>', 300000) . '</script><p>end</p>');
            file_put_contents($root . '/pack.txt', "Schema: toy-pack-v1\nToy: a | A | a.html | icon.png | One.\n");
            $pack = ToyPack::fromFolder($root);
            assertSame([], $pack->problems());
            assertSame(['fonts.example'], $pack->externalHosts('a'));
            assertSame((string) file_get_contents($root . '/a.html'), $pack->document('a'), 'nothing to carry, so nothing changes');

            // What a toy reads of the site (toy_data): one optional line per toy, before or after its Toy line.
            file_put_contents($root . '/pack.txt', "Schema: toy-pack-v1\nData: a | thread\nToy: a | A | a.html | icon.png | One.\n");
            assertSame('thread', ToyPack::fromFolder($root)->data('a'));
            assertSame([], ToyPack::fromFolder($root)->problems());
            file_put_contents($root . '/pack.txt', "Schema: toy-pack-v1\nToy: a | A | a.html | icon.png | One.\nData: a | thread\nData: a | thread\nData: gone | thread\nData: a | everything\nData: a\n");
            foreach ([
                "pack.txt line 4: toy 'a' has two Data lines; a toy reads one thing.",
                "pack.txt line 5: Data names toy 'gone', which this pack does not have.",
                "pack.txt line 6: toy 'a' can read 'thread', not 'everything'.",
                "pack.txt line 7: a Data line is '<toy slug> | thread'.",
            ] as $expected) assertStringContains($expected, $problems());
            file_put_contents($root . '/pack.txt', "Schema: toy-pack-v1\nToy: a | A | a.html | icon.png | One.\n");

            file_put_contents($root . '/big.js', str_repeat(' ', 13 * 1048576));
            file_put_contents($root . '/a.html', '<script src="big.js"></script>');
            assertStringContains("line 2: toy 'a' is 18 MB; a toy may be at most 16 MB.", $problems());
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testTheCheckCommandReportsAndSetsItsExitStatus(): void
    {
        $run = static function (string $arguments): array {
            exec(escapeshellarg(dirname(__DIR__) . '/v3') . ' toys ' . $arguments . ' 2>&1', $output, $status);
            return [$status, implode("\n", $output)];
        };
        [$status, $output] = $run('check ' . escapeshellarg(self::GOOD));
        assertSame(0, $status);
        assertStringContains('Toy: spinner | Spinner | spinner/index.html | icon.png | A square that turns.', $output);
        assertStringContains('Size: ', $output);
        assertStringContains('License: Everything here | CC0 | LICENSE.txt', $output);
        assertStringContains('Reads: the replies of one thread; an operator chooses it with #toy-data-spinner', $output);
        assertSame(1, substr_count($output, 'Reads: '), 'only the toy with a Data line');
        [$status, $output] = $run('check ' . escapeshellarg(self::BROKEN));
        assertSame(1, $status);
        assertStringContains("Problem: pack.txt line 5: unknown key 'Colour'", $output);
        assertSame(2, $run('')[0]);
        // No path: every listed pack.
        $previous = getenv('FORUM_TOY_PACKS');
        putenv('FORUM_TOY_PACKS=tests/fixtures/toy_pack,tests/fixtures/toy_pack_broken');
        try {
            [$status, $output] = $run('check');
        } finally {
            putenv($previous === false ? 'FORUM_TOY_PACKS' : 'FORUM_TOY_PACKS=' . $previous);
        }
        assertSame(1, $status);
        assertSame(2, substr_count($output, 'Pack: '));
    }
}
