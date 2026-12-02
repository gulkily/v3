// Connect your agent's one-click invite (connect_agent.js over the shared
// issuer in invite_issuance.js), with the browser and server stubbed.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const { webcrypto } = require('node:crypto');
const assets = path.resolve(__dirname, '../../public/assets');

function connectPage(state = {}) {
  const node = (extra = {}) => ({ hidden: false, disabled: false, open: false, textContent: '', listeners: {},
    addEventListener(name, fn) { (this.listeners[name] ||= []).push(fn); },
    setAttribute() {}, focus() {}, ...extra });
  const template = 'Please read https://forum.test/llms.txt and join Forum as my agent with this invite link: {invite}\nUse the username {human}-<your model>-agent, keep your key so you can come back, and post a short hello there saying you work for {human}.';
  const source = node({ textContent: template });
  const promptBox = node({ hidden: true, querySelector: s => s === '[data-copy-prompt-source]' ? source : null });
  const nodes = {
    '[data-action=make-agent-invite]': node({ textContent: 'Make an invite for my agent' }),
    '[data-role=agent-invite-status]': node({ hidden: true }),
    '[data-role=agent-invite-details]': node({ hidden: true }),
    '[data-role=agent-invite-details-text]': node(),
    '[data-action=copy-agent-invite-details]': node(),
    '[data-role=agent-invite-prompt]': promptBox,
  };
  const root = { querySelector: s => nodes[s] || null };
  const document = node({ querySelector: s => s === '[data-agent-invite]' ? root : null });
  const calls = [];
  const storage = { forum_pki_username: state.username ?? 'ilyag' };
  const window = { location: { origin: 'https://forum.test' },
    localStorage: { getItem: k => storage[k] ?? null },
    PrivateSiteAuth: { async authenticate() { return { status: 'approved', identityId: 'openpgp:test' }; } },
    ForumBrowserSigning: { async ensureActionIdentity() {}, async signCanonicalRecord() { return 'signature'; } } };
  const sandbox = { window, document, crypto: webcrypto, TextEncoder, URLSearchParams, AbortController, setTimeout, clearTimeout,
    navigator: { onLine: true, userAgent: 'test', clipboard: { async writeText() {} } },
    fetch: async (endpoint, options) => {
      calls.push({ endpoint, values: new URLSearchParams(options.body) });
      if (endpoint === '/api/inspect_invitation') return { json: async () => ({ status: 'ok', state: 'available' }) };
      if (endpoint === '/api/create_prepared_invitation' && state.lost-- > 0) throw Error('connection lost');
      if (endpoint === '/api/prepare_invitation' && state.refuse) return { json: async () => ({ status: 'error', error: 'Not approved.' }) };
      return { json: async () => ({ status: 'ok', canonical_record: 'Author-Identity-ID: openpgp:test', prepare_token: 't', post_id: 'p', record_path: 'r' }) };
    } };
  vm.createContext(sandbox);
  vm.runInContext(fs.readFileSync(path.join(assets, 'invite_issuance.js'), 'utf8'), sandbox);
  vm.runInContext(fs.readFileSync(path.join(assets, 'connect_agent.js'), 'utf8'), sandbox);
  document.listeners.DOMContentLoaded.forEach(fn => fn());
  const button = nodes['[data-action=make-agent-invite]'];
  return { calls, source, promptBox, button, status: nodes['[data-role=agent-invite-status]'],
    details: nodes['[data-role=agent-invite-details]'], detailsText: nodes['[data-role=agent-invite-details-text]'],
    click: () => Promise.all(button.listeners.click.map(fn => fn())) };
}

const count = (page, endpoint) => page.calls.filter(call => call.endpoint === endpoint).length;

async function main() {
  // Loading the page makes nothing; one click makes one 7-day invite and fills the prompt.
  const page = connectPage();
  assert.equal(page.calls.length, 0);
  assert.equal(page.promptBox.hidden, true);
  await page.click();
  assert.equal(count(page, '/api/prepare_invitation'), 1);
  assert.equal(count(page, '/api/create_prepared_invitation'), 1);
  const prepared = page.calls.find(call => call.endpoint === '/api/prepare_invitation').values;
  assert.equal(prepared.get('action'), 'issue');
  const days = (Date.parse(prepared.get('expires_at')) - Date.now()) / 86400000;
  assert.ok(days > 6.9 && days <= 7, 'expires in 7 days');
  assert.match(page.source.textContent, /with this invite link: https:\/\/forum\.test\/lobby\/#invite=[0-9a-f]{32}\nUse the username ilyag-<your model>-agent, .* you work for ilyag\.$/);
  assert.equal(page.promptBox.hidden, false);
  assert.equal(page.button.hidden, true);
  assert.equal(page.status.textContent, 'Invite ready. It works once and expires in 7 days.');

  // A lost finalization is checked, not redone; the button says so.
  const lost = connectPage({ lost: 1 });
  await lost.click();
  assert.equal(lost.button.textContent, 'Check invitation');
  assert.equal(lost.promptBox.hidden, true);
  assert.equal(lost.details.hidden, false);
  assert.equal(lost.details.open, false);
  assert.match(lost.detailsText.textContent, /^Step: invite finalize\nError: Error: Could not confirm/);
  await lost.click();
  assert.equal(count(lost, '/api/create_prepared_invitation'), 1, 'no second invite');
  assert.equal(count(lost, '/api/inspect_invitation'), 1);
  assert.equal(lost.promptBox.hidden, false);
  const token = lost.calls.find(call => call.endpoint === '/api/inspect_invitation').values.get('invite_token');
  assert.ok(lost.source.textContent.includes('#invite=' + token));

  // A refusal shows the server's message with Details, and the button stays.
  const refused = connectPage({ refuse: true });
  await refused.click();
  assert.equal(refused.status.textContent, 'Not approved.');
  assert.match(refused.detailsText.textContent, /^Step: invite prepare\n/);
  assert.equal(refused.button.textContent, 'Make an invite for my agent');
  assert.equal(count(refused, '/api/create_prepared_invitation'), 0);

  // Without a saved username the prompt keeps a fill-in name.
  const unnamed = connectPage({ username: 'guest' });
  await unnamed.click();
  assert.match(unnamed.source.textContent, /Use the username myname-<your model>-agent/);
  console.log('connect agent invite: ok');
}

main().catch(error => { console.error(error); process.exit(1); });
