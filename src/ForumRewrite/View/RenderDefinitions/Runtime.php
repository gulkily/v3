<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * What compiled render definitions call in PHP (render_definitions cycle). Each public method has a
 * twin in public/assets/render/helpers.js, checked by RenderDefinitionsParityTest, except those marked
 * server-only.
 */
final class Runtime
{
    /** PHP's truthiness, which the JavaScript twin copies: null, false, '', '0', 0 and [] are false. */
    public static function truthy(mixed $value): bool
    {
        return (bool) $value;
    }

    /** PHP's string cast for output: null and false are '', true is '1'. */
    public static function s(mixed $value): string
    {
        return is_array($value) ? '' : (string) $value;
    }
}
