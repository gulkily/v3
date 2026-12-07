<?php

declare(strict_types=1);

final class InvitationIssuanceTest
{
    public function testInvitationSignerBindsIdentityAcrossAsyncSigning(): void
    {
        exec('node ' . escapeshellarg(__DIR__ . '/browser/invite_signer_identity.cjs') . ' 2>&1', $output, $status);
        if ($status !== 0) throw new RuntimeException(implode("\n", $output));
        assertSame(0, $status);
    }

    public function testTargetedRedemptionAndRecovery(): void
    {
        exec('node ' . escapeshellarg(__DIR__ . '/browser/invite_redemption.cjs') . ' 2>&1', $output, $status);
        if ($status !== 0) throw new RuntimeException(implode("\n", $output));
        assertSame(0, $status);
    }

    public function testConnectYourAgentMakesOneInviteOnClick(): void
    {
        exec('node ' . escapeshellarg(__DIR__ . '/browser/connect_agent_invite.cjs') . ' 2>&1', $output, $status);
        assertSame(0, $status, implode("\n", $output));
    }

    public function testGeneratedQrAndCopyFallback(): void
    {
        exec('node ' . escapeshellarg(__DIR__ . '/browser/invitation_issuance.cjs') . ' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException(implode("\n", $output));
        }
        assertSame(0, $status);
    }

    /** @return array<string, mixed> */
    private function runScript(string $script): array
    {
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/invite_issuance.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Node helper execution failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testDestinationFieldIsVisibleOnlyWhenIncluded(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let ready = null;
const listeners = {};
const checkbox = {
  checked: false,
  attributes: {},
  addEventListener(type, listener) { listeners[type] = listener; },
  setAttribute(name, value) { this.attributes[name] = value; }
};
const destination = { disabled: false, value: '', dataset: { sourceDestination: '/threads/source?q=1#reply' }, addEventListener() {}, focus() {} };
const destinationFields = { hidden: false };
const link = { addEventListener() {}, select() {} };
const form = {
  elements: { include_destination: checkbox, destination },
  addEventListener() {},
  querySelector(selector) { return selector === '[data-role=invitation-destination-fields]' ? destinationFields : null; }
};
const root = {
  querySelector(selector) {
    if (selector === '[data-invitation-issue-form]') return form;
    if (selector === '[data-role=invitation-link]') return link;
    return null;
  }
};
global.window = { location: { origin: 'https://forum.test' } };
global.document = {
  addEventListener(type, listener) { if (type === 'DOMContentLoaded') ready = listener; },
  querySelector(selector) { return selector === '[data-invitation-page]' ? root : null; }
};
vm.runInThisContext(source);
ready();
const initial = { hidden: destinationFields.hidden, disabled: destination.disabled, expanded: checkbox.attributes['aria-expanded'] };
checkbox.checked = true;
listeners.change();
const prefilled = destination.value;
destination.value = "/edited";
const checked = { hidden: destinationFields.hidden, disabled: destination.disabled, expanded: checkbox.attributes['aria-expanded'] };
checkbox.checked = false;
listeners.change();
const unchecked = { hidden: destinationFields.hidden, disabled: destination.disabled, expanded: checkbox.attributes['aria-expanded'] };
checkbox.checked = true;
listeners.change();
process.stdout.write(JSON.stringify({ initial, checked, unchecked, prefilled, edited: destination.value }));
NODE);

        assertSame('/threads/source?q=1#reply', $result['prefilled']);
        assertSame('/edited', $result['edited']);
        assertSame(['hidden' => true, 'disabled' => true, 'expanded' => 'false'], $result['initial']);
        assertSame(['hidden' => false, 'disabled' => false, 'expanded' => 'true'], $result['checked']);
        assertSame(['hidden' => true, 'disabled' => true, 'expanded' => 'false'], $result['unchecked']);
    }

