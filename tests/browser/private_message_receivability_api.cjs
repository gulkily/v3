// receivability() passes renamed_to from the recipient-keys answer through to the composer.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(process.argv[2], 'utf8');
async function receivability(status, payload) {
  const window = { ForumPrivateMessageAvailability: { async request() { return { ok: status === 200, async json() { return payload; } }; } } };
  vm.runInNewContext(source, { window, document: { addEventListener() {} }, console });
  return window.ForumPrivateMessages.receivability('claude');
}
(async function () {
  const renamed_to = { username: 'claude-ilya-agent', username_token: 'claude-ilya-agent', profile_slug: 'claude-ilya-agent' };
  const signingOnly = await receivability(200, { status: 'ok', keys: [{ can_encrypt: false }], renamed_to });
  assert.equal(signingOnly.reason, 'signing_only');
  assert.equal(signingOnly.renamedTo.username_token, 'claude-ilya-agent');
  const noKeys = await receivability(400, { status: 'error', error: 'Recipient has no approved profile keys.', renamed_to });
  assert.equal(noKeys.reason, 'no_keys');
  assert.equal(noKeys.renamedTo.username_token, 'claude-ilya-agent');
  const plain = await receivability(200, { status: 'ok', keys: [{ can_encrypt: false }] });
  assert.equal(plain.renamedTo, undefined);
})().catch(error => { console.error(error); process.exit(1); });
