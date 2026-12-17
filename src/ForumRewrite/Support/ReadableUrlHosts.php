<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * Browsers report a Unicode domain in Punycode (башорг.рф is xn--80abh7bk0c.xn--p1ai), so a page address
 * sent by a bookmarklet arrives that way. This turns the host of each http(s) address in a text back into
 * the name the site's owner chose; the rest of the address stays as it was. Without PHP's intl extension,
 * or when a host does not decode, the text is left unchanged.
 */
final class ReadableUrlHosts
{
    public static function decode(string $text): string
    {
        if (stripos($text, 'xn--') === false || !function_exists('idn_to_utf8')) {
            return $text;
        }
        return (string) (preg_replace_callback(
            '~(https?://)(?:([^\s/?#@<>"]*)@)?([^\s/?#:@<>"]+)~i',
            static function (array $m): string {
                $host = $m[3];
                if (stripos($host, 'xn--') === false) {
                    return $m[0];
                }
                $decoded = idn_to_utf8($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
                if (!is_string($decoded) || $decoded === '') {
                    return $m[0];
                }
                return $m[1] . ($m[2] !== '' ? $m[2] . '@' : '') . $decoded;
            },
            $text,
        ) ?? $text);
    }
}
