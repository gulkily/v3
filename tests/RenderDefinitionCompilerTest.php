<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\View\RenderDefinitions\DefinitionError;
use ForumRewrite\View\RenderDefinitions\RenderDefinitionCompiler;

/** The render definition language and its PHP output (render_definitions cycle). */
final class RenderDefinitionCompilerTest
{
    /** Compiles a definition and renders its PHP with the given data, as TemplateRenderer would. */
    private function render(string $source, array $data = [], array $partials = []): string
    {
        $compiled = (new RenderDefinitionCompiler(dirname(__DIR__)))->compile('sample', $source);
        $path = tempnam(sys_get_temp_dir(), 'rd') . '.php';
        file_put_contents($path, $compiled['php']);
        $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $partial = static fn (string $name, array $with = []): string => ($partials[$name] ?? static fn (): string => '')($data + [], $with);
        try {
            return (static function () use ($path, $data, $e, $partial): string {
                extract($data, EXTR_SKIP);
                ob_start();
                require $path;

                return (string) ob_get_clean();
            })();
        } finally {
            unlink($path);
        }
    }

    public function testTextIsKeptByteForByteAndTagsDropTheNewlineAfterThem(): void
    {
        $source = "<p>\n  a  \t b\n{% set x = 1 %}\n<i>{{ x }}</i>\n{{ x }}\n\n</p>\n";

        assertSame("<p>\n  a  \t b\n<i>1</i>\n1\n</p>\n", $this->render($source));
    }

    public function testOutputEscapesUnlessRaw(): void
    {
        assertSame('&lt;b&gt;&amp;&quot;&#039; <b>', $this->render('{{ v }} {{{ v2 }}}', ['v' => "<b>&\"'", 'v2' => '<b>']));
        assertSame('|1||', $this->render('{{ n }}|{{ t }}|{{ f }}|{{ missing }}', ['n' => null, 't' => true, 'f' => false]));
    }

    public function testConditionsFollowPhpTruthiness(): void
    {
        $source = '{% if v %}yes{% elseif w == 2 %}two{% else %}no{% endif %}';

        assertSame('no', $this->render($source, ['v' => '0']));
        assertSame('no', $this->render($source, ['v' => []]));
        assertSame('yes', $this->render($source, ['v' => 'x']));
        assertSame('two', $this->render($source, ['v' => 0, 'w' => 2]));
        assertSame('no', $this->render($source, ['v' => 0, 'w' => '2']));
        assertSame('ok', $this->render('{% if not a and (b or c) %}ok{% endif %}', ['a' => '', 'b' => 0, 'c' => 'y']));
    }

    public function testLoopsPathsConcatAndComments(): void
    {
        $source = "{# a comment\nover lines #}\n{% for tag in thread.tags %}[{{ tag ~ '-' ~ thread.id }}]{% endfor %}{{ thread.missing.deeper }}";

        assertSame('[a-7][b-7]', $this->render($source, ['thread' => ['tags' => ['a', 'b'], 'id' => 7]]));
    }

    public function testIncludeHandsDataToThePartial(): void
    {
        $partials = ['partials/inner.php' => static fn (array $data, array $with): string => '<' . $with['k'] . '>'];

        assertSame('<v1>', $this->render("{% include inner with { k: 'v' ~ 1 } %}", [], $partials));
    }

    public function testMistakesNameTheLine(): void
    {
        $cases = [
            "a\n{% if x %}" => 'never closed',
            "{% endif %}" => 'without its opening tag',
            "a\n\n{{ nothere(1) }}" => 'line 3: unknown helper "nothere"',
            '{% loop x %}' => 'unknown tag "loop"',
            '<?php echo 1; ?>' => 'cannot hold "<?"',
            '{{ a + b }}' => 'cannot read',
        ];
        foreach ($cases as $source => $expected) {
            try {
                (new RenderDefinitionCompiler(dirname(__DIR__)))->compile('sample', $source);
                throw new RuntimeException('compiled: ' . $source);
            } catch (DefinitionError $error) {
                assertStringContains($expected, $error->getMessage());
            }
        }
    }

    public function testCompiledFilesMatchTheirDefinitions(): void
    {
        assertSame([], (new RenderDefinitionCompiler(dirname(__DIR__)))->stale());
    }
}
