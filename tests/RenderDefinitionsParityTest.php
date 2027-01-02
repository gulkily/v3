<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/RenderDefinitionFixtures.php';

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\View\RenderDefinitions\RenderDefinitionCompiler;
use ForumRewrite\View\RenderDefinitions\Runtime;
use ForumRewrite\View\TemplateRenderer;

/**
 * The browser draws the same HTML as the server (render_definitions cycle): every fixture row through
 * the compiled PHP and the compiled JavaScript, and each helper twin against its PHP original. Node runs
 * the JavaScript (tests/browser/render_definitions_parity.cjs), as OfflineSnapshotPresentationTest does.
 */
final class RenderDefinitionsParityTest
{
    public function testEveryDefinitionRowRendersTheSameInTheBrowser(): void
    {
        $root = dirname(__DIR__);
        $definitions = (new RenderDefinitionCompiler($root))->names();
        $cases = [];
        $expected = [];
        foreach (RenderDefinitionFixtures::cases() as $name => $case) {
            $definition = basename($case['partial'], '.php');
            if (!in_array($definition, $definitions, true)) {
                continue;
            }
            Runtime::recordPieces();
            $expected[$name] = RenderDefinitionFixtures::render($root . '/templates', $case);
            $pieces = Runtime::takePieces();
            $cases[$name] = [
                'definition' => $definition,
                'data' => $case['data'] + ['pieces' => (object) $pieces],
                'context' => $this->context($case['layer'], $case['flags'] ?? []),
            ];
        }

        assertTrue($cases !== []);
        assertSame($expected, array_combine(array_keys($cases), $this->renderInNode(array_values($cases))));
    }

    public function testHelperTwinsMatchTheirPhpOriginals(): void
    {
        $now = time();
        $ago = static fn (int $seconds): string => gmdate('Y-m-d\TH:i:s\Z', $now - $seconds);
        $thisYear = gmdate('Y', $now) . '-01-02T03:04:05Z';
        $records = RenderDefinitionFixtures::threads();
        $probes = [];
        foreach ([30, 1800, 5 * 3600, 20 * 3600, 2 * 86400, 5 * 86400, 20 * 86400, 60 * 86400, 200 * 86400] as $age) {
            foreach ([0, 3, 9, 10, 25] as $replies) {
                $probes[] = ['{{{ heat(ts, n) }}}', ['ts' => $ago($age), 'n' => $replies]];
            }
        }
        foreach (['', 'not a date', '2024-03-03', '2024-03-03T12:00:00+02:00', '2024-12-31T23:30:00-05:00', $thisYear, ' 2023-07-04T09:05:00Z '] as $time) {
            $probes[] = ['{{{ shortDate(ts) }}}|{{{ heat(ts, 0) }}}', ['ts' => $time]];
        }
        foreach ([0, 59, 60, 61, 3599, 3600, 7200, 86399, 86400, 2 * 86400, 7 * 86400 - 1, 7 * 86400, 400 * 86400] as $age) {
            $probes[] = ['{{{ relativeTime(ts) }}}', ['ts' => $ago($age)]];
        }
        foreach (['', 'not a date', '2024-03-03', '2024-03-03T12:00:00+02:00', ' 2023-07-04T09:05:00Z '] as $time) {
            $probes[] = ['{{{ relativeTime(ts) }}}', ['ts' => $time]];
        }
        foreach ($records as $record) {
            $probes[] = [
                "{{{ authorPlain(r) }}}|{{{ rowMeta(r, 'root_post_created_at') }}}|{{{ rowMeta(r, 'root_post_created_at', false) }}}|{{{ contentMeta(r, 'root_post_created_at', '') }}}|{{{ contentMeta(r) }}}",
                ['r' => $record + ['created_at' => $thisYear]],
            ];
        }
        $probes[] = ['{{{ renderLabels(l) }}}', ['l' => ['Zines', 'ÉTÉ', "it's & <b>", 'a b/c']]];
        $probes[] = ['{{{ renderLabels(l) }}}', ['l' => []]];
        foreach ([null, '', '0', 0, '12abc', ' 7', -3.9, true, false, 'text'] as $value) {
            $probes[] = ["[{{ v }}][{{{ int(v) }}}][{{ trim(v) }}][{% if v %}t{% else %}f{% endif %}][{% if isArray(v) %}a{% endif %}]", ['v' => $value]];
        }
        foreach ([[], ['x'], ['k' => 'v']] as $value) {
            $probes[] = ['[{% if v %}t{% else %}f{% endif %}][{% if isArray(v) %}a{% endif %}][{% for x in v %}{{ x }}{% endfor %}]', ['v' => $value]];
        }
        $probes[] = ['{{ urlencode(v) }}', ['v' => "a b!'()*~-_.é/?&"]];
        $probes[] = ["{% if contains(l, 'b') %}yes{% endif %}{% if contains(l, 1) %}one{% endif %}", ['l' => ['a', 'b', '1']]];
        $probes[] = ['{% if layerActive() %}on{% else %}off{% endif %}', [], true];

        $compiler = new RenderDefinitionCompiler(dirname(__DIR__));
        $templateRoot = sys_get_temp_dir() . '/render-definition-probes-' . getmypid();
        @mkdir($templateRoot . '/partials', 0775, true);
        $expected = [];
        $cases = [];
        try {
            foreach ($probes as $index => $probe) {
                [$source, $data] = $probe;
                $layer = $probe[2] ?? false;
                $compiled = $compiler->compile('probe_' . $index, $source);
                file_put_contents($templateRoot . '/partials/probe_' . $index . '.php', $compiled['php']);
                $expected[] = RenderDefinitionFixtures::render($templateRoot, ['partial' => 'partials/probe_' . $index . '.php', 'data' => $data, 'layer' => $layer]);
                $cases[] = ['source' => $compiled['js'], 'data' => $data, 'context' => $this->context($layer, []) + ['now' => $now]];
            }
        } finally {
            array_map('unlink', glob($templateRoot . '/partials/*.php') ?: []);
            @rmdir($templateRoot . '/partials');
            @rmdir($templateRoot);
        }

        $actual = $this->renderInNode($cases);
        $mismatches = [];
        foreach ($expected as $index => $html) {
            if ($actual[$index] !== $html) {
                $mismatches[] = ['probe' => $probes[$index][0], 'data' => $probes[$index][1], 'php' => $html, 'js' => $actual[$index]];
            }
        }
        assertSame([], $mismatches);
    }

