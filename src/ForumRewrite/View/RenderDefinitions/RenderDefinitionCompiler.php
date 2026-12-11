<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * Compiles templates/definitions/*.html into the PHP partials the server renders
 * (templates/partials/NAME.php) and the JavaScript the browser renders with
 * (public/assets/render/definitions.js) (render_definitions cycle). `./v3 render-definitions` writes them; `--check` reports stale ones.
 */
final class RenderDefinitionCompiler
{
    public function __construct(private readonly string $root)
    {
    }

    public const JS_PATH = 'public/assets/render/definitions.js';

    /** @return array{php: string, js: string, nodes: list<array<string, mixed>>, pieces: list<string>} */
    public function compile(string $name, string $source): array
    {
        try {
            $nodes = (new DefinitionParser())->parse($source);

            return [
                'php' => (new PhpEmitter())->emit($name, $nodes),
                'js' => (new JsEmitter())->emitFunction($nodes),
                'nodes' => $nodes,
                'pieces' => Locals::pieces($nodes),
            ];
        } catch (DefinitionError $error) {
            throw new DefinitionError($name . '.html: ' . $error->getMessage(), 0, $error);
        }
    }

    /** @return list<string> definition names, sorted */
    public function names(): array
    {
        $names = array_map(static fn (string $path): string => basename($path, '.html'), glob($this->root . '/templates/definitions/*.html') ?: []);
        sort($names);

        return $names;
    }

    /**
     * Every compiled file and what it should hold.
     *
     * @return array<string, string> path relative to the root => contents
     */
    public function outputs(): array
    {
        $outputs = [];
        $definitions = [];
        foreach ($this->names() as $name) {
            $compiled = $this->compile($name, (string) file_get_contents($this->root . '/templates/definitions/' . $name . '.html'));
            $outputs['templates/partials/' . $name . '.php'] = $compiled['php'];
            $definitions[$name] = $compiled['nodes'];
        }
        $outputs[self::JS_PATH] = (new JsEmitter())->emitFile($definitions);

        return $outputs;
    }

    /** @return list<string> compiled files that differ from their definitions */
    public function stale(): array
    {
        $stale = [];
        foreach ($this->outputs() as $path => $contents) {
            if (!is_file($this->root . '/' . $path) || file_get_contents($this->root . '/' . $path) !== $contents) {
                $stale[] = $path;
            }
        }

        return $stale;
    }

    /** @return list<string> files written */
    public function write(): array
    {
        $written = [];
        foreach ($this->outputs() as $path => $contents) {
            $target = $this->root . '/' . $path;
            if (!is_file($target) || file_get_contents($target) !== $contents) {
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0775, true);
                }
                file_put_contents($target, $contents);
                $written[] = $path;
            }
        }

        return $written;
    }
}
