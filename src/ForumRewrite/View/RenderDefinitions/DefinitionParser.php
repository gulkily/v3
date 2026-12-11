<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * Reads a render definition into a tree of nodes (render_definitions cycle).
 *
 * Tags:
 *   {{ expr }}     escaped output
 *   {{{ expr }}}   raw output (HTML a helper or the server made)
 *   {% if expr %} {% elseif expr %} {% else %} {% endif %}
 *   {% for name in expr %} {% endfor %}
 *   {% set name = expr %}
 *   {% include name %} or {% include name with { key: expr } %}
 *   {# comment #}
 *
 * A newline directly after a tag is dropped, as PHP drops the newline after "?>". So a line that holds
 * only a tag leaves nothing behind, and both compiled outputs keep every other byte of the text. The PHP
 * output leaves that to PHP; text nodes carry `afterTag` so the JavaScript output can do the same.
 *
 * Node types: text, out (raw flag), if (branches, else), for, set, include.
 */
final class DefinitionParser
{
    /** @var list<array{kind: string, text: string, line: int, afterTag: bool}> */
    private array $tokens = [];
    private int $position = 0;

    /** @return list<array<string, mixed>> */
    public function parse(string $source): array
    {
        if (str_contains($source, '<?')) {
            throw new DefinitionError('definitions cannot hold "<?"; write the PHP as a helper');
        }
        $this->tokens = $this->tokenize($source);
        $this->position = 0;
        [$nodes, $stop] = $this->parseBlock([]);
        if ($stop !== null) {
            throw new DefinitionError('line ' . $stop['line'] . ': "' . $stop['word'] . '" without its opening tag');
        }

        return $nodes;
    }

    /** @return list<array{kind: string, text: string, line: int}> */
    private function tokenize(string $source): array
    {
        $parts = preg_split('/(\{\{\{.*?\}\}\}|\{\{.*?\}\}|\{%.*?%\}|\{#.*?#\})/s', $source, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE) ?: [];
        $tokens = [];
        $afterTag = false;
        $afterComment = false;
        foreach ($parts as $index => [$part, $offset]) {
            $line = substr_count($source, "\n", 0, $offset) + 1;
            if ($index % 2 === 0) {
                // A comment vanishes from both outputs with the newline after it.
                if ($afterComment && str_starts_with($part, "\n")) {
                    $part = substr($part, 1);
                }
                $afterComment = false;
                if ($part !== '') {
                    $tokens[] = ['kind' => 'text', 'text' => $part, 'line' => $line, 'afterTag' => $afterTag];
                    $afterTag = false;
                }
                continue;
            }
            if (str_starts_with($part, '{#')) {
                $afterComment = true;
                continue;
            }
            $afterTag = true;
            $kind = match (true) {
                str_starts_with($part, '{{{') => 'raw',
                str_starts_with($part, '{{') => 'out',
                default => 'tag',
            };
            $inner = match ($kind) {
                'raw' => substr($part, 3, -3),
                default => substr($part, 2, -2),
            };
            $tokens[] = ['kind' => $kind, 'text' => trim($inner), 'line' => $line, 'afterTag' => false];
        }

        return $tokens;
    }

    /**
     * Reads nodes until one of the stop words (or the end).
     *
     * @param list<string> $stopWords
     * @return array{0: list<array<string, mixed>>, 1: ?array{word: string, rest: string, line: int}}
     */
    private function parseBlock(array $stopWords): array
    {
        $nodes = [];
        while ($this->position < count($this->tokens)) {
            $token = $this->tokens[$this->position++];
            $line = $token['line'];
            if ($token['kind'] === 'text') {
                $nodes[] = ['type' => 'text', 'text' => $token['text'], 'afterTag' => $token['afterTag']];
                continue;
            }
            if ($token['kind'] !== 'tag') {
                $nodes[] = ['type' => 'out', 'raw' => $token['kind'] === 'raw', 'expr' => $this->expression($token['text'], $line)];
                continue;
            }
            $word = (string) strtok($token['text'], " \t\n");
            $rest = trim(substr($token['text'], strlen($word)));
            if (in_array($word, ['elseif', 'else', 'endif', 'endfor'], true)) {
                if (!in_array($word, $stopWords, true)) {
                    throw new DefinitionError('line ' . $line . ': "' . $word . '" without its opening tag');
                }

                return [$nodes, ['word' => $word, 'rest' => $rest, 'line' => $line]];
            }
            $nodes[] = match ($word) {
                'if' => $this->parseIf($rest, $line),
                'for' => $this->parseFor($rest, $line),
                'set' => $this->parseSet($rest, $line),
                'include' => $this->parseInclude($rest, $line),
                default => throw new DefinitionError('line ' . $line . ': unknown tag "' . $word . '"'),
            };
        }
        if ($stopWords !== []) {
            throw new DefinitionError('a block is never closed (expected ' . implode(' or ', $stopWords) . ')');
        }

        return [$nodes, null];
    }

    /** @return array<string, mixed> */
    private function parseIf(string $test, int $line): array
    {
        $branches = [];
        $else = null;
        $condition = $test;
        while (true) {
            [$body, $stop] = $this->parseBlock(['elseif', 'else', 'endif']);
            $branches[] = ['test' => $this->expression($condition, $line), 'body' => $body];
            if ($stop['word'] === 'elseif') {
                $condition = $stop['rest'];
                $line = $stop['line'];
                continue;
            }
            if ($stop['word'] === 'else') {
                [$else, $end] = $this->parseBlock(['endif']);
                unset($end);
            }
            break;
        }

        return ['type' => 'if', 'branches' => $branches, 'else' => $else];
    }

    /** @return array<string, mixed> */
    private function parseFor(string $rest, int $line): array
    {
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s+in\s+(.+)$/s', $rest, $match) !== 1) {
            throw new DefinitionError('line ' . $line . ': write "for name in expression"');
        }
        [$body] = $this->parseBlock(['endfor']);

        return ['type' => 'for', 'var' => $match[1], 'expr' => $this->expression($match[2], $line), 'body' => $body];
    }

    /** @return array<string, mixed> */
    private function parseSet(string $rest, int $line): array
    {
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.+)$/s', $rest, $match) !== 1) {
            throw new DefinitionError('line ' . $line . ': write "set name = expression"');
        }

        return ['type' => 'set', 'var' => $match[1], 'expr' => $this->expression($match[2], $line)];
    }

    /** @return array<string, mixed> */
    private function parseInclude(string $rest, int $line): array
    {
        if (preg_match('/^([a-z_][a-z0-9_]*)(?:\s+with\s+(.+))?$/s', $rest, $match) !== 1) {
            throw new DefinitionError('line ' . $line . ': write "include name" or "include name with { ... }"');
        }
        $with = isset($match[2]) ? $this->expression($match[2], $line) : null;
        if ($with !== null && $with['type'] !== 'map') {
            throw new DefinitionError('line ' . $line . ': "with" takes { key: expression }');
        }

        return ['type' => 'include', 'name' => $match[1], 'with' => $with];
    }

    /** @return array<string, mixed> */
    private function expression(string $source, int $line): array
    {
        return (new ExpressionParser($line))->parse($source);
    }
}
