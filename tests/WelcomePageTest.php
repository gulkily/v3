<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/FrontendTestServer.php';

use ForumRewrite\Host\WelcomePage;

/**
 * Welcome page (/welcome/): plain HTML for every browser, answered without the repository or
 * database. Its inline script offers Continue to browsers that can run the full site and tells
 * older ones, such as IE6, that a version for them is under construction.
 */
final class WelcomePageTest
{
    public function testAnswersWithNoRepositoryOrDatabaseAndTheSamePageForEveryone(): void
    {
        $root = sys_get_temp_dir() . '/v3-welcome-missing-' . bin2hex(random_bytes(6));
        $project = dirname(__DIR__);
        $router = '<?php require ' . var_export($project . '/autoload.php', true) . '; (new \\ForumRewrite\\Host\\FrontController('
            . implode(',', array_map(static fn (string $path): string => var_export($path, true), [$project, $root . '/repo', $root . '/db', $root . '/html', $project . '/public']))
            . '))->handle($_SERVER["REQUEST_METHOD"], $_SERVER["REQUEST_URI"], $_COOKIE);';
        $server = new FrontendTestServer($router);
        try {
            [$status, $headers, $html] = $this->get($server->url . '/welcome/', 'Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.1)', 'theme_hint=word97');
            assertSame(200, $status);
            assertStringNotContains('Set-Cookie', $headers);
            [, , $modern] = $this->get($server->url . '/welcome', 'Mozilla/5.0 Firefox/140.0');
            assertSame($html, $modern, 'The server sends one page; the browser decides the rest.');
            [$status, , $body] = $this->get($server->url . '/welcome/', 'plain', '', 'HEAD');
            assertSame(200, $status);
            assertSame('', $body);
            assertSame(false, is_dir($root), 'No state was created.');
        } finally {
            $server->close();
        }
    }

    public function testReadsWellWithNoScriptsOrStyles(): void
    {
        $html = WelcomePage::render(dirname(__DIR__));
        $plain = (string) preg_replace('/<script.*?<\/script>/s', '', $html);
        assertStringContains('<h1>Welcome to ', $plain);
        assertSame(1, substr_count($plain, '<li>'), 'Only the connection is known without scripts.');
        assertStringContains('<li>Connection works</li>', $plain);
        assertStringNotContains('under construction', $plain, 'Nothing was checked, so nothing is claimed.');
        foreach (['/home/' => 'Full site', '/diagnostics/' => 'Browser check', '/llms.txt' => 'For agents'] as $href => $label) {
            assertStringContains('<a href="' . $href . '">' . $label . '</a>', $plain);
        }
        assertSame(0, preg_match('/<link|<style|\sclass=|\shidden|<script[^>]+src=/', $html), 'Plain page, one inline script.');
        assertSame(1, substr_count($html, '<script'));
    }

    public function testNamesTheSiteAsItsOwnTitleDoes(): void
    {
        putenv('FORUM_SITE_ID=zenmemes');
        try {
            assertStringContains('<h1>Welcome to ZenMemes</h1>', WelcomePage::render(dirname(__DIR__)));
        } finally {
            putenv('FORUM_SITE_ID');
        }
    }

    public function testOldBrowsersAreToldTheirVersionIsUnderConstruction(): void
    {
        foreach (['IE6 and IE7' => [false, false], 'IE8' => [true, false]] as $browser => [$selectors, $listeners]) {
            $result = $this->runScript($selectors, $listeners);
            assertSame(['Connection works', 'A version for this browser is under construction'], $result['checks'], $browser);
            assertSame(['Full site', 'Browser check'], $result['links'], $browser . ' keeps the plain link in');
            assertSame(null, $result['went'], $browser);
        }
    }

    public function testCapableBrowsersGetContinueWhichOpensTheFullSite(): void
    {
        $result = $this->runScript(true, true);
        assertSame(['Connection works', 'Browser works'], $result['checks']);
        assertSame(['Continue', 'Browser check'], $result['links']);
        assertSame('/home/', $result['went']);
    }