    public function testInviteTemplateProvidesAnUnfilteredDestinationMenu(): void
    {
        $template = file_get_contents(__DIR__ . '/../templates/pages/invites.php');

        assertStringContains('data-role="invitation-destination-fields" hidden', $template);
        assertStringContains('class="invitation-destination-input"', $template);
        assertStringContains('value="" data-source-destination=', $template);
        assertStringContains('data-role="invitation-destination-menu"', $template);
        assertStringContains('data-role="invitation-destination-options"', $template);
        assertStringContains('data-destination-value="/">Board', $template);
        assertStringContains('data-destination-value="/activity/">Activity', $template);
        assertStringContains('data-destination-value="/users/">Users', $template);
        assertStringContains('data-destination-value="/tools/">Tools', $template);
        assertSame(2, substr_count($template, '<article class="card"'));
    }

    public function testInvitePageStatesTheSiteGroupLinkSettings(): void
    {
        $render = static function (array $settings): string {
            $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            $destination = '';
            $siteDescription = '';
            $invitationReasons = [];
            $invitationSiteName = 'Test';
            extract($settings);
            ob_start();
            include __DIR__ . '/../templates/pages/invites.php';
            return (string) ob_get_clean();
        };

        $single = $render([]);
        assertStringContains('data-invite-max-redemptions="1" data-invite-days="30" data-invite-validity="30 days"', $single);
        assertStringContains('<p data-invite-intro="single">Anyone with this link can use the invite. Share it only with the intended recipient.', $single);
        assertStringContains('<p data-invite-intro="group" hidden>', $single);
        assertStringContains('Scan to join<span data-role="invite-people-caption"></span> · valid 30 days', $single);
        // Options → People, the composer's Options disclosure (templates/partials/composer.php).
        // Below Generate, in the composer's bottom tools row; the script validates People, so the form is novalidate.
        assertStringContains('<form data-invitation-issue-form novalidate>', $single);
        assertStringContains('<button type="submit">Generate invite link</button>
        <div class="compose-tools">
          <details class="compose-disclosure compose-tool compose-options invitation-options" data-compose-disclosure="invite">', $single);
        assertStringContains('<input type="number" name="max_redemptions" min="1" max="1000" step="1" inputmode="numeric" value="1" data-role', $single);
        assertStringContains('<span class="meta" data-role="compose-disclosure-summary"></span>', $single);

        $group = $render(['inviteMaxRedemptions' => 25, 'inviteDays' => 360]);
        assertStringContains('data-invite-max-redemptions="25" data-invite-days="360" data-invite-validity="1 year"', $group);
        assertStringContains('<p data-invite-intro="group">Anyone with this link can join, up to <span data-role="invite-people-count">25</span> people.', $group);
        assertStringContains('<p data-invite-intro="single" hidden>', $group);
        assertStringContains('Scan to join<span data-role="invite-people-caption"> · up to 25 people</span> · valid 1 year', $group);
        assertStringContains('value="25" data-role="invite-max-redemptions"', $group);
        assertStringContains('<span class="meta" data-role="compose-disclosure-summary">Up to 25 people</span>', $group);
    }

    public function testInviteQrShowsAPitchForThePersonScanning(): void
    {
        $template = file_get_contents(__DIR__ . '/../templates/pages/invites.php');
        $qrBlock = substr($template, strpos($template, 'data-role="invitation-qr"'));

        assertStringContains('class="invitation-qr-pitch"', $qrBlock);
        assertStringContains("You're invited to <?= \$e(\$invitationSiteName) ?>", $qrBlock);
        assertStringContains('<?= $e($siteDescription) ?>', $qrBlock);
        assertStringContains('foreach ($invitationReasons as $reason)', $qrBlock);

        $profile = \ForumRewrite\SiteProfileRegistry::all()['zenmemes'];
        assertSame(3, count(\ForumRewrite\ProfilePresentationContent::invitationReasons($profile)));
        assertSame([], \ForumRewrite\ProfilePresentationContent::invitationReasons(\ForumRewrite\SiteProfileRegistry::all()['qdb']));

        $styles = file_get_contents(__DIR__ . '/../public/assets/invitations.css');
        assertStringContains('.invitation-qr:not([hidden]) {', $styles);
        assertStringContains('width: 11rem;', $styles);
    }

    public function testInlineDestinationChooserUsesEqualInputInsets(): void
    {
        $styles = file_get_contents(__DIR__ . '/../public/assets/invitations.css');

        assertStringContains('inset: 0.35rem 0.35rem 0.35rem auto;', $styles);
        assertStringContains('.invitation-destination-input > input {', $styles);
        assertStringContains('height: 100%;', $styles);
    }

    public function testWord97InviteNavigationUsesAPersonAndPlusIcon(): void
    {
        $styles = file_get_contents(__DIR__ . '/../public/assets/theme-nav-icons.css');

        assertStringContains(':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"]) .nav-link[href="/invites/"]::before', $styles);
        assertStringContains("width='2' height='1' fill='%23000080'", $styles);
        assertStringContains("fill='%23008000'", $styles);
    }

    public function testSharedNavIconsCoverEveryNavigationDestinationForBothThemes(): void
    {
        $styles = (string) file_get_contents(__DIR__ . '/../public/assets/theme-nav-icons.css');
        $scope = ':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"])';

        $navSelectors = [
            '[href="/lobby/"]', '[href^="/profiles/"]', '[href^="/messages"]', '[href="/tags/"]',
            '[href="/latest"]', '[href="/top"]', '[href="/leetness"]', '[href="/random"]',
            '[href="/add"]', '[href="/search"]',
        ];
        foreach ($navSelectors as $selector) {
            assertStringContains($scope . ' .nav-link' . $selector . '::before', $styles);
        }
        foreach (['/activity/', '/forte', '/offline/', '/docs/', '/tools/outbox/', '/tools/feature-flags/'] as $href) {
            assertStringContains($scope . ' .tools-nav .nav-link[href="' . $href . '"]::before', $styles);
        }
    }

    public function testDestinationSuggestionsIncludeCuratedAndValidSourceLocations(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
function suggestionsFor(value) {
  let ready = null;
  const listeners = {};
  const checkbox = { checked: false, addEventListener(type, listener) { listeners[type] = listener; }, setAttribute() {} };
  const destination = { disabled: false, value: '', dataset: { sourceDestination: value }, addEventListener() {}, focus() { this.focused = true; } };
  const destinationFields = { hidden: false };
  const menu = { open: false };
  const optionListeners = {};
  const options = {
    values: ['/', '/activity/', '/users/', '/tools/'],
    querySelectorAll() { return this.values.map((item) => ({ dataset: { destinationValue: item } })); },
    appendChild(option) { this.values.push(option.dataset.destinationValue); },
    addEventListener(type, listener) { optionListeners[type] = listener; }
  };
  const link = { addEventListener() {}, select() {} };
  const form = {
    elements: { include_destination: checkbox, destination },
    addEventListener() {},
    querySelector(selector) {
      if (selector === '[data-role=invitation-destination-fields]') return destinationFields;
      if (selector === '[data-role=invitation-destination-menu]') return menu;
      if (selector === '[data-role=invitation-destination-options]') return options;
      return null;
    }
  };
  const root = {
    querySelector(selector) {
      if (selector === '[data-invitation-issue-form]') return form;
      if (selector === '[data-role=invitation-link]') return link;
      return null;
    }
  };
  const document = {
    addEventListener(type, listener) { if (type === 'DOMContentLoaded') ready = listener; },
    querySelector(selector) { return selector === '[data-invitation-page]' ? root : null; },
    createElement() { return { dataset: {} }; }
  };
  vm.runInNewContext(source, { window: { location: { origin: 'https://forum.test' } }, document, console });
  ready();
  menu.open = true;
  optionListeners.click({ target: { closest() { return { dataset: { destinationValue: '/users/' } }; } } });
  return { values: options.values, selected: destination.value, menuOpen: menu.open, focused: destination.focused === true };
}
process.stdout.write(JSON.stringify({ valid: suggestionsFor('/threads/root-001'), external: suggestionsFor('https://example.test/'), fragment: suggestionsFor('/threads/root-001#reply-1') }));
NODE);

        assertSame(['/', '/activity/', '/users/', '/tools/', '/threads/root-001'], $result['valid']['values']);
        assertSame(['/', '/activity/', '/users/', '/tools/'], $result['external']['values']);
        assertSame(['/', '/activity/', '/users/', '/tools/', '/threads/root-001#reply-1'], $result['fragment']['values']);
        assertSame('/users/', $result['valid']['selected']);
        assertSame(false, $result['valid']['menuOpen']);
        assertSame(true, $result['valid']['focused']);
    }

