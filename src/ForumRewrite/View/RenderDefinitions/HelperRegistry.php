<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * The helpers a render definition may call, and what each compiles to (render_definitions cycle).
 *
 * `php` is the PHP expression, with {*} for the arguments and {0}, {1}... for single ones; template
 * closures such as `$heat` come from TemplateRenderer. `js` names the twin in
 * public/assets/render/helpers.js; a helper without one is server-only and may appear only inside
 * server('key', ...), whose value the browser reads from the row's pieces instead.
 */
final class HelperRegistry
{
    /** @var array<string, array{php: string, js: ?string}> */
    private const HELPERS = [
        // Twinned in public/assets/render/helpers.js and checked by RenderDefinitionsParityTest.
        'int' => ['php' => '((int) {0})', 'js' => 'rd.int'],
        'str' => ['php' => 'RD::s({0})', 'js' => 'rd.s'],
        'coalesce' => ['php' => '({0} ?? {1})', 'js' => 'rd.coalesce'],
        'trim' => ['php' => 'trim(RD::s({0}))', 'js' => 'rd.trim'],
        'isArray' => ['php' => 'is_array({0})', 'js' => 'rd.isArray'],
        'contains' => ['php' => 'RD::contains({*})', 'js' => 'rd.contains'],
        'urlencode' => ['php' => 'rawurlencode(RD::s({0}))', 'js' => 'rd.rawurlencode'],
        'heat' => ['php' => '$heat({*})', 'js' => 'h.heat'],
        'shortDate' => ['php' => '$shortDate({*})', 'js' => 'h.shortDate'],
        'relativeTime' => ['php' => '$relativeTimestamp({*})', 'js' => 'h.relativeTimestamp'],
        'rowMeta' => ['php' => '$rowMeta({*})', 'js' => 'h.rowMeta'],
        'authorPlain' => ['php' => '$authorWithoutChip({0})', 'js' => 'h.authorPlain'],
        'contentMeta' => ['php' => '$contentMeta({*})', 'js' => 'h.contentMeta'],
        'renderLabels' => ['php' => '$renderLabels({*})', 'js' => 'h.renderLabels'],
        'layerActive' => ['php' => '\ForumRewrite\View\LayerSetting::active()', 'js' => 'h.layerActive'],
        'eventTime' => ['php' => 'RD::eventTime({*})', 'js' => 'h.eventTime'],
        'isHttp' => ['php' => 'RD::isHttp({*})', 'js' => 'h.isHttp'],
        'pledgeStatusLabel' => ['php' => 'RD::pledgeStatusLabel({*})', 'js' => 'h.pledgeStatusLabel'],
        'moreTags' => ['php' => 'RD::moreTags({*})', 'js' => 'h.moreTags'],
        // Server-only: large server subsystems (titles, media embeds, Markdown, image and pledge parsing).
        'threadTitle' => ['php' => '$threadTitle({*})', 'js' => null],
        'rowExcerpt' => ['php' => 'RD::rowExcerpt({*})', 'js' => null],
        'plainText' => ['php' => '$plainText({*})', 'js' => null],
        'br' => ['php' => '$br({*})', 'js' => null],
        'hasMediaEmbed' => ['php' => '$hasMediaEmbed({*})', 'js' => null],
        'renderPostBody' => ['php' => '$renderPostBody({*})', 'js' => null],
        'isMarkdownPost' => ['php' => '$isMarkdownPost({*})', 'js' => null],
        'partial' => ['php' => '$partial(\'partials/\' . {0} . \'.php\', {1})', 'js' => null],
    ];

    /** @return array{php: string, js: ?string} */
    public static function get(string $name, int $line = 0): array
    {
        return self::HELPERS[$name] ?? throw new DefinitionError(($line > 0 ? 'line ' . $line . ': ' : '') . 'unknown helper "' . $name . '"');
    }

    /** @return list<string> the twinned helpers' JavaScript names */
    public static function twins(): array
    {
        return array_values(array_filter(array_map(static fn (array $helper): ?string => $helper['js'], self::HELPERS)));
    }

    /** @param list<string> $arguments */
    public static function php(string $name, array $arguments, int $line = 0): string
    {
        $format = self::get($name, $line)['php'];
        $replacements = ['{*}' => implode(', ', $arguments)];
        foreach ($arguments as $index => $argument) {
            $replacements['{' . $index . '}'] = $argument;
        }

        // One pass, so an argument that holds "{1}" is never replaced again.
        return strtr($format, $replacements);
    }
}
