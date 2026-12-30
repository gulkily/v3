<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Support\SpeakerLine;

/**
 * speaker_byline: a post that opens with a speaker line ("bfeld:") shows its byline under
 * the body (docs/plans/speaker_byline/).
 */
final class SpeakerLineTest
{
    public function testReadsOneWordAndAColonAloneThenABlankLine(): void
    {
        speakerLineAssertSame('bfeld', SpeakerLine::speakerOf("bfeld:\n\nThis morning, I named one of my sessions."));
        speakerLineAssertSame('bfeld', SpeakerLine::speakerOf("bfeld:\r\n\r\nWindows line ends."));
        speakerLineAssertSame('bfeld', SpeakerLine::speakerOf("  bfeld:  \n \nSpaces around the line."));
        speakerLineAssertSame('Claude', SpeakerLine::speakerOf("Claude:\n\nAn agent is a speaker."));
        speakerLineAssertSame('Вера', SpeakerLine::speakerOf("Вера:\n\nИмя, которое тоже слово."));
        speakerLineAssertSame('Will', SpeakerLine::speakerOf("Will:\n\nA name that is also a word."));
    }

    public function testOtherFirstLinesAreNotSpeakers(): void
    {
        foreach ([
            "bfeld:\nNo blank line after it.",
            "bfeld:",
            "bfeld:\n\n",
            "",
            "Brad Feld:\n\nTwo words.",
            "theme: gloss\n\nA line with a value.",
            "https://example.com/a:\n\nA link.",
            "bfeld\n\nNo colon.",
            "hn:dang:\n\nA colon inside the word.",
            ":\n\nNo word.",
            "\nbfeld:\n\nNot the first line.",
            "> bfeld:\n\nTwo tokens.",
            str_repeat('a', 41) . ":\n\nToo long to be a name.",
        ] as $body) {
            speakerLineAssertSame(null, SpeakerLine::speakerOf($body), $body);
        }
    }

    public function testEveryListedWordKeepsTheUsualOrder(): void
    {
        $words = array_keys(SpeakerLine::exceptions());
        speakerLineAssertTrue(count($words) > 120, 'Expected the English and Russian sections.');
        foreach ($words as $word) {
            foreach ([$word, mb_strtoupper($word, 'UTF-8'), mb_convert_case($word, MB_CASE_TITLE, 'UTF-8')] as $form) {
                speakerLineAssertSame(null, SpeakerLine::speakerOf($form . ":\n\nBody."), $form);
            }
        }
        foreach (['Update', 'TL;DR', 'T.L.D.R.', 'P.S.', 'Вопрос', 'ЦИТАТА', 'Quote', 'Q', 'Я'] as $form) {
            speakerLineAssertSame(null, SpeakerLine::speakerOf($form . ":\n\nBody."), $form);
        }
    }

    public function testTheListIsAPlainFileAnOperatorCanExtend(): void
    {
        $path = sys_get_temp_dir() . '/speaker-exceptions-' . bin2hex(random_bytes(6)) . '.txt';
        file_put_contents($path, "# comment\n\nHeads-Up\n  привет  \n");
        speakerLineAssertSame(null, SpeakerLine::speakerOf("heads up:\n\nTwo words anyway.", $path));
        speakerLineAssertSame(null, SpeakerLine::speakerOf("HeadsUp:\n\nBody.", $path));
        speakerLineAssertSame(null, SpeakerLine::speakerOf("Привет:\n\nBody.", $path));
        speakerLineAssertSame('Update', SpeakerLine::speakerOf("Update:\n\nNot in this list.", $path));
        // A missing file means no exceptions, not an error.
        speakerLineAssertSame('Update', SpeakerLine::speakerOf("Update:\n\nBody.", $path . '.missing'));
        unlink($path);
    }
}

function speakerLineAssertSame(mixed $expected, mixed $actual, string $context = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ($context !== '' ? ' for ' . json_encode($context, JSON_UNESCAPED_UNICODE) : '') . '.');
    }
}

function speakerLineAssertTrue(bool $condition, string $message = ''): void
{
    if (!$condition) {
        throw new RuntimeException($message !== '' ? $message : 'Failed asserting that condition is true.');
    }
}
