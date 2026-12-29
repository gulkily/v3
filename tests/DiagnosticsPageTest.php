<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/FrontendTestServer.php';

use ForumRewrite\Host\DiagnosticsPage;
use ForumRewrite\ReadModel\ReadModelMetadata;

/**
 * Browser check (/diagnostics/): the front controller answers it from the request alone, as a
 * plain page with no site scripts, and its inline script adds the browser's lines (PF-20261210-F01).
 */
final class DiagnosticsPageTest
{
    public function testAnswersFromTheRequestAloneWithNoSiteScripts(): void
    {
        $root = sys_get_temp_dir() . '/v3-diagnostics-missing-' . bin2hex(random_bytes(6));
        $project = dirname(__DIR__);
        // Repository, database and static roots that don't exist: nothing but the request is read.
        $router = '<?php require ' . var_export($project . '/autoload.php', true) . '; (new \\ForumRewrite\\Host\\FrontController('
            . implode(',', array_map(static fn (string $path): string => var_export($path, true), [$project, $root . '/repo', $root . '/db', $root . '/html', $project . '/public']))
            . '))->handle($_SERVER["REQUEST_METHOD"], $_SERVER["REQUEST_URI"], $_COOKIE);';
        $server = new FrontendTestServer($router);
        try {
            [$status, $headers, $html] = $this->get($server->url . '/diagnostics/', [
                'User-Agent: Tester<b> & "Waterfox" 2022.11',
                'Accept-Language: en-GB,en;q=0.8',
                'Cookie: theme_hint=word97',
                'X-Forwarded-Proto: https',
            ]);
            assertSame(200, $status);
            assertSame('no-store', $headers['cache-control'] ?? null);
            assertSame('noindex', $headers['x-robots-tag'] ?? null);
            assertSame(false, isset($headers['set-cookie']), 'No cookie is set.');
            assertStringContains('<title>Browser check</title>', $html);
            $report = $this->report($html);
            assertStringContains("\nversion: " . ReadModelMetadata::repositoryHead($project) . "\n", $report);
            assertSame(1, preg_match('/^server time: \d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/m', $report));
            assertStringContains("connection: https\n", $report);
            assertStringContains("browser: Tester<b> & \"Waterfox\" 2022.11\n", $report);
            assertStringContains('Tester&lt;b&gt; &amp; &quot;Waterfox&quot;', $html, 'The browser string is escaped.');
            assertStringContains("accept language: en-GB,en;q=0.8\n", $report);
            assertStringContains("cookies sent: yes\n", $report);
            assertStringNotContains('word97', $html, 'Cookie values never show.');
            assertSame(true, str_ends_with($report, 'javascript: off or incompatible'), 'Without scripts the report says so.');
            $checks = $this->checks($html);
            assertSame('https', $checks['connection'] ?? null, 'The table shows the same lines as the report.');
            assertSame('<strong>off or incompatible</strong>', $checks['javascript'] ?? null, 'A value that says something is off is bold.');
            assertSame('yes', $checks['cookies sent'] ?? null);
            assertSame(substr_count($report, "\n") + 1, count($checks), 'One row per report line.');

            // Basic-first: no stylesheet and two inline scripts; no site scripts, worker or wasm.
            assertSame(0, preg_match('/<script[^>]+src=/', $html));
            assertSame(2, substr_count($html, '<script>'));
            assertSame(1, preg_match('/<form name="check"[^>]*>\s*<textarea [^>]*name="report"/', $html), 'Netscape draws a field only in a form.');
            assertSame(0, preg_match('/<link|<style|\sclass=/', $html), 'The page is unformatted.');
            assertSame(1, substr_count($html, ' style='), 'Only the table\'s wrap rule, so a long version cannot widen a phone\'s page.');
            foreach (['service_worker', 'pwa_registration', 'sql-wasm', 'serviceWorker.register', 'manifest'] as $absent) {
                assertStringNotContains($absent, $html, $absent);
            }
            assertStringContains('<a href="/offline/">Offline Reading</a>', $html);

            [$status, , $plain] = $this->get($server->url . '/diagnostics', ['User-Agent: plain']);
            assertSame(200, $status);
            $plainReport = $this->report($plain);
            assertStringContains("connection: http\n", $plainReport);
            assertStringContains("cookies sent: no\n", $plainReport);
            assertStringNotContains('accept language:', $plainReport, 'A header not sent leaves its line out.');

            [$status, , $body] = $this->get($server->url . '/diagnostics/', [], 'HEAD');
            assertSame(200, $status);
            assertSame('', $body);
            assertSame(false, is_dir($root), 'No state was created.');
        } finally {
            $server->close();
        }
    }

