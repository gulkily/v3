<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * Parses a render definition's expressions into a small tree (render_definitions cycle).
 *
 * Grammar, lowest precedence first:
 *   or      := and ('or' and)*
 *   and     := not ('and' not)*
 *   not     := 'not' not | compare
 *   compare := concat (('==' | '!=' | '>' | '<' | '>=' | '<=') concat)?
 *   concat  := primary ('~' primary)*
 *   primary := literal | name ('.' field)* | name '(' args ')' | '(' or ')' | '{' key ':' or, ... '}'
 *
 * Nodes are arrays with a 'type' key: lit, path, call, not, bin, map.
 */
final class ExpressionParser
{
    /** @var list<array{0: string, 1: string}> */
    private array $tokens = [];
    private int $position = 0;

    public function __construct(private readonly int $line = 0)
    {
    }

    /** @return array<string, mixed> */
    public function parse(string $source): array
    {
        $this->tokens = $this->tokenize($source);
        $this->position = 0;
        $node = $this->parseOr();
        if ($this->peek()[0] !== 'end') {
            throw $this->error('unexpected "' . $this->peek()[1] . '"');
        }

        return $node;
    }

    /** @return list<array{0: string, 1: string}> */
    private function tokenize(string $source): array
    {
        $pattern = '/\s*(?:(?<str>\'(?:[^\'\\\\]|\\\\.)*\')|(?<num>-?\d+)|(?<op>==|!=|>=|<=|[><~(){}.,:])|(?<name>[A-Za-z_][A-Za-z0-9_]*))/A';
        $tokens = [];
        $offset = 0;
        $length = strlen($source);
        while ($offset < $length) {
            if (trim(substr($source, $offset)) === '') {
                break;
            }
            if (preg_match($pattern, $source, $match, 0, $offset) !== 1) {
                throw $this->error('cannot read "' . substr($source, $offset) . '"');
            }
            $offset += strlen($match[0]);
            foreach (['str', 'num', 'op', 'name'] as $kind) {
                if (($match[$kind] ?? '') !== '') {
                    $tokens[] = [$kind, $match[$kind]];
                    break;
                }
            }
        }
        $tokens[] = ['end', ''];

        return $tokens;
    }

    /** @return array{0: string, 1: string} */
    private function peek(): array
    {
        return $this->tokens[$this->position];
    }

    private function accept(string $kind, ?string $value = null): bool
    {
        [$tokenKind, $tokenValue] = $this->peek();
        if ($tokenKind === $kind && ($value === null || $tokenValue === $value)) {
            $this->position++;

            return true;
        }

        return false;
    }

    private function expect(string $kind, string $value): void
    {
        if (!$this->accept($kind, $value)) {
            throw $this->error('expected "' . $value . '", found "' . $this->peek()[1] . '"');
        }
    }

    /** @return array<string, mixed> */
    private function parseOr(): array
    {
        $node = $this->parseAnd();
        while ($this->accept('name', 'or')) {
            $node = ['type' => 'bin', 'op' => 'or', 'left' => $node, 'right' => $this->parseAnd()];
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function parseAnd(): array
    {
        $node = $this->parseNot();
        while ($this->accept('name', 'and')) {
            $node = ['type' => 'bin', 'op' => 'and', 'left' => $node, 'right' => $this->parseNot()];
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function parseNot(): array
    {
        if ($this->accept('name', 'not')) {
            return ['type' => 'not', 'operand' => $this->parseNot()];
        }

        return $this->parseCompare();
    }

    /** @return array<string, mixed> */
    private function parseCompare(): array
    {
        $node = $this->parseConcat();
        foreach (['==', '!=', '>=', '<=', '>', '<'] as $op) {
            if ($this->accept('op', $op)) {
                return ['type' => 'bin', 'op' => $op, 'left' => $node, 'right' => $this->parseConcat()];
            }
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function parseConcat(): array
    {
        $node = $this->parsePrimary();
        while ($this->accept('op', '~')) {
            $node = ['type' => 'bin', 'op' => '~', 'left' => $node, 'right' => $this->parsePrimary()];
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function parsePrimary(): array
    {
        [$kind, $value] = $this->peek();
        if ($kind === 'str') {
            $this->position++;

            return ['type' => 'lit', 'value' => stripcslashes(substr($value, 1, -1))];
        }
        if ($kind === 'num') {
            $this->position++;

            return ['type' => 'lit', 'value' => (int) $value];
        }
        if ($this->accept('op', '(')) {
            $node = $this->parseOr();
            $this->expect('op', ')');

            return $node;
        }
        if ($this->accept('op', '{')) {
            $entries = [];
            if (!$this->accept('op', '}')) {
                do {
                    [$keyKind, $key] = $this->peek();
                    if ($keyKind !== 'name') {
                        throw $this->error('expected a key in { }');
                    }
                    $this->position++;
                    $this->expect('op', ':');
                    $entries[$key] = $this->parseOr();
                } while ($this->accept('op', ','));
                $this->expect('op', '}');
            }

            return ['type' => 'map', 'entries' => $entries];
        }
        if ($kind === 'name') {
            $this->position++;
            if (in_array($value, ['true', 'false', 'null'], true)) {
                return ['type' => 'lit', 'value' => match ($value) { 'true' => true, 'false' => false, default => null }];
            }
            if ($this->accept('op', '(')) {
                $arguments = [];
                if (!$this->accept('op', ')')) {
                    do {
                        $arguments[] = $this->parseOr();
                    } while ($this->accept('op', ','));
                    $this->expect('op', ')');
                }

                return ['type' => 'call', 'name' => $value, 'args' => $arguments, 'line' => $this->line];
            }
            $fields = [];
            while ($this->accept('op', '.')) {
                [$fieldKind, $field] = $this->peek();
                if ($fieldKind !== 'name') {
                    throw $this->error('expected a field name after "."');
                }
                $this->position++;
                $fields[] = $field;
            }

            return ['type' => 'path', 'name' => $value, 'fields' => $fields];
        }

        throw $this->error('unexpected "' . $value . '"');
    }

    private function error(string $message): DefinitionError
    {
        return new DefinitionError(($this->line > 0 ? 'line ' . $this->line . ': ' : '') . $message);
    }
}