    public function testScriptAvoidsSyntaxAndMethodsThatIe6Lacks(): void
    {
        $code = (string) preg_replace('/\/\*.*?\*\//s', '', (string) file_get_contents(dirname(__DIR__) . '/public/assets/welcome.js'));
        foreach (['/=>/', '/\b(?:const|let|class|async|await)\b/', '/`/', '/,\s*[)\]}]/', '/\.(?:forEach|map|textContent|classList|dataset|remove|append|trim)\b/', '/\.(?:default|delete|catch|class)\b/'] as $pattern) {
            assertSame(0, preg_match($pattern, $code), $pattern);
        }
    }

    /** @return array{0:int,1:string,2:string} */
    private function get(string $url, string $browser, string $cookie = '', string $method = 'GET'): array
    {
        $header = 'User-Agent: ' . $browser . ($cookie === '' ? '' : "\r\nCookie: " . $cookie);
        $context = stream_context_create(['http' => ['method' => $method, 'header' => $header, 'ignore_errors' => true, 'timeout' => 20]]);
        $body = (string) file_get_contents($url, false, $context);
        $headers = $http_response_header ?? [];
        preg_match('#^HTTP/\S+ (\d+)#', $headers[0] ?? '', $match);

        return [(int) ($match[1] ?? 0), implode("\n", $headers), $body];
    }

    /**
     * Runs welcome.js against a small page that has only what the browser would have, and presses Continue.
     *
     * @return array{checks:list<string>,links:list<string>,went:?string}
     */
    private function runScript(bool $selectors, bool $listeners): array
    {
        $harness = <<<'JS'
const vm = require('vm');
const [script, selectors, listeners] = JSON.parse(process.argv[1]);
const element = (tag, words) => ({ tag, style: {}, children: words === undefined ? [] : [{ nodeValue: words }], parentNode: null,
  appendChild(child) { child.parentNode = this; this.children.push(child); },
  insertBefore(child, before) { child.parentNode = this; this.children.splice(this.children.indexOf(before), 0, child); },
  removeChild(child) { this.children.splice(this.children.indexOf(child), 1); } });
const words = (node) => node.nodeValue !== undefined ? node.nodeValue : node.children.map(words).join('');
const find = (node, tags) => (node.children || []).flatMap((child) => tags.includes(child.tag) ? [child] : find(child, tags));
const body = element('body');
const checks = element('ul'); checks.appendChild(element('li', 'Connection works'));
const links = element('p'); const full = element('span');
full.appendChild(element('a', 'Full site')); links.appendChild(full); links.appendChild(element('a', 'Browser check'));
body.appendChild(checks); body.appendChild(links);
const ids = { 'welcome-checks': checks, 'welcome-links': links, 'welcome-full': full };
const context = { location: {}, document: { getElementById: (id) => ids[id] || null, createElement: (tag) => element(tag), createTextNode: (text) => ({ nodeValue: text }) } };
if (selectors) context.document.querySelector = () => null;
if (listeners) context.addEventListener = () => {};
vm.createContext(context);
vm.runInContext('var window = this;\n' + script, context);
const button = find(body, ['button'])[0];
if (button) button.onclick();
process.stdout.write(JSON.stringify({ checks: checks.children.map(words), links: find(body, ['button', 'a']).map(words), went: context.location.href || null }));
JS;
        $script = (string) file_get_contents(dirname(__DIR__) . '/public/assets/welcome.js');
        exec('node -e ' . escapeshellarg($harness) . ' ' . escapeshellarg(json_encode([$script, $selectors, $listeners], JSON_THROW_ON_ERROR)) . ' 2>&1', $output, $code);
        if ($code !== 0) {
            throw new RuntimeException('welcome.js failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }
}
