<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * Writes a parsed render definition as a PHP template for TemplateRenderer (render_definitions cycle).
 *
 * Text is copied byte for byte. Every tag becomes one `<?php ... ?>` or `<?= ... ?>`, so PHP drops the
 * newline after it exactly where the parser did. Data variables read as `($name ?? null)`, locals
 * (from set and for) as `$name`.
 */
final class PhpEmitter
{
    /** @var array<string, true> */
    private array $locals = [];
    private int $loopDepth = 0;

    /** @param list<array<string, mixed>> $nodes */
    public function emit(string $name, array $nodes): string
    {
        $this->locals = array_fill_keys(Locals::collect($nodes), true);

        return '<?php /* Generated from templates/definitions/' . $name . '.html by ./v3 render-definitions.'
            . ' Edit the definition, not this file. */ use ForumRewrite\View\RenderDefinitions\Runtime as RD; ?>' . "\n"
            . $this->nodes($nodes);
    }

    /** @param list<array<string, mixed>> $nodes */
    private function nodes(array $nodes): string
    {
        $php = '';
        foreach ($nodes as $node) {
            $php .= match ($node['type']) {
                'text' => $node['text'],
                'out' => '<?= ' . ($node['raw'] ? $this->expr($node['expr']) : '$e(' . $this->expr($node['expr']) . ')') . ' ?>',
                'set' => '<?php $' . $node['var'] . ' = ' . $this->expr($node['expr']) . '; ?>',
                'for' => $this->forNode($node),
                'include' => '<?= $partial(\'partials/' . $node['name'] . '.php\'' . ($node['with'] !== null ? ', ' . $this->expr($node['with']) : '') . ') ?>',
                'if' => $this->ifNode($node),
                default => throw new DefinitionError('unknown node ' . $node['type']),
            };
        }

        return $php;
    }

    /** @param array<string, mixed> $node */
    private function forNode(array $node): string
    {
        $head = '<?php foreach ((array) ' . $this->expr($node['expr']) . ' as $' . $node['var'] . '): ?>';
        $this->loopDepth++;
        $body = $this->nodes($node['body']);
        $this->loopDepth--;

        return $head . $body . '<?php endforeach; ?>';
    }

    /** @param array<string, mixed> $node */
    private function ifNode(array $node): string
    {
        $php = '';
        foreach ($node['branches'] as $index => $branch) {
            $php .= '<?php ' . ($index === 0 ? 'if' : 'elseif') . ' (' . $this->test($branch['test']) . '): ?>' . $this->nodes($branch['body']);
        }
        if ($node['else'] !== null) {
            $php .= '<?php else: ?>' . $this->nodes($node['else']);
        }

        return $php . '<?php endif; ?>';
    }

    /** @param array<string, mixed> $expr */
    private function test(array $expr): string
    {
        return Locals::isBoolean($expr) ? $this->expr($expr) : 'RD::truthy(' . $this->expr($expr) . ')';
    }

    /** @param array<string, mixed> $expr */
    private function expr(array $expr): string
    {
        return match ($expr['type']) {
            'lit' => match (true) {
                $expr['value'] === null => 'null',
                is_bool($expr['value']) => $expr['value'] ? 'true' : 'false',
                is_int($expr['value']) => (string) $expr['value'],
                default => var_export($expr['value'], true),
            },
            'path' => $this->path($expr),
            'map' => '[' . implode(', ', array_map(
                fn (string $key, array $value): string => var_export($key, true) . ' => ' . $this->expr($value),
                array_keys($expr['entries']),
                $expr['entries'],
            )) . ']',
            'not' => '!' . $this->test($expr['operand']),
            'call' => $this->call($expr),
            'bin' => match ($expr['op']) {
                'and' => '(' . $this->test($expr['left']) . ' && ' . $this->test($expr['right']) . ')',
                'or' => '(' . $this->test($expr['left']) . ' || ' . $this->test($expr['right']) . ')',
                '==' => '(' . $this->expr($expr['left']) . ' === ' . $this->expr($expr['right']) . ')',
                '!=' => '(' . $this->expr($expr['left']) . ' !== ' . $this->expr($expr['right']) . ')',
                '~' => '(RD::s(' . $this->expr($expr['left']) . ') . RD::s(' . $this->expr($expr['right']) . '))',
                default => '(' . $this->expr($expr['left']) . ' ' . $expr['op'] . ' ' . $this->expr($expr['right']) . ')',
            },
            default => throw new DefinitionError('unknown expression ' . $expr['type']),
        };
    }

    /** @param array<string, mixed> $expr */
    private function path(array $expr): string
    {
        $variable = '$' . $expr['name'];
        if ($expr['fields'] === []) {
            return isset($this->locals[$expr['name']]) ? $variable : '(' . $variable . ' ?? null)';
        }

        return '(' . $variable . implode('', array_map(static fn (string $field): string => '[' . var_export($field, true) . ']', $expr['fields'])) . ' ?? null)';
    }

    /** @param array<string, mixed> $expr */
    private function call(array $expr): string
    {
        if ($expr['name'] === 'server') {
            if (count($expr['args']) !== 2 || $expr['args'][0]['type'] !== 'lit' || !is_string($expr['args'][0]['value'])) {
                throw new DefinitionError('server() takes a key and an expression: server(\'key\', ...)');
            }
            if ($this->loopDepth > 0) {
                throw new DefinitionError('server() cannot sit inside a loop: each key holds one value per row');
            }

            // RD::piece returns the value and, while recording, keeps it for the browser (Runtime::recordPieces).
            return 'RD::piece(' . var_export($expr['args'][0]['value'], true) . ', ' . $this->expr($expr['args'][1]) . ')';
        }

        return HelperRegistry::php($expr['name'], array_map(fn (array $argument): string => $this->expr($argument), $expr['args']), $expr['line'] ?? 0);
    }
}
