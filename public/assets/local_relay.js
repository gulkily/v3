// In a connected local development copy (./v3 start, then Connect): send messages through the
// copy's source via the /local/remote relay. The browser signs each sign-in challenge and does
// all encryption; the relay only carries signatures and ciphertext. Present only on pages that
// carry data-local-source and data-local-token (server-rendered on loopback, connected copies).
(function () {
  'use strict';
  var RELAY_TIMEOUT_MS = window.__forumLocalRelayTimeoutMs || 30000;
  var KEYS_TIMEOUT_MS = window.__forumLocalKeysTimeoutMs || 10000; // then the copy's own keys, re-encrypted later

  function config() {
    var node = document.querySelector('[data-local-source][data-local-token]');
    return node ? { source: node.dataset.localSource, token: node.dataset.localToken } : null;
  }
  function stored(name) { try { return String(localStorage.getItem(name) || ''); } catch (_) { return ''; } }
  function identityId() { return 'openpgp:' + stored('forum_pki_fingerprint').toLowerCase(); }
  function host() {
    var settings = config();
    try { return settings ? new URL(settings.source).host : 'the source'; } catch (_) { return 'the source'; }
  }

  function failure(message, details) {
    var error = new Error(message);
    error.details = details;
    return error;
  }

  function request(fields, timeoutMs) {
    var settings = config();
    if (!settings) return Promise.reject(failure('This copy is not connected.', { step: 'local send: ' + fields.action }));
    var step = 'local send: ' + fields.action, started = Date.now();
    var limit = timeoutMs || RELAY_TIMEOUT_MS;
    var controller = window.AbortController ? new AbortController() : null;
    var timer = controller ? window.setTimeout(function () { controller.abort(); }, limit) : null;
    var details = function (extra) {
      return Object.assign({ step: step, waited_ms: Date.now() - started, source: settings.source, key: identityId() }, extra || {});
    };
    return fetch('/local/remote', {
      method: 'POST', credentials: 'same-origin', signal: controller ? controller.signal : undefined,
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(Object.assign({ token: settings.token, source: settings.source, identity_id: identityId() }, fields)).toString()
    }).then(function (response) {
      return response.json().catch(function () {
        throw failure('The local server sent an unexpected response.', details({ error: 'HTTP ' + response.status + ' without JSON' }));
      });
    }, function (error) {
      throw failure(error.name === 'AbortError' ? host() + ' did not answer within ' + Math.round(limit / 1000) + ' seconds.'
        : 'The local server could not be reached. Check that ./v3 start is still running.', details({ error: error.name + ': ' + error.message }));
    }).then(function (result) {
      if (result.status !== 'ok') throw failure(result.error || 'The request failed.', details(Object.assign({ error: result.error || 'refused' }, result.details || {})));
      return result;
    }).finally(function () { if (timer) window.clearTimeout(timer); });
  }

  function openpgp() {
    if (!window.__forumOpenPgpLoader) return Promise.reject(failure('Encryption is unavailable. Reload the page.', { step: 'local send: openpgp' }));
    return window.__forumOpenPgpLoader.load();
  }
  function privateKey(api) { return api.readPrivateKey({ armoredKey: stored('forum_pki_private_key') }); }

  // Every relayed call to the source signs in with a fresh challenge, signed here.
  function signed(fields, timeoutMs) {
    return request({ action: 'challenge' }, timeoutMs).then(function (challenge) {
      return openpgp().then(function (api) {
        return privateKey(api).then(function (key) {
          return api.createMessage({ text: String(challenge.challenge) }).then(function (message) {
            return api.sign({ message: message, signingKeys: key, detached: true, format: 'armored' });
          });
        });
      }).then(function (signature) {
        return request(Object.assign({ challenge: String(challenge.challenge), signature: signature }, fields), timeoutMs);
      });
    });
  }

  // Current keys for you and the recipient, from the source.
  function keys(recipientUsernameToken, timeoutMs) {
    return signed({ action: 'send_keys', recipient_username_token: recipientUsernameToken }, timeoutMs || KEYS_TIMEOUT_MS).then(function (result) {
      return { senderKeys: result.sender_keys, recipientKeys: result.recipient_keys };
    });
  }

  // A message saved with this copy's keys: decrypt your copy, encrypt for the source's current keys.
  function reencrypt(messageId) {
    return request({ action: 'waiting' }).then(function (result) {
      var message = (result.messages || []).filter(function (item) { return item.message_id === messageId; })[0];
      if (!message) throw failure('This message is no longer waiting here.', { step: 'local send: waiting', message_id: messageId });
      if (!message.reencrypt) return null;
      // This browser's key, then the one set aside when Connect replaced it: a message written
      // here before Connect was encrypted to that one.
      var tried = [stored('forum_pki_fingerprint'), stored('forum_pki_previous_fingerprint')].filter(Boolean).map(function (f) { return f.toUpperCase(); });
      return openpgp().then(function (api) {
        var armored = [stored('forum_pki_private_key'), stored('forum_pki_previous_private_key')].filter(Boolean);
        return Promise.all(armored.map(function (text) { return api.readPrivateKey({ armoredKey: text }); })).then(function (keyList) {
          return api.readMessage({ armoredMessage: message.encrypted_envelope }).then(function (encrypted) {
            return api.decrypt({ message: encrypted, decryptionKeys: keyList });
          });
        });
      }).catch(function (error) {
        var undecryptable = failure('No key in this browser can open this message, so it can’t be re-encrypted for current keys.',
          { step: 'local send: re-encrypt', message_id: messageId, keys_tried: tried.join(', '), error: error.message || String(error) });
        undecryptable.code = 'undecryptable';
        throw undecryptable;
      }).then(function (decrypted) {
        return keys(message.recipient_username_token, RELAY_TIMEOUT_MS).then(function (current) {
          return window.ForumPrivateMessages.prepareEnvelope({ plaintext: String(decrypted.data), recipientUsernameToken: message.recipient_username_token,
            senderKeys: current.senderKeys, recipientKeys: current.recipientKeys });
        });
      }).then(function (prepared) {
        return request({ action: 'replace_envelope', message_id: messageId, encrypted_envelope: prepared.encryptedEnvelope });
      });
    });
  }

  // Deliver one waiting message; re-encrypt it first when it was saved with this copy's keys.
  function deliver(messageId, options) {
    var first = options && options.reencrypt ? reencrypt(messageId) : Promise.resolve();
    return first.then(function () { return signed({ action: 'send', message_id: messageId }); }).catch(function (error) {
      if (error && error.details && !error.details.message_id) error.details.message_id = messageId;
      throw error;
    });
  }

  // Closed Details under a failure, with Copy: step, error, wait, source and key; never secrets.
  function detailsNode(error) {
    var lines = Object.entries(Object.assign({}, error && error.details, { browser: navigator.userAgent, at: new Date().toISOString() }))
      .filter(function (entry) { return entry[1] !== undefined && entry[1] !== null && entry[1] !== ''; })
      .map(function (entry) { return entry[0] + ': ' + (typeof entry[1] === 'object' ? JSON.stringify(entry[1]) : String(entry[1])); });
    var details = document.createElement('details');
    details.className = 'local-send-details';
    details.dataset.role = 'send-status';
    var summary = document.createElement('summary');
    summary.textContent = 'Details';
    var pre = document.createElement('pre');
    pre.textContent = lines.join('\n');
    var copy = document.createElement('button');
    copy.type = 'button';
    copy.textContent = 'Copy';
    copy.addEventListener('click', function () {
      if (navigator.clipboard) navigator.clipboard.writeText(pre.textContent).then(function () { copy.textContent = 'Copied'; }, function () {});
    });
    details.append(summary, pre, copy);
    return details;
  }

  window.ForumLocalRelay = {
    connected: function () { return Boolean(config()); },
    host: host,
    request: request,
    signed: signed,
    keys: keys,
    reencrypt: reencrypt,
    deliver: deliver,
    detailsNode: detailsNode,
  };
})();
