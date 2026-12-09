(function () {
  "use strict";

  const privateKeyStorageKey = "forum_pki_private_key";
  const mailboxRequests = new Map();
  const cardMessages = new WeakMap();
  const cardRequests = new WeakMap();
  const cardCursors = new WeakMap();
  const cacheChecks = new WeakMap();

  function cacheChecked(card) {
    const done = cacheChecks.get(card);
    if (done) { cacheChecks.delete(card); done(); }
  }

  function armoredPrivateKey() {
    try {
      return String(window.localStorage.getItem(privateKeyStorageKey) || "");
    } catch (error) {
      return "";
    }
  }

  async function openPgpApi() {
    const identity = window.__forumBrowserIdentity;
    if (!identity || typeof identity.ensureOpenPgpApi !== "function") {
      throw new Error("OpenPGP support is unavailable.");
    }

    return identity.ensureOpenPgpApi(["readKey", "readPrivateKey", "readMessage", "decrypt"]);
  }

  // Parsed keys are reused for the whole page; each parse costs as much as a decryption.
  const parsedPrivateKeys = new Map();
  const parsedPublicKeys = new Map();
  function parsedOnce(cache, armor, parse) {
    if (!cache.has(armor)) {
      const parsing = parse(armor);
      parsing.catch(function () { if (cache.get(armor) === parsing) cache.delete(armor); });
      cache.set(armor, parsing);
    }
    return cache.get(armor);
  }

  function utcTime(date) {
    return date.toISOString().replace("T", " ").replace(/\.\d+Z$/, " UTC");
  }

  // Why a signature failed, in words a reader can act on. The kind stays "bad-signature" so
  // previews and caching treat it as before; `reason` picks the short line.
  async function signatureProblem(signature, error, verificationKeys) {
    const detail = String(error && error.message || "").trim();
    let created = null;
    let keyId = "";
    try {
      const packet = (await signature.signature).packets[0];
      created = packet && packet.created instanceof Date ? packet.created : null;
    } catch (_) { /* fall back to the error text */ }
    try { keyId = signature.keyID && signature.keyID.toHex ? signature.keyID.toHex().toUpperCase() : ""; } catch (_) { keyId = ""; }

    const now = new Date();
    if ((created && created.getTime() > now.getTime()) || /in the future/i.test(detail)) {
      return {
        kind: "bad-signature",
        reason: "clock",
        message: "This message was signed" + (created ? " at " + utcTime(created) : "")
          + ", but this device’s clock says it is " + utcTime(now)
          + ". Check this device’s date, time and time zone, then retry. It will also verify once the clock passes the signing time.",
      };
    }

    const known = keyId !== "" && verificationKeys.some(function (key) {
      try {
        return key.getKeyIDs().some(function (id) { return id.toHex().toUpperCase() === keyId; });
      } catch (_) { return false; }
    });
    if (keyId !== "" && !known) {
      return {
        kind: "bad-signature",
        reason: "unknown-key",
        message: "This message was signed with key " + keyId + ", which is not one of the sender’s approved keys.",
      };
    }

    return {
      kind: "bad-signature",
      reason: "invalid",
      message: "The sender signature could not be verified." + (detail ? " (" + detail + ")" : ""),
    };
  }

  // Older signers (gpg with a key that lists no hash preferences) made EdDSA signatures over SHA-1.
  // OpenPGP.js refuses to check those ("Hash algorithm too weak for EdDSA"), so check them here with
  // the browser's own Ed25519, against the same approved keys. Returns true only for a valid signature.
  async function verifyWeakEdDsaSignature(signature, verificationKeys, literalBytes) {
    const subtle = window.crypto && window.crypto.subtle;
    if (!subtle) return false;
    const packet = (await signature.signature).packets[0];
    if (!packet || packet.version !== 4 || packet.hashAlgorithm !== 2 || packet.publicKeyAlgorithm !== 22) return false;
    if (packet.signatureType !== 0 && packet.signatureType !== 1) return false;
    let signingKey = null;
    for (const key of verificationKeys) {
      try { signingKey = await key.getSigningKey(signature.keyID, packet.created); break; } catch (_) { /* next key */ }
    }
    const params = signingKey && signingKey.keyPacket && signingKey.keyPacket.publicParams;
    if (!params || !(params.Q instanceof Uint8Array) || params.Q.length !== 33 || params.Q[0] !== 0x40) return false;
    if (!(packet.params && packet.params.r instanceof Uint8Array && packet.params.s instanceof Uint8Array)) return false;
    if (packet.params.r.length > 32 || packet.params.s.length > 32) return false;

    let data = literalBytes;
    if (packet.signatureType === 1) {
      const text = new TextDecoder().decode(literalBytes).replace(/\r?\n/g, "\r\n");
      data = new TextEncoder().encode(text);
    }
    const hashed = packet.signatureData;
    const trailer = new Uint8Array([4, 0xff, (hashed.length >>> 24) & 0xff, (hashed.length >>> 16) & 0xff, (hashed.length >>> 8) & 0xff, hashed.length & 0xff]);
    const input = new Uint8Array(data.length + hashed.length + trailer.length);
    input.set(data, 0); input.set(hashed, data.length); input.set(trailer, data.length + hashed.length);
    const digest = new Uint8Array(await subtle.digest("SHA-1", input));
    if (!packet.signedHashValue || digest[0] !== packet.signedHashValue[0] || digest[1] !== packet.signedHashValue[1]) return false;

    const raw = new Uint8Array(64);
    raw.set(packet.params.r, 32 - packet.params.r.length);
    raw.set(packet.params.s, 64 - packet.params.s.length);
    try {
      const key = await subtle.importKey("raw", params.Q.subarray(1), { name: "Ed25519" }, false, ["verify"]);
      return await subtle.verify({ name: "Ed25519" }, key, raw, digest);
    } catch (_) {
      return false; // this browser has no Ed25519 in Web Crypto
    }
  }

  async function decryptEnvelope(input) {
    const options = input || {};
    const privateKeyArmor = armoredPrivateKey();
    if (!privateKeyArmor) {
      return { kind: "unavailable", message: "This browser has no private key for this message." };
    }

    const senderPublicKeyArmors = Array.isArray(options.senderPublicKeyArmors) ? options.senderPublicKeyArmors : [];
    if (senderPublicKeyArmors.length === 0) {
      return { kind: "bad-signature", message: "The sender's approved public keys are unavailable, so this message cannot be verified." };
    }

    let openpgp, verificationKeys, decryptionKey, message, decrypted, decryptAgain = null, restoredTransfer = '';
    const history = window.ForumPrivateMessageHistorySync;
    try {
      openpgp = await openPgpApi();
    } catch (error) {
      return { kind: "load-failed", message: "Message reading support could not be loaded. Try again." };
    }
    try {
      verificationKeys = await Promise.all(senderPublicKeyArmors.map(function (armoredKey) {
        return parsedOnce(parsedPublicKeys, String(armoredKey), function (armor) { return openpgp.readKey({ armoredKey: armor }); });
      }));
    } catch (error) {
      return { kind: "bad-signature", message: "The sender's approved public keys could not be read, so this message cannot be verified." };
    }
    try {
      decryptionKey = await parsedOnce(parsedPrivateKeys, privateKeyArmor, function (armor) { return openpgp.readPrivateKey({ armoredKey: armor }); });
    } catch (error) {
      return { kind: "read-failed", message: "The saved private key could not be read. Check your browser identity, then retry." };
    }
    try {
      message = await openpgp.readMessage({ armoredMessage: String(options.encryptedEnvelope || "") });
      decrypted = await openpgp.decrypt({
        message: message,
        decryptionKeys: decryptionKey,
        verificationKeys: verificationKeys,
        format: "utf8",
      });
      decryptAgain = async function () {
        return openpgp.decrypt({ message: await openpgp.readMessage({ armoredMessage: String(options.encryptedEnvelope || "") }), decryptionKeys: decryptionKey, format: "binary" });
      };
    } catch (error) {
      if (history && options.messageId) {
        try {
          const attempt=async candidate=>{
            try {
              decrypted=await openpgp.decrypt({message:await openpgp.readMessage({armoredMessage:String(options.encryptedEnvelope||'')}),sessionKeys:candidate.keys,verificationKeys,format:'utf8'});
              restoredTransfer=candidate.transfer_id;decryptAgain=async()=>openpgp.decrypt({message:await openpgp.readMessage({armoredMessage:String(options.encryptedEnvelope||'')}),sessionKeys:candidate.keys,format:'binary'});return true;
            } catch (_) {return false;}
          };
          const shared=options.historyCandidate;
          if(shared && typeof shared.isCurrent==='function' && shared.isCurrent() && shared.message_id===options.messageId && shared.digest===window.ForumPrivateMessageHistoryCrypto.digest(String(options.encryptedEnvelope||'')))await attempt(shared);
          if(!decrypted) {
            const candidates=history.findCandidate?await history.findCandidate(options.messageId,String(options.encryptedEnvelope||''),attempt):await history.candidates(options.messageId,String(options.encryptedEnvelope||''));
            if(!decrypted)for(const candidate of candidates)if(await attempt(candidate))break;
          }
        } catch (_) { return {kind:'load-failed', message:'History synchronization could not be loaded. Retry reading this message.'}; }
      }
      if (!decrypted) return { kind: "decryption-failed", message: "This encrypted message could not be decrypted." };
    }

    if (!Array.isArray(decrypted.signatures) || decrypted.signatures.length === 0) {
      return { kind: "bad-signature", message: "This message has no verifiable sender signature." };
    }

    const checks = await Promise.allSettled(decrypted.signatures.map(function (signature) {
      return signature.verified;
    }));
    let note = "";
    let failed = checks.findIndex(function (check) { return check.status === "rejected"; });
    if (failed !== -1 && decryptAgain) {
      let weakVerified = false;
      // Every signature must pass: normally, or (only when OpenPGP.js called its hash too weak) here.
      const weak = function (check) { return /too weak for EdDSA/i.test(String(check.reason && check.reason.message || "")); };
      try {
        if (checks.every(function (check) { return check.status === "fulfilled" || weak(check); })) {
          const binary = await decryptAgain();
          weakVerified = (await Promise.all(decrypted.signatures.map(function (signature, index) {
            return checks[index].status === "fulfilled" || verifyWeakEdDsaSignature(signature, verificationKeys, binary.data);
          }))).every(Boolean);
        }
      } catch (_) { weakVerified = false; }
      if (weakVerified) {
        failed = -1;
        note = "Signature verified. The sender signed with the older SHA-1 hash.";
      }
    }
    if (failed !== -1) {
      return await signatureProblem(decrypted.signatures[failed], checks[failed].reason, verificationKeys);
    }

    if (privateKeyArmor !== armoredPrivateKey()) return {kind:'read-failed',message:'Browser identity changed. Reload Messages.'};
    if (history && options.messageId) history.confirm(options.messageId, String(options.encryptedEnvelope || ''), restoredTransfer);
    return note ? { kind: "verified", plaintext: String(decrypted.data || ""), note: note } : { kind: "verified", plaintext: String(decrypted.data || "") };
  }

  function requestKey(mailbox, counterpartUsernameToken, cursor) {
    return mailbox === 'conversation' ? mailbox + ':' + counterpartUsernameToken + ':' + (cursor || '') : mailbox;
  }

  async function mailboxMessages(mailbox, counterpartUsernameToken, cursor) {
    const conversation = mailbox === "conversation";
    const key = requestKey(mailbox, counterpartUsernameToken, cursor);
    if (!mailboxRequests.has(key)) {
      mailboxRequests.set(key, (async function () {
        const path = conversation
          ? "/api/private_messages/conversation?username_token=" + encodeURIComponent(counterpartUsernameToken) + (cursor ? '&cursor=' + encodeURIComponent(cursor) : '')
          : "/api/private_messages/" + encodeURIComponent(mailbox);
        const response = await window.ForumPrivateMessageAvailability.request(path, {
          credentials: "same-origin",
          headers: { Accept: "application/json" },
        });
        const payload = await response.json();
        if (!response.ok || !payload || payload.status !== "ok" || !Array.isArray(payload.messages)) {
          throw new Error("Unable to load the encrypted message.");
        }

        return payload.messages;
      })());
    }

    try {
      return await mailboxRequests.get(key);
    } catch (error) {
      mailboxRequests.delete(key);
      throw error;
    }
  }

  async function mailboxMessage(mailbox, messageId, counterpartUsernameToken, cursor) {
    const messages = await mailboxMessages(mailbox, counterpartUsernameToken, cursor);
    const message = messages.find(function (candidate) {
      return String(candidate && candidate.message_id || "") === messageId;
    });
    if (!message) {
      throw new Error("This encrypted message is no longer available in your mailbox.");
    }

    return message;
  }

  // The short line shown on a message that can't be read; the reader's full message goes under Details.
  function problemLabel(kind, reason) {
    if (kind === "bad-signature" && reason === "clock") return "Dated ahead of this device’s clock";
    if (kind === "bad-signature") return "Couldn’t verify this message";
    if (kind === "unavailable" || kind === "decryption-failed") return "Couldn’t decrypt this message";
    return "Couldn’t load this message";
  }

  function setReaderResult(verificationNode, errorNode, plaintextNode, result) {
    verificationNode.hidden = true;
    errorNode.textContent = "";
    errorNode.hidden = true;
    plaintextNode.textContent = "";
    plaintextNode.hidden = true;

    if (result.kind !== "verified") {
      errorNode.textContent = problemLabel(result.kind, result.reason);
      errorNode.className = "private-message-problem feedback-" + result.kind;
      errorNode.hidden = false;
      return;
    }

    verificationNode.textContent = "✓";
    verificationNode.hidden = false;
    if (result.note) {
      verificationNode.title = result.note;
      if (verificationNode.setAttribute) verificationNode.setAttribute("aria-label", result.note);
    }
    plaintextNode.textContent = result.plaintext;
    plaintextNode.hidden = false;
  }

  function presentState(card, state, message) {
    card.dataset.readerState = state;
    const details = card.querySelector('[data-role="private-message-unavailable-details"]');
    const explanation = card.querySelector('[data-role="private-message-unavailable-explanation"]');
    const retry = card.querySelector('[data-role="private-message-read-retry"]');
    const compact = state === 'unavailable' || state === 'decryption-failed';
    const failed = state !== 'loading' && state !== 'verified';
    if (details && details.appendChild) {
      details.hidden = !failed;
      if (!failed) details.open = false;
      if (failed) {
        explanation.textContent = (message || 'This encrypted message could not be loaded or decrypted.') + (state === 'decryption-failed'
          ? ' This can happen if you started using this device or browser after the message was sent.' : '') + (compact
          ? ' Visit this site on a device that can still read the message, then retry history here. If no device has access, a saved copy of the original private key may help.' : '');
      }
      card.appendChild(retry);
    }
    if (card.dispatchEvent) card.dispatchEvent(new CustomEvent('private-message-read-state-changed', { bubbles: true }));
  }

  const senderKeyRequests=new Map();
  function currentSenderKeys(messaging,account) {
    if(!senderKeyRequests.has(account)) {
      const request=(messaging.verificationKeys || messaging.recipientKeys)(account).finally(()=>{if(senderKeyRequests.get(account)===request)senderKeyRequests.delete(account);});
      senderKeyRequests.set(account,request);
    }
    return senderKeyRequests.get(account);
  }
  async function readCardOnce(mailbox, card, counterpartUsernameToken, suppliedMessage, historyCandidate) {
    const verification = card && card.querySelector('[data-role="private-message-verification"]');
    const error = card && card.querySelector('[data-role="private-message-reader-error"]');
    const plaintext = card && card.querySelector('[data-role="private-message-plaintext"]');
    if (!card || !verification || !error || !plaintext) {
      return;
    }

    const messageId = String(card.dataset.privateMessageId || "");
    if (!messageId) {
      return;
    }
    const wasConnected = card.isConnected;
    if (card.dispatchEvent) card.dispatchEvent(new CustomEvent('private-message-before-read', { bubbles: true }));

    verification.hidden = true;
    verification.title = "Signature verified";
    if (verification.setAttribute) verification.setAttribute("aria-label", "Signature verified");
    plaintext.hidden = true;
    plaintext.textContent = "";
    error.hidden = false;
    error.textContent = "Decrypting…";
    error.className = "meta private-message-placeholder";
    const retry = card.querySelector('[data-role="private-message-read-retry"]');
    if (retry && retry.addEventListener) {
      retry.hidden = true;
      retry.disabled = true;
      if (!retry.dataset.bound) {
        retry.dataset.bound = "1";
        retry.addEventListener("click", function () { readCard(mailbox, card, counterpartUsernameToken); });
      }
    }
    presentState(card, 'loading', '');

    let result;
    // A message this browser already read and verified shows from the encrypted local copy, with no
    // network fetch or OpenPGP. Only verified reads are ever saved, and only for messages the page lists.
    const cache = mailbox === "conversation" && !suppliedMessage && !historyCandidate ? window.ForumPrivateMessageCache : null;
    const cached = cache && cache.enabled() ? await cache.get(messageId) : null;
    cacheChecked(card);
    if (cached !== null) {
      result = { kind: "verified", plaintext: cached };
    } else try {
      const message = suppliedMessage || cardMessages.get(card) || await mailboxMessage(mailbox, messageId, counterpartUsernameToken, cardCursors.get(card));
      if (String(message.message_id) !== messageId) throw new Error("Message identity mismatch.");
      cardMessages.set(card, message);
      const messaging = window.ForumPrivateMessages;
      if (!messaging || typeof messaging.recipientKeys !== "function") {
        throw new Error("Sender key lookup is unavailable.");
      }
      historyCandidate=historyCandidate || window.ForumPrivateMessageHistorySync?.recovered?.(message.message_id,message.encrypted_envelope);
      const senderPublicKeyArmors = await currentSenderKeys(messaging,String(message.sender_username_token || ""));
      result = await decryptEnvelope({
        messageId: message.message_id,
        encryptedEnvelope: message.encrypted_envelope,
        senderPublicKeyArmors: senderPublicKeyArmors, historyCandidate: historyCandidate,
      });
      if (result.kind === "verified" && mailbox === "conversation" && window.ForumPrivateMessageCache) {
        window.ForumPrivateMessageCache.put(messageId, result.plaintext);
      }
    } catch (error) {
      if (!cardMessages.has(card)) mailboxRequests.delete(requestKey(mailbox, counterpartUsernameToken, cardCursors.get(card)));
      result = { kind: "load-failed", message: "This encrypted message or its sender keys could not be loaded. Try again." };
    }

    if (wasConnected && !card.isConnected) return result;
    setReaderResult(verification, error, plaintext, result);
    if (retry && retry.addEventListener) { retry.hidden = result.kind === "verified"; retry.disabled = false; }
    presentState(card, result.kind, result.message);
    return result;
  }

  function readCard(mailbox, card, counterpartUsernameToken, suppliedMessage, historyCandidate) {
    if (!card) return Promise.resolve();
    if (cardRequests.has(card)) return cardRequests.get(card);
    const request = readCardOnce(mailbox, card, counterpartUsernameToken, suppliedMessage, historyCandidate).finally(function () { cacheChecked(card); cardRequests.delete(card); });
    cardRequests.set(card, request);
    return request;
  }

  function bindMailbox(root) {
    if (!root || !root.dataset || root.dataset.privateMessageReaderBound === "1") {
      return false;
    }

    const mailbox = String(root.dataset.mailbox || "");
    if (mailbox !== "inbox" && mailbox !== "sent" && mailbox !== "conversation") {
      return false;
    }

    const counterpartUsernameToken = String(root.dataset.counterpartUsernameToken || "");
    if (mailbox === "conversation" && counterpartUsernameToken === "") {
      return false;
    }

    root.dataset.privateMessageReaderBound = "1";
    function retryHistory(event) {
      Array.from(root.querySelectorAll('[data-private-message-id]')).forEach(function (card) {
        const state = card.dataset.readerState;
        if (!['loading','decryption-failed', 'unavailable', 'load-failed'].includes(state)) return;
        if (event.detail && event.detail.messageId && event.detail.messageId !== card.dataset.privateMessageId) return;
        const message=cardMessages.get(card);
        const candidate=message && window.ForumPrivateMessageHistorySync?.recovered?.(message.message_id,message.encrypted_envelope);
        const retry=()=>{if(card.dataset.readerState!=='verified')return readCard(mailbox,card,counterpartUsernameToken,message,candidate);};
        if(cardRequests.has(card))cardRequests.get(card).then(retry);else retry();
      });
    }
    document.addEventListener('private-message-history-restored', retryHistory);
    document.addEventListener('private-message-viewer-known', retryHistory, {once:true});
    // Read the newest messages first so the bottom of the thread fills in first. OpenPGP starts loading now,
    // unless saved copies are being checked: then only once they are, and only if some message still needs it,
    // so loading it doesn't slow the saved copies down.
    const preloadOpenPgp = function () { if (armoredPrivateKey()) openPgpApi().catch(function () {}); };
    // The conversation keeps its messages hidden until saved copies are in place, so it doesn't jump.
    if (root.dataset.privateMessageCache === "1") {
      Promise.all(Array.from(root.querySelectorAll("[data-private-message-id]")).map(function (card) {
        return new Promise(function (resolve) { cacheChecks.set(card, resolve); });
      })).then(function () {
        root.dataset.privateMessageCacheChecked = "1";
        if (root.dispatchEvent) root.dispatchEvent(new CustomEvent("private-message-cache-checked"));
        if (root.querySelector('[data-private-message-id][data-reader-state="loading"]')) preloadOpenPgp();
      });
    } else {
      preloadOpenPgp();
    }
    Promise.allSettled(Array.from(root.querySelectorAll("[data-private-message-id]")).reverse().map(function (card) {
      cardCursors.set(card, root.dataset.historyPageCursor || '');
      return readCard(mailbox, card, counterpartUsernameToken);
    })).then(function () {
      root.dataset.privateMessageReaderSettled = "1";
      if (root.dispatchEvent) root.dispatchEvent(new CustomEvent("private-message-reader-settled"));
    });

    return true;
  }

  window.ForumPrivateMessageReader = {
    decryptEnvelope: decryptEnvelope,
    bindMailbox: bindMailbox,
    readCard: readCard,
  };

  document.addEventListener("DOMContentLoaded", function () {
    Array.from(document.querySelectorAll("[data-private-message-mailbox]")).forEach(bindMailbox);
  });
})();
