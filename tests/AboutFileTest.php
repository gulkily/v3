<?php

declare(strict_types=1);

use ForumRewrite\About\AboutFile;

require __DIR__ . '/../autoload.php';

final class AboutFileTest
{
    public function testAboutFileParsesLinksAndParagraphsAndExplainsMistakes(): void
    {
        $about = AboutFile::parse("Schema: about-v1\n# note\n\nLink: Festival site https://example.org/\nLink: Mail mailto:a@b.c\n---\n\nFirst line\n  continues.\n\n<strong>Second:</strong> <a href=\"/x/\">x</a>\n\n\n");
        assertSame([['label' => 'Festival site', 'url' => 'https://example.org/'], ['label' => 'Mail', 'url' => 'mailto:a@b.c']], $about['links']);
        assertSame(['First line continues.', '<strong>Second:</strong> <a href="/x/">x</a>'], $about['paragraphs']);
        assertSame([], AboutFile::parse("Schema: about-v1\n---\nOnly.\n")['links']);

        $refusals = [
            "Hello\n---\nBody\n" => "line 1: expected 'Schema: about-v1'",
            "# no schema\n---\nBody\n" => "missing 'Schema: about-v1'",
            "Schema: about-v1\nBody\n" => "line 2: expected",
            "Schema: about-v1\n" => "missing the '---' line",
            "Schema: about-v1\nLink: YouTube youtube.com\n---\nBody\n" => 'line 2: a Link needs a label',
            "Schema: about-v1\n---\n\n\n" => 'no paragraphs',
        ];
        foreach ($refusals as $text => $message) {
            try {
                AboutFile::parse($text, 'x.txt');
                throw new RuntimeException('Expected a refusal: ' . $message);
            } catch (RuntimeException $error) {
                assertStringContains('x.txt', $error->getMessage());
                assertStringContains($message, $error->getMessage());
            }
        }
    }

    public function testShippedAboutFilesAreValid(): void
    {
        $files = glob(dirname(__DIR__) . '/resources/about/*.txt') ?: [];
        assertSame(true, $files !== []);
        foreach ($files as $file) {
            assertSame(true, AboutFile::fromFile($file)['paragraphs'] !== []);
        }
    }

    public function testMissingFileNamesThePath(): void
    {
        try {
            AboutFile::fromFile('/nonexistent/about.txt');
            throw new RuntimeException('Expected a refusal');
        } catch (RuntimeException $error) {
            assertStringContains('Cannot read About file: /nonexistent/about.txt', $error->getMessage());
        }
    }
}