    public function testOnlySuccessfulInvitationsRememberValidLocalDestinations(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
async function issue(finalStatus, storageUnavailable) {
  let ready = null;
  const listeners = {};
  const storage = {
    value: JSON.stringify(['/activity/', '/activity/', 'https://example.test/']), writes: 0,
    getItem() { if (storageUnavailable) throw new Error('unavailable'); return this.value; },
    setItem(key, value) { if (storageUnavailable) throw new Error('unavailable'); this.writes += 1; this.value = value; }
  };
  const checkbox = { checked: true, addEventListener(type, listener) { listeners[type] = listener; }, setAttribute() {} };
  const destination = { disabled: false, value: '/threads/new', dataset: {}, addEventListener() {}, focus() {} };
  const destinationFields = { hidden: false };
  const menu = { open: false };
  const options = { querySelectorAll() { return []; }, appendChild() {}, addEventListener() {} };
  const feedback = { hidden: true, textContent: '', dataset: {} };
  const result = { hidden: true };
  const link = { value: '', addEventListener() {}, select() {} };
  const form = {
    elements: { include_destination: checkbox, destination },
    addEventListener(type, listener) { listeners[type] = listener; },
    querySelector(selector) {
      if (selector === '[data-role=invitation-destination-fields]') return destinationFields;
      if (selector === '[data-role=invitation-destination-menu]') return menu;
      if (selector === '[data-role=invitation-destination-options]') return options;
      return null;
    }
  };
  const root = {
    querySelector(selector) {
      if (selector === '[data-invitation-issue-form]') return form;
      if (selector === '[data-role=invitation-feedback]') return feedback;
      if (selector === '[data-role=invitation-result]') return result;
      if (selector === '[data-role=invitation-link]') return link;
      return null;
    }
  };
  const document = {
    addEventListener(type, listener) { if (type === 'DOMContentLoaded') ready = listener; },
    querySelector(selector) { return selector === '[data-invitation-page]' ? root : null; },
    createElement() { return { dataset: {} }; }
  };
  const context = {
    window: {
      location: { origin: 'https://forum.test' }, localStorage: storage,
      PrivateSiteAuth: { async authenticate() { return { status: 'approved', identityId: 'openpgp:test' }; } },
      ForumBrowserSigning: { async ensureActionIdentity() {}, async signCanonicalRecord() { return 'signature'; } }
    },
    document,
    crypto: { getRandomValues(bytes) { bytes.fill(1); }, subtle: { async digest() { return new Uint8Array(32).buffer; } } },
    TextEncoder,
    URLSearchParams,
    fetch: async function() {
      return { json: async function() {
        return finalStatus === 'prepare-error'
          ? { status: 'error', error: 'unable' }
          : { status: finalStatus, canonical_record: 'Author-Identity-ID: openpgp:test', prepare_token: 'token', post_id: 'post', record_path: 'path' };
      } };
    },
    console
  };
  vm.runInNewContext(source, context);
  ready();
  await listeners.submit({ preventDefault() {} });
  return { stored: storage.value, writes: storage.writes, resultHidden: result.hidden };
}
(async function() {
  process.stdout.write(JSON.stringify({ success: await issue('ok', false), failed: await issue('error', false), unavailable: await issue('ok', true) }));
}()).catch((error) => { console.error(error); process.exit(1); });
NODE);

