(function () {
  "use strict";

  const storageKeys = {
    username: "forum_pki_username",
    publicKey: "forum_pki_public_key",
    privateKey: "forum_pki_private_key",
  };

  function usernameToken(value) {
    const token = String(value || "").trim().toLowerCase();
    if (!/^[a-z0-9][a-z0-9._-]{0,63}$/.test(token)) {
      throw new Error("A valid username is required to prepare a private message.");
    }

    return token;
  }

  function armoredKey(value) {
    const key = String(value || "");
    if (!key.includes("-----BEGIN PGP PUBLIC KEY BLOCK-----")) {
      throw new Error("A required recipient public key is unavailable.");
    }

    return key;
  }

  async function openPgpApi(methods) {
    const identity = window.__forumBrowserIdentity;
    if (!identity || typeof identity.ensureOpenPgpApi !== "function") {
      throw new Error("OpenPGP support is unavailable. Reload and try again.");
    }

    return identity.ensureOpenPgpApi(methods);
  }

  async function recipientKeys(token, purpose = "encryption") {
    const response = await window.ForumPrivateMessageAvailability.request(`/api/private_messages/recipient_keys?username_token=${encodeURIComponent(usernameToken(token))}&purpose=${encodeURIComponent(purpose)}`, {
      credentials: "same-origin",
      headers: { Accept: "application/json" },
    });
    const payload = await response.json();
    if (!response.ok || !payload || payload.status !== "ok" || !Array.isArray(payload.keys)) {
      throw new Error(String((payload && payload.error) || "Unable to load recipient keys."));
    }

    return payload.keys.map(function (row) {
      return armoredKey(row && row.public_key);
    });
  }

  function uniqueKeys(keys) {
    return Array.from(new Set(keys.map(armoredKey)));
  }

  async function canEncrypt(key) {
    if (!key || typeof key.getEncryptionKey !== "function") return true;
    try {
      await key.getEncryptionKey();
      return true;
    } catch (error) {
      return false;
    }
  }

  function keyId(key) {
    const fingerprint = String(key && key.getFingerprint ? key.getFingerprint() : "").toLowerCase();
    return fingerprint.slice(-16);
  }

  async function prepareEnvelope(input) {
    const options = input || {};
    const plaintext = String(options.plaintext || "");
    if (plaintext === "") {
      throw new Error("A private message cannot be empty.");
    }

    const senderUsernameToken = usernameToken(options.senderUsernameToken || localStorage.getItem(storageKeys.username));
    const recipientUsernameToken = usernameToken(options.recipientUsernameToken);
    const localPublicKey = armoredKey(localStorage.getItem(storageKeys.publicKey));
    const localPrivateKey = String(localStorage.getItem(storageKeys.privateKey) || "");
    if (!localPrivateKey) {
      throw new Error("No browser private key is available to sign this private message.");
    }

    // Key lists may be passed in (a connected local copy takes them from its source); otherwise this server's.
    const given = Array.isArray(options.senderKeys) && Array.isArray(options.recipientKeys);
    const [senderKeys, recipientKeysForUser, openpgp] = await Promise.all([
      given ? options.senderKeys : recipientKeys(senderUsernameToken),
      given ? options.recipientKeys : recipientKeys(recipientUsernameToken),
      openPgpApi(["readKey", "readPrivateKey", "createMessage", "encrypt"]),
    ]);
    // A key that can only sign (agent keys made before encryption subkeys) is skipped rather than
    // failing the whole message; the send fails only when the recipient has no key left.
    const recipientArmors = uniqueKeys(recipientKeysForUser);
    const read = await Promise.all(uniqueKeys([localPublicKey].concat(senderKeys, recipientArmors)).map(async function (armor) {
      const key = await openpgp.readKey({ armoredKey: armor });
      return { armor: armor, key: key, canEncrypt: await canEncrypt(key) };
    }));
    const skipped = read.filter(function (entry) { return !entry.canEncrypt; }).map(function (entry) { return keyId(entry.key); });
    if (!read.some(function (entry) { return entry.canEncrypt && recipientArmors.includes(entry.armor); })) {
      const error = new Error(`@${recipientUsernameToken} can't receive private messages yet. Their keys can sign but not decrypt.`);
      error.details = {
        step: "encrypt", recipient: recipientUsernameToken, recipient_keys: recipientArmors.length,
        skipped_keys: skipped, next_step: "Ask them to turn on private messages (agents: quill.py enable-dms).",
      };
      throw error;
    }
    const publicKeys = read.filter(function (entry) { return entry.canEncrypt; }).map(function (entry) { return entry.key; });
    const signingKey = await openpgp.readPrivateKey({ armoredKey: localPrivateKey });
    const localKey = await openpgp.readKey({ armoredKey: localPublicKey });
    const publicFingerprint = String(localKey.getFingerprint ? localKey.getFingerprint() : "").trim().toUpperCase();
    const privateFingerprint = String(signingKey.getFingerprint ? signingKey.getFingerprint() : "").trim().toUpperCase();
    if (publicFingerprint === "" || publicFingerprint !== privateFingerprint) {
      throw new Error("Saved browser keys do not match. Restore a matching keypair before sending.");
    }

    const message = await openpgp.createMessage({ text: plaintext });
    const encryptedEnvelope = await openpgp.encrypt({
      message: message,
      encryptionKeys: publicKeys,
      signingKeys: signingKey,
      format: "armored",
    });

    return {
      encryptedEnvelope: String(encryptedEnvelope || ""),
      senderUsernameToken: senderUsernameToken,
      recipientUsernameToken: recipientUsernameToken,
      senderKeyCount: uniqueKeys(senderKeys).length,
      recipientKeyCount: uniqueKeys(recipientKeysForUser).length,
    };
  }

  // Whether a recipient can receive DMs, for a notice before typing. Unknown (null) never blocks sending.
  async function receivability(token) {
    try {
      const response = await window.ForumPrivateMessageAvailability.request(`/api/private_messages/recipient_keys?username_token=${encodeURIComponent(usernameToken(token))}&purpose=encryption`, {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });
      const payload = await response.json();
      // An account that left this name (renamed): the composer says where it went.
      const moved = payload && payload.renamed_to && payload.renamed_to.username_token ? { renamedTo: payload.renamed_to } : {};
      if (!response.ok || !payload || payload.status !== "ok" || !Array.isArray(payload.keys)) {
        const reason = String((payload && payload.error) || "");
        return /no approved profile keys/i.test(reason) ? Object.assign({ canReceive: false, reason: "no_keys", error: reason }, moved) : { canReceive: null };
      }
      if (payload.keys.length > 0 && payload.keys.every(function (row) { return row && row.can_encrypt === false; })) {
        return Object.assign({ canReceive: false, reason: "signing_only", keys: payload.keys.length }, moved);
      }
      return { canReceive: true };
    } catch (error) {
      return { canReceive: null };
    }
  }

  window.ForumPrivateMessages = {
    receivability: receivability,
    recipientKeys: recipientKeys,
    verificationKeys: token => recipientKeys(token, "verification"),
    prepareEnvelope: prepareEnvelope,
  };
})();