    public function testScriptAddsTheBrowserLinesAndCopy(): void
    {
        $html = DiagnosticsPage::render(dirname(__DIR__), ['HTTP_USER_AGENT' => 'Agent/1.0', 'HTTP_HOST' => 'example.test'], [], 1_796_000_000);
        assertSame(2, preg_match_all('/<script>(.*?)<\/script>/s', $html, $scripts));
        assertSame(1, preg_match('/data-theme-key="([^"]+)"/', $html, $themeKey));
        $result = $this->runScript($scripts[1], $this->report($html), $themeKey[1]);

        $lines = explode("\n", $result['value']);
        assertSame('site: example.test', $lines[0], 'The server lines come first, in order.');
        assertStringContains("javascript: on\n", $result['value']);
        assertStringNotContains('javascript: off', $result['value']);
        assertStringNotContains('full check:', $result['value'], 'The full check ran.');
        assertStringNotContains('browser seen by script:', $result['value'], 'Same browser string: no second line.');
        foreach ([
            'language: en-GB, en',
            'time zone: UTC (UTC+00:00)',
            'viewport: 1024x768',
            'screen: error: TypeError: screen is gone',
            'pixel ratio: 2',
            'color scheme: dark',
            'touch: no',
            'opened as: browser tab',
            'online: yes',
            'cookies enabled: yes',
            'local storage: works',
            'session storage: blocked (SecurityError)',
            'theme: word97',
            'browser key: none',
            'service worker: controls this page',
        ] as $line) {
            assertSame(true, in_array($line, $lines, true), $line . "\n" . $result['value']);
        }
        assertSame(1, preg_match('/^at: \d{4}-\d\d-\d\dT[\d:.]+Z$/m', $result['value']));
        assertSame(1, preg_match('/^missing features: (.*)$/m', $result['value'], $missing));
        assertStringContains('WebAssembly', $missing[1], 'Absent from the fake window.');
        assertStringNotContains('Promise', $missing[1]);
        assertStringNotContains('async functions', $missing[1]);
        assertSame(count($lines) + 1, $result['rows']);
        assertSame(count($lines), count($result['table']), 'The script redraws the table with every line.');
        foreach ($lines as $index => $line) {
            [$key, $value] = explode(': ', $line, 2);
            assertSame($key, $result['table'][$index][0]);
            $bold = in_array($key, ['cookies sent', 'session storage', 'screen', 'touch', 'missing features'], true);
            assertSame($bold ? '<strong>' . $value . '</strong>' : $value, $result['table'][$index][1], $line);
        }
        assertSame('Copied', $result['label']);
        assertSame($result['value'], $result['copiedText'], 'Copy takes the whole report.');
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    private function get(string $url, array $headers, string $method = 'GET'): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'ignore_errors' => true, 'timeout' => 20]]);
        $body = (string) file_get_contents($url, false, $context);
        $status = 0;
        $parsed = [];
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $line, $match) === 1) {
                $status = (int) $match[1];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $parsed, $body];
    }

    /** @return array<string, string> the server-drawn table, key => cell HTML */
    private function checks(string $html): array
    {
        assertSame(1, preg_match('/<tbody id="diagnostics-checks">(.*?)<\/tbody>/s', $html, $body));
        preg_match_all('/<tr><td nowrap>(.*?)<\/td><td>(.*?)<\/td><\/tr>/', $body[1], $rows, PREG_SET_ORDER);
        $checks = [];
        foreach ($rows as $row) {
            $checks[html_entity_decode($row[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')] = $row[2];
        }

        return $checks;
    }

    /** diagnostics.js is a syntax error in Netscape 3 and 4, so diagnostics_basic.js reports alone. */
    public function testBasicScriptReportsWhereTheFullScriptCannotRun(): void
    {
        $basic = (string) file_get_contents(dirname(__DIR__) . '/public/assets/diagnostics_basic.js');
        $code = (string) preg_replace(['#/\*.*?\*/#s', '/"[^"]*"/'], ['', '""'], $basic);
        assertSame(0, preg_match('/===|!==|\b(?:try|catch|throw|in|switch|do|const|let|typeof)\b|function\s*\(|=>|[\[\]`]|[=(,]\s*[{\/]/', $code, $match), 'Too new for Netscape 3: ' . ($match[0] ?? ''));

        $html = DiagnosticsPage::render(dirname(__DIR__), ['HTTP_USER_AGENT' => 'Mozilla/3.04Gold (Win95; I)', 'HTTP_HOST' => 'example.test'], [], 1_796_000_000);
        $harness = <<<'JS'
const vm = require('vm');
const [script, value] = JSON.parse(process.argv[1]);
const box = { value };
let timer = '';
const context = { document: { check: { report: box }, forms: [] }, navigator: { userAgent: 'Mozilla/3.04Gold (Win95; I)' }, setTimeout(code) { timer = code; } };
vm.createContext(context);
vm.runInContext('var window = this;\n' + script, context);
const handled = context.onerror('syntax error', '', 1);
vm.runInContext(timer, context);
process.stdout.write(JSON.stringify({ value: box.value, handled, later: context.onerror('another', '', 1) }));
JS;
        exec('node -e ' . escapeshellarg($harness) . ' ' . escapeshellarg(json_encode([$basic, $this->report($html)], JSON_THROW_ON_ERROR)) . ' 2>&1', $output, $exit);
        assertSame(0, $exit, implode("\n", $output));
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
        assertStringContains("site: example.test\n", $result['value'], 'The server lines stay.');
        assertStringContains("\njavascript: on\n", $result['value']);
        assertStringNotContains('browser seen by script:', $result['value'], 'Same browser string: no second line.');
        assertSame(true, str_ends_with($result['value'], "\nbasic features: none\nfull check: failed (syntax error)\ntimer: works"), $result['value']);
        assertSame(true, $result['handled'], 'No error popup.');
        assertSame(false, $result['later'], 'Any other error shows as usual.');
    }

    public function testFlaggedValues(): void
    {
        foreach (['off or incompatible', 'no', 'missing', 'blocked (SecurityError)', 'not supported', 'not available over http', 'error: TypeError: x'] as $value) {
            assertSame(true, DiagnosticsPage::flagged('any', $value), $value);
        }
        foreach (['on', 'yes', 'none', 'none sent', 'works', 'noted', 'supported, not controlling this page'] as $value) {
            assertSame(false, DiagnosticsPage::flagged('any', $value), $value);
        }
        assertSame(false, DiagnosticsPage::flagged('missing features', 'none'));
        assertSame(true, DiagnosticsPage::flagged('missing features', 'WebAssembly'));
    }

    private function report(string $html): string
    {
        assertSame(1, preg_match('/<textarea id="diagnostics-report"[^>]*>(.*?)<\/textarea>/s', $html, $match));

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param list<string> $scripts
     * @return array{value:string,rows:int,label:string,copiedText:string,table:list<array{0:string,1:string}>}
     */
    private function runScript(array $scripts, string $report, string $themeKey): array
    {
        $harness = <<<'JS'
const vm = require('vm');
const [scripts, report, themeKey] = JSON.parse(process.argv[1]);
const store = () => { const data = {}; return { setItem(k, v) { data[k] = String(v); }, getItem(k) { return k in data ? data[k] : null; }, removeItem(k) { delete data[k]; } }; };
const local = store();
local.setItem(themeKey, 'word97');
let copiedText = '';
const box = { value: report, rows: 0, focus() {}, select() {}, nextSibling: null, parentNode: { insertBefore(node) { box.inserted = node; } } };
const page = { getAttribute(name) { return name === 'data-theme-key' ? themeKey : null; } };
const element = (tag) => ({ tag, children: [], className: '', get firstChild() { return this.children[0] || null; },
  appendChild(child) { this.children.push(child); }, removeChild(child) { this.children.splice(this.children.indexOf(child), 1); } });
const tbody = element('tbody');
tbody.appendChild(element('tr'));
const html = (node) => node.nodeValue !== undefined ? node.nodeValue : (node.tag === 'strong' ? '<strong>' : '') + node.children.map(html).join('') + (node.tag === 'strong' ? '</strong>' : '');
const context = {
  setTimeout() {},
  document: {
    check: { report: box },
    documentElement: { clientWidth: 1, clientHeight: 1, classList: {} },
    querySelector() {},
    getElementById(id) { return id === 'diagnostics-report' ? box : id === 'diagnostics' ? page : id === 'diagnostics-checks' ? tbody : null; },
    createElement: element,
    createTextNode(text) { return { nodeValue: text }; },
  },
  navigator: {
    userAgent: 'Agent/1.0', languages: ['en-GB', 'en'], onLine: true, cookieEnabled: true, maxTouchPoints: 0,
    serviceWorker: { controller: {} },
    clipboard: { writeText(text) { copiedText = text; return { then(done) { done(); } }; } },
  },
  location: { protocol: 'https:' },
  innerWidth: 1024, innerHeight: 768, devicePixelRatio: 2,
  matchMedia(query) { return { matches: query.indexOf('dark') !== -1 }; },
  localStorage: local,
  addEventListener() {}, fetch() {}, indexedDB: {}, TextEncoder: function () {},
};
vm.createContext(context);
// Inside the context, so the errors are its own: blocked storage, a property that throws, no WebAssembly.
vm.runInContext("Object.defineProperty(globalThis, 'sessionStorage', { get: function () { var error = new Error('denied'); error.name = 'SecurityError'; throw error; } });"
  + "Object.defineProperty(globalThis, 'screen', { get: function () { throw new TypeError('screen is gone'); } });"
  + 'delete globalThis.WebAssembly;', context);
vm.runInContext('var window = globalThis;', context);
// As a page would: each script runs even if the one before stopped. The screen error stops the basic one.
for (const script of scripts) {
  try { vm.runInContext(script, context); } catch (error) { if (script !== scripts[0]) throw error; }
}
if (context.onerror !== null) throw new Error('The error handler is still set.');
const button = box.inserted.children[0];
button.onclick();
const table = tbody.children.map((tr) => [html(tr.children[0]), html(tr.children[1])]);
process.stdout.write(JSON.stringify({ value: box.value, rows: box.rows, label: button.firstChild.nodeValue, copiedText, table }));
JS;
        $command = 'TZ=UTC node -e ' . escapeshellarg($harness) . ' ' . escapeshellarg(json_encode([$scripts, $report, $themeKey], JSON_THROW_ON_ERROR));
        exec($command . ' 2>&1', $output, $code);
        if ($code !== 0) {
            throw new RuntimeException('diagnostics.js failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }
}