        assertSame('["/threads/new","/activity/"]', $result['success']['stored']);
        assertSame(1, $result['success']['writes']);
        assertSame(false, $result['success']['resultHidden']);
        assertSame(0, $result['failed']['writes']);
        assertSame(true, $result['failed']['resultHidden']);
        assertSame(0, $result['unavailable']['writes']);
        assertSame(false, $result['unavailable']['resultHidden']);
    }

    public function testIssuedInviteHidesIssuerControlsUntilNewInvite(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
(async function() {
  let ready = null;
  const listeners = {};
  const clicks = {};
  const node = (extra) => Object.assign({ hidden: false, addEventListener(type, listener) { clicks[this.name] = listener; } }, extra);
  const checkbox = { checked: false, addEventListener() {}, setAttribute() {} };
  const destination = { disabled: true, value: '', dataset: {}, addEventListener() {}, focus() {} };
  const options = { querySelectorAll() { return []; }, appendChild() {}, addEventListener() {} };
  const feedback = { hidden: true, textContent: '', dataset: {} };
  const result = { hidden: true };
  const link = { value: '', addEventListener() {}, select() {} };
  const setup = node({ name: 'setup' });
  const revoke = node({ name: 'revoke' });
  const newInvite = node({ name: 'new' });
  const issueButton = { disabled: false, textContent: 'Generate invite link', focused: false, focus() { this.focused = true; } };
  const form = {
    elements: { include_destination: checkbox, destination },
    addEventListener(type, listener) { listeners[type] = listener; },
    querySelector(selector) {
      if (selector === '[data-role=invitation-destination-options]') return options;
      if (selector === 'button[type="submit"]') return issueButton;
      return null;
    }
  };
  const root = {
    querySelector(selector) {
      return {
        '[data-invitation-issue-form]': form, '[data-role=invitation-feedback]': feedback,
        '[data-role=invitation-result]': result, '[data-role=invitation-link]': link,
        '[data-role=invitation-setup]': setup, '[data-role=invitation-revoke]': revoke,
        '[data-action=new-invitation]': newInvite
      }[selector] || null;
    }
  };
  const document = {
    addEventListener(type, listener) { if (type === 'DOMContentLoaded') ready = listener; },
    querySelector(selector) { return selector === '[data-invitation-page]' ? root : null; },
    createElement() { return { dataset: {} }; }
  };
  vm.runInNewContext(source, {
    window: {
      location: { origin: 'https://forum.test' }, localStorage: { getItem() { return '[]'; }, setItem() {} },
      PrivateSiteAuth: { async authenticate() { return { status: 'approved', identityId: 'openpgp:test' }; } },
      ForumBrowserSigning: { async ensureActionIdentity() {}, async signCanonicalRecord() { return 'signature'; } }
    },
    document,
    crypto: { getRandomValues(bytes) { bytes.fill(1); }, subtle: { async digest() { return new Uint8Array(32).buffer; } } },
    TextEncoder, URLSearchParams,
    fetch: async function() { return { json: async function() { return { status: 'ok', canonical_record: 'Author-Identity-ID: openpgp:test' }; } }; },
    console
  });
  ready();
  await listeners.submit({ preventDefault() {} });
  const issued = { result: result.hidden, setup: setup.hidden, revoke: revoke.hidden, link: link.value !== '' };
  clicks.new();
  const reset = { result: result.hidden, setup: setup.hidden, revoke: revoke.hidden, link: link.value, focused: issueButton.focused };
  process.stdout.write(JSON.stringify({ issued, reset }));
}()).catch((error) => { console.error(error); process.exit(1); });
NODE);

        assertSame(['result' => false, 'setup' => true, 'revoke' => true, 'link' => true], $result['issued']);
        assertSame(['result' => true, 'setup' => false, 'revoke' => false, 'link' => '', 'focused' => true], $result['reset']);

        $template = file_get_contents(__DIR__ . '/../templates/pages/invites.php');
        assertStringContains('<input id="invite-link" type="text"', $template);
        // The caption's people count and validity come from the site settings (rendered in testInvitePageStatesTheSiteGroupLinkSettings).
        assertStringContains('<figcaption>Scan to join', $template);
        assertSame(true, strpos($template, 'data-role="invitation-qr"') < strpos($template, 'data-role="invitation-link"'));
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

if (!function_exists('assertStringContains')) {
    function assertStringContains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Expected to find {$needle}.");
        }
    }
}