    public function testServerOnlyHelpersStayOnTheServer(): void
    {
        try {
            (new RenderDefinitionCompiler(dirname(__DIR__)))->compile('probe', '{{ threadTitle(thread) }}');
            throw new RuntimeException('compiled a server-only helper outside server()');
        } catch (\ForumRewrite\View\RenderDefinitions\DefinitionError $error) {
            assertStringContains('runs only on the server', $error->getMessage());
        }
        $compiled = (new RenderDefinitionCompiler(dirname(__DIR__)))->compile('probe', "{{ server('title', threadTitle(thread)) }}");
        assertStringContains("RD::piece('title', \$threadTitle(", $compiled['php']);
        assertStringContains('rd.piece(v, "title")', $compiled['js']);
    }

    /** @return array{now: int, layerActive: bool, pendingChipApproval: bool} */
    private function context(bool $layer, array $flags): array
    {
        $old = [];
        foreach ($flags as $flag => $value) {
            $old[$flag] = getenv($flag);
            putenv($flag . '=' . $value);
        }
        try {
            $pendingChipApproval = (new FeatureFlagEvaluator())->isEnabled(FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED);
        } finally {
            foreach ($old as $flag => $value) {
                putenv($value === false ? $flag : $flag . '=' . $value);
            }
        }

        return ['now' => time(), 'layerActive' => $layer, 'pendingChipApproval' => $pendingChipApproval];
    }

    /**
     * @param list<array<string, mixed>> $cases
     * @return list<mixed>
     */
    private function renderInNode(array $cases): array
    {
        $process = proc_open(
            ['node', __DIR__ . '/browser/render_definitions_parity.cjs'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('could not start node');
        }
        fwrite($pipes[0], json_encode(['cases' => $cases], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new RuntimeException('node failed: ' . $errors);
        }

        return json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    }
}
