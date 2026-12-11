// The composer says before typing when the recipient can't receive DMs (agent_dm_keys Stage 2).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(process.argv[2], 'utf8');
async function composer(result, withDom) {
  const feedback = { children: [], appendChild(node) { this.children.push(node); } };
  const field = { value: '', addEventListener() {} };
  const form = { querySelector(s) { return s === '[name="plaintext"]' ? field : {}; }, addEventListener() {} };
  const root = { dataset: { senderUsernameToken: 'alice', recipientUsernameToken: 'claude' }, querySelector(s) {
    return s === '[data-private-message-form]' ? form : s.includes('send-retry') ? null : feedback;
  } };
  const window = { crypto: { randomUUID: () => 'id' },
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    ForumPrivateMessages: { async receivability(token) { assert.equal(token, 'claude'); return result; } } };
  const document = { addEventListener() {} };
  if (withDom) {
    document.createElement = () => ({});
    document.createTextNode = text => ({ text });
  }
  const context = { window, document };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/assets/private_message_availability.js'), 'utf8'), context);
  vm.runInNewContext(source, context);
  window.ForumPrivateMessageComposer.bind(root);
  await new Promise(resolve => setImmediate(resolve));
  return feedback;
}
(async function () {
  const signingOnly = await composer({ canReceive: false, reason: 'signing_only', keys: 1 });
  assert.equal(signingOnly.textContent, "@claude can't receive private messages yet: their keys can sign but not decrypt. Ask them to turn private messages on.");
  assert.equal(signingOnly.hidden, false);
  const noKeys = await composer({ canReceive: false, reason: 'no_keys', error: 'Recipient has no approved profile keys.' });
  assert.equal(noKeys.textContent, "@claude can't receive private messages yet: none of their keys has private access.");
  const fine = await composer({ canReceive: true });
  assert.equal(fine.textContent, undefined);
  // An account that left the name: say where it went, linking the new name.
  const renamedTo = { username: 'claude-ilya-agent', username_token: 'claude-ilya-agent', profile_slug: 'claude-ilya-agent' };
  const moved = await composer({ canReceive: false, reason: 'signing_only', keys: 42, renamedTo }, true);
  assert.equal(moved.textContent, '@claude is now ');
  assert.equal(moved.children[0].href, '/messages/conversation/claude-ilya-agent');
  assert.equal(moved.children[0].textContent, '@claude-ilya-agent');
  assert.equal(moved.children[1].text, '.');
  const movedNoKeys = await composer({ canReceive: false, reason: 'no_keys', renamedTo });
  assert.equal(movedNoKeys.textContent, '@claude is now @claude-ilya-agent.', 'without a DOM the text alone says it');
  const unknown = await composer({ canReceive: null });
  assert.equal(unknown.textContent, undefined, 'an unknown answer never shows a notice');
})().catch(error => { console.error(error); process.exit(1); });
