<?php

declare(strict_types=1);

use ForumRewrite\Support\ReadableUrlHosts;

require __DIR__ . '/../autoload.php';

final class ReadableUrlHostsTest
{
    public function testPunycodeHostsComeBackInTheirOwnSpelling(): void
    {
        assertSame("Цитатник Рунета\nhttps://башорг.рф/", ReadableUrlHosts::decode("Цитатник Рунета\nhttps://xn--80abh7bk0c.xn--p1ai/"));
        assertSame('see http://münchen.de:8443/a?b=xn--x#c and https://例子.测试', ReadableUrlHosts::decode('see http://xn--mnchen-3ya.de:8443/a?b=xn--x#c and https://xn--fsqu00a.xn--0zwm56d'));
        assertSame('https://user@башорг.рф/', ReadableUrlHosts::decode('https://user@xn--80abh7bk0c.xn--p1ai/'));
    }

    public function testEverythingElseIsLeftAlone(): void
    {
        foreach ([
            'https://example.com/xn--80abh7bk0c',
            'xn--80abh7bk0c.xn--p1ai without a scheme',
            'ftp://xn--80abh7bk0c.xn--p1ai/',
            'https://xn--!!bad.com/',
            '',
        ] as $text) {
            assertSame($text, ReadableUrlHosts::decode($text));
        }
    }
}
