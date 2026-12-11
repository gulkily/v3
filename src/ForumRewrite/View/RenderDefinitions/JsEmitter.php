<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * Writes a parsed render definition as a JavaScript function `function (v, h)` (render_definitions
 * cycle): `v` holds the same data the PHP partial receives, plus `v.pieces` for server('key', ...)
 * values; `h` holds the helper twins bound to a context (time, flags, π layer). The runtime `rd` and
 * the helpers live in public/assets/render/helpers.js.
 *
 * Plain ES5, so every browser that runs the rest of the site's scripts can run it.
 */
final class JsEmitter
{
    /** @var array<string, true> */
    private array $locals = [];
    private int $loops = 0;

    /** @param list<array<string, mixed>> $nodes */
    public function emitFunction(array $nodes): string
    {
        $this->locals = array_fill_keys(Locals::collect($nodes), true);
        $this->loops = 0;
        $js = "function (v, h) {\n  var rd = root.forumRender.rd;\n  var out = \"\";\n";
        foreach (array_keys($this->locals) as $name) {
            // PHP's extract() fills a local with the data value of the same name until it is set.
            $js .= '  var l_' . $name . ' = rd.get(v, ' . $this->string($name) . ");\n";
        }

        return $js . $this->nodes($nodes, '  ') . "  return out;\n}";
    }

    /**
     * The browser's file: every definition in one object.
     *
     * @param array<string, list<array<string, mixed>>> $definitions name => nodes
     */
    public function emitFile(array $definitions): string
    {
        $js = "/* Generated from templates/definitions/*.html by ./v3 render-definitions. Edit the definitions, not this file. */\n"
            . "(function (root) {\n  \"use strict\";\n  root.forumRender = root.forumRender || {};\n  var defs = root.forumRender.definitions = {};\n";
        foreach ($definitions as $name => $nodes) {
            $js .= "\n  defs." . $name . ' = ' . str_replace("\n", "\n  ", $this->emitFunction($nodes)) . ";\n";
        }

        return $js . "})(typeof window !== \"undefined\" ? window : globalThis);\n";
    }

    /** @param list<array<string, mixed>> $nodes */
    private function nodes(array $nodes, string $indent): string
    {
        $js = '';
        foreach ($nodes as $node) {
            switch ($node['type']) {
                case 'text':
                    $text = ($node['afterTag'] ?? false) && str_starts_with($node['text'], "\n") ? substr($node['text'], 1) : $node['text'];
                    if ($text !== '') {
                        $js .= $indent . 'out += ' . $this->string($text) . ";\n";
                    }
                    break;
                case 'out':
                    $js .= $indent . 'out += ' . ($node['raw'] ? 'rd.s(' : 'rd.e(') . $this->expr($node['expr']) . ");\n";
                    break;
                case 'set':
                    $js .= $indent . 'l_' . $node['var'] . ' = ' . $this->expr($node['expr']) . ";\n";
                    break;
                case 'include':
                    $with = $node['with'] !== null ? $this->expr($node['with']) : '{}';
                    $js .= $indent . 'out += defs.' . $node['name'] . '(rd.merge(v, ' . $with . "), h);\n";
                    break;
                case 'for':
                    $n = ++$this->loops;
                    $js .= $indent . 'var list' . $n . ' = rd.list(' . $this->expr($node['expr']) . ");\n"
                        . $indent . 'for (var i' . $n . ' = 0; i' . $n . ' < list' . $n . '.length; i' . $n . "++) {\n"
                        . $indent . '  l_' . $node['var'] . ' = list' . $n . '[i' . $n . "];\n"
                        . $this->nodes($node['body'], $indent . '  ')
                        . $indent . "}\n";
                    break;
                case 'if':
                    foreach ($node['branches'] as $index => $branch) {
                        $js .= $indent . ($index === 0 ? 'if (' : '} else if (') . $this->test($branch['test']) . ") {\n"
                            . $this->nodes($branch['body'], $indent . '  ');
                    }
                    if ($node['else'] !== null) {
                        $js .= $indent . "} else {\n" . $this->nodes($node['else'], $indent . '  ');
                    }
                    $js .= $indent . "}\n";
                    break;
                default:
                    throw new DefinitionError('unknown node ' . $node['type']);
            }
        }

        return $js;
    }

    /** @param array<string, mixed> $expr */
    private function test(array $expr): string
    {
        return Locals::isBoolean($expr) ? $this->expr($expr) : 'rd.truthy(' . $this->expr($expr) . ')';
    }

    /** @param array<string, mixed> $expr */
    private function expr(array $expr): string
    {
        return match ($expr['type']) {
            'lit' => json_encode($expr['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'path' => $this->path($expr),
            'map' => '{' . implode(', ', array_map(
                fn (string $key, array $value): string => $this->string($key) . ': ' . $this->expr($value),
                array_keys($expr['entries']),
                $expr['entries'],
            )) . '}',
            'not' => '!' . $this->test($expr['operand']),
            'call' => $this->call($expr),
            'bin' => match ($expr['op']) {
                'and' => '(' . $this->test($expr['left']) . ' && ' . $this->test($expr['right']) . ')',
                'or' => '(' . $this->test($expr['left']) . ' || ' . $this->test($expr['right']) . ')',
                '==' => '(' . $this->expr($expr['left']) . ' === ' . $this->expr($expr['right']) . ')',
                '!=' => '(' . $this->expr($expr['left']) . ' !== ' . $this->expr($expr['right']) . ')',
                '~' => '(rd.s(' . $this->expr($expr['left']) . ') + rd.s(' . $this->expr($expr['right']) . '))',
                default => '(' . $this->expr($expr['left']) . ' ' . $expr['op'] . ' ' . $this->expr($expr['right']) . ')',
            },
            default => throw new DefinitionError('unknown expression ' . $expr['type']),
        };
    }

    /** @param array<string, mixed> $expr */
    private function path(array $expr): string
    {
        $fields = array_map(fn (string $field): string => ', ' . $this->string($field), $expr['fields']);
        if (isset($this->locals[$expr['name']])) {
            return $fields === [] ? 'l_' . $expr['name'] : 'rd.get(l_' . $expr['name'] . implode('', $fields) . ')';
        }

        return 'rd.get(v, ' . $this->string($expr['name']) . implode('', $fields) . ')';
    }

    /** @param array<string, mixed> $expr */
    private function call(array $expr): string
    {
        $line = (int) ($expr['line'] ?? 0);
        if ($expr['name'] === 'server') {
            return 'rd.piece(v, ' . $this->string((string) $expr['args'][0]['value']) . ')';
        }
        $helper = HelperRegistry::get($expr['name'], $line);
        if ($helper['js'] === null) {
            throw new DefinitionError(($line > 0 ? 'line ' . $line . ': ' : '') . '"' . $expr['name'] . '" runs only on the server; read it with server(\'key\', ...)');
        }

        return $helper['js'] . '(' . implode(', ', array_map(fn (array $argument): string => $this->expr($argument), $expr['args'])) . ')';
    }

    private function string(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
