(function () {
  const storageKeys = {
    username: "forum_pki_username",
    publicKey: "forum_pki_public_key",
    privateKey: "forum_pki_private_key",
    fingerprint: "forum_pki_fingerprint",
    publishedFingerprint: "forum_pki_published_fingerprint",
    composePromptCancelled: "forum_pki_compose_prompt_cancelled",
    composeDraftPrefix: "forum_compose_draft",
    recentlyClearedComposeDraft: "forum_recently_cleared_compose_draft",
  };
  const browserKeyCreationBackdateMilliseconds = 60 * 1000;
  let actionTimingSequence = 0;
  let identityPreparationPromise = null;
  const pendingReplyOperations = new Set();
  const pendingThreadOperations = new Set();
  let identityPrewarmStarted = false;
  let storedVoteIdentityReadiness = "idle";
  let automaticGuestIdentityStarted = false;

  function browserPerformance() {
    return typeof window !== "undefined" && window.performance && typeof window.performance.mark === "function"
      ? window.performance
      : null;
  }

  function startActionTiming(action) {
    const timing = {
      action: action,
      id: `${action}:${Date.now()}:${++actionTimingSequence}`,
      firstFeedbackMarked: false,
      points: {},
      serverTiming: {},
      errorKind: "",
    };
    markActionTiming(timing, "forum_action_start");
    return timing;
  }

  function markActionTiming(timing, name, extraDetail) {
    const perf = browserPerformance();
    if (!perf || !timing) {
      return;
    }

    if (typeof perf.now === "function") {
      timing.points[name] = perf.now();
    }

    const detail = Object.assign({
      action: timing.action,
      id: timing.id,
    }, extraDetail || {});

    try {
      perf.mark(name, { detail: detail });
    } catch (error) {
      try {
        perf.mark(name);
      } catch (ignored) {
      }
    }
  }

  function markFirstFeedback(timing) {
    if (!timing || timing.firstFeedbackMarked) {
      return;
    }

    timing.firstFeedbackMarked = true;
    markActionTiming(timing, "forum_first_feedback");
  }

  function completeActionTiming(timing, status) {
    markActionTiming(timing, "forum_action_complete", { status: status });
    emitActionTimingDebug(timing, status);
  }

  function timingDelta(timing, startName, endName) {
    if (!timing || !timing.points || typeof timing.points[startName] !== "number" || typeof timing.points[endName] !== "number") {
      return null;
    }

    return Math.max(0, Math.round((timing.points[endName] - timing.points[startName]) * 10) / 10);
  }

  function debugTimingEnabled() {
    try {
      if (typeof window !== "undefined" && window.location && window.location.search) {
        const params = new URLSearchParams(window.location.search);
        if (params.get("debug_timing") === "1") {
          return true;
        }
      }
    } catch (error) {
    }

    try {
      return typeof window !== "undefined"
        && window.localStorage
        && window.localStorage.getItem("forum_debug_timing") === "1";
    } catch (error) {
      return false;
    }
  }

  function emitActionTimingDebug(timing, status) {
    if (!debugTimingEnabled() || typeof console === "undefined" || typeof console.info !== "function") {
      return;
    }

    console.info("[forum timing]", {
      action: timing.action,
      status: status,
      duration_ms: timingDelta(timing, "forum_action_start", "forum_action_complete"),
      identity_ms: timingDelta(timing, "forum_identity_start", "forum_identity_ready"),
      openpgp_ms: timingDelta(timing, "forum_identity_prewarm_start", "forum_openpgp_ready"),
      key_generation_ms: timingDelta(timing, "forum_key_generation_start", "forum_key_generation_end"),
      link_identity_ms: timingDelta(timing, "forum_link_identity_fetch_start", "forum_link_identity_response"),
      identity_hint_ms: timingDelta(timing, "forum_identity_hint_fetch_start", "forum_identity_hint_response"),
      prepare_ms: timingDelta(timing, "forum_action_start", "forum_prepare_complete"),
      network_ms: timingDelta(timing, "forum_fetch_start", "forum_response_received"),
      server_timing: timing.serverTiming || {},
      error_kind: timing.errorKind || (status === "error" || status === "validation_error" ? status : ""),
    });
  }

  function requestIdle(callback) {
    if (typeof window !== "undefined" && typeof window.requestIdleCallback === "function") {
      window.requestIdleCallback(callback, { timeout: 2000 });
      return;
    }

    window.setTimeout(callback, 0);
  }

  const ASCII_COMPOSE_REPLACEMENTS = new Map([
    ["\u2018", "'"],
    ["\u2019", "'"],
    ["\u201C", '"'],
    ["\u201D", '"'],
    ["\u2013", "-"],
    ["\u2014", "-"],
    ["\u2026", "..."],
    ["\u00A0", " "],
    // Pasted tables and indented text carry tabs and typographic spaces, which
    // the server never accepts; turn them into plain spaces instead of rejecting.
    ["\t", "    "],
    ["\u1680", " "],
    ["\u2000", " "], ["\u2001", " "], ["\u2002", " "], ["\u2003", " "], ["\u2004", " "], ["\u2005", " "],
    ["\u2006", " "], ["\u2007", " "], ["\u2008", " "], ["\u2009", " "], ["\u200A", " "],
    ["\u202F", " "],
    ["\u205F", " "],
    ["\u3000", " "],
  ]);
  const LATIN_DIACRITIC_REPLACEMENTS = new Map([
    ["À", "A"], ["Á", "A"], ["Â", "A"], ["Ã", "A"], ["Ä", "A"], ["Å", "A"], ["Ā", "A"], ["Ă", "A"], ["Ą", "A"], ["Ǎ", "A"],
    ["à", "a"], ["á", "a"], ["â", "a"], ["ã", "a"], ["ä", "a"], ["å", "a"], ["ā", "a"], ["ă", "a"], ["ą", "a"], ["ǎ", "a"],
    ["Ç", "C"], ["Ć", "C"], ["Ĉ", "C"], ["Ċ", "C"], ["Č", "C"],
    ["ç", "c"], ["ć", "c"], ["ĉ", "c"], ["ċ", "c"], ["č", "c"],
    ["Ď", "D"], ["Đ", "D"],
    ["ď", "d"], ["đ", "d"],
    ["È", "E"], ["É", "E"], ["Ê", "E"], ["Ë", "E"], ["Ē", "E"], ["Ĕ", "E"], ["Ė", "E"], ["Ę", "E"], ["Ě", "E"],
    ["è", "e"], ["é", "e"], ["ê", "e"], ["ë", "e"], ["ē", "e"], ["ĕ", "e"], ["ė", "e"], ["ę", "e"], ["ě", "e"],
    ["Ĝ", "G"], ["Ğ", "G"], ["Ġ", "G"], ["Ģ", "G"],
    ["ĝ", "g"], ["ğ", "g"], ["ġ", "g"], ["ģ", "g"],
    ["Ĥ", "H"], ["Ħ", "H"],
    ["ĥ", "h"], ["ħ", "h"],
    ["Ì", "I"], ["Í", "I"], ["Î", "I"], ["Ï", "I"], ["Ĩ", "I"], ["Ī", "I"], ["Ĭ", "I"], ["Į", "I"], ["İ", "I"], ["Ǐ", "I"],
    ["ì", "i"], ["í", "i"], ["î", "i"], ["ï", "i"], ["ĩ", "i"], ["ī", "i"], ["ĭ", "i"], ["į", "i"], ["ǐ", "i"],
    ["Ĵ", "J"],
    ["ĵ", "j"],
    ["Ķ", "K"],
    ["ķ", "k"],
    ["Ĺ", "L"], ["Ļ", "L"], ["Ľ", "L"], ["Ŀ", "L"], ["Ł", "L"],
    ["ĺ", "l"], ["ļ", "l"], ["ľ", "l"], ["ŀ", "l"], ["ł", "l"],
    ["Ñ", "N"], ["Ń", "N"], ["Ņ", "N"], ["Ň", "N"],
    ["ñ", "n"], ["ń", "n"], ["ņ", "n"], ["ň", "n"],
    ["Ò", "O"], ["Ó", "O"], ["Ô", "O"], ["Õ", "O"], ["Ö", "O"], ["Ø", "O"], ["Ō", "O"], ["Ŏ", "O"], ["Ő", "O"], ["Ǒ", "O"],
    ["ò", "o"], ["ó", "o"], ["ô", "o"], ["õ", "o"], ["ö", "o"], ["ø", "o"], ["ō", "o"], ["ŏ", "o"], ["ő", "o"], ["ǒ", "o"],
    ["Ŕ", "R"], ["Ŗ", "R"], ["Ř", "R"],
    ["ŕ", "r"], ["ŗ", "r"], ["ř", "r"],
    ["Ś", "S"], ["Ŝ", "S"], ["Ş", "S"], ["Š", "S"],
    ["ś", "s"], ["ŝ", "s"], ["ş", "s"], ["š", "s"],
    ["Ţ", "T"], ["Ť", "T"], ["Ŧ", "T"],
    ["ţ", "t"], ["ť", "t"], ["ŧ", "t"],
    ["Ù", "U"], ["Ú", "U"], ["Û", "U"], ["Ü", "U"], ["Ũ", "U"], ["Ū", "U"], ["Ŭ", "U"], ["Ů", "U"], ["Ű", "U"], ["Ų", "U"], ["Ǔ", "U"],
    ["ù", "u"], ["ú", "u"], ["û", "u"], ["ü", "u"], ["ũ", "u"], ["ū", "u"], ["ŭ", "u"], ["ů", "u"], ["ű", "u"], ["ų", "u"], ["ǔ", "u"],
    ["Ŵ", "W"],
    ["ŵ", "w"],
    ["Ý", "Y"], ["Ŷ", "Y"], ["Ÿ", "Y"],
    ["ý", "y"], ["ŷ", "y"], ["ÿ", "y"],
    ["Ź", "Z"], ["Ż", "Z"], ["Ž", "Z"],
    ["ź", "z"], ["ż", "z"], ["ž", "z"],
    ["Æ", "AE"], ["æ", "ae"], ["Œ", "OE"], ["œ", "oe"], ["ẞ", "SS"], ["ß", "ss"],
  ]);

  function normalizeNewlines(text) {
    return String(text || "").replace(/\r\n?/g, "\n");
  }

  // Mirrors the server's ASCII rule (TextValidationException::ascii): LF and printable ASCII only.
  // tests/UnicodeTextRuleParityTest.php checks that the two still agree.
  function isAllowedAsciiCharacter(character) {
    return character === "\n" || /^[\x20-\x7E]$/.test(character);
  }

  function unsupportedComposeCharacters(text) {
    const characters = [];
    for (const character of text) {
      if (!isAllowedAsciiCharacter(character)) {
        characters.push(character);
      }
    }
    return characters;
  }

  function isEmojiBaseCharacter(character) {
    const codePoint = character.codePointAt(0);
    if (codePoint === undefined) {
      return false;
    }

    return codePoint === 0x00A9
      || codePoint === 0x00AE
      || codePoint === 0x203C
      || codePoint === 0x2049
      || codePoint === 0x2122
      || codePoint === 0x2139
      || (codePoint >= 0x2194 && codePoint <= 0x21AA)
      || codePoint === 0x231A
      || codePoint === 0x231B
      || codePoint === 0x2328
      || codePoint === 0x23CF
      || (codePoint >= 0x23E9 && codePoint <= 0x23F3)
      || (codePoint >= 0x23F8 && codePoint <= 0x23FA)
      || codePoint === 0x24C2
      || codePoint === 0x25AA
      || codePoint === 0x25AB
      || codePoint === 0x25B6
      || codePoint === 0x25C0
      || (codePoint >= 0x25FB && codePoint <= 0x25FE)
      || (codePoint >= 0x2600 && codePoint <= 0x27BF)
      || codePoint === 0x2934
      || codePoint === 0x2935
      || (codePoint >= 0x2B05 && codePoint <= 0x2B55)
      || codePoint === 0x3030
      || codePoint === 0x303D
      || codePoint === 0x3297
      || codePoint === 0x3299
      || (codePoint >= 0x1F000 && codePoint <= 0x1FAFF);
  }

  function isEmojiSequenceCharacter(character) {
    const codePoint = character.codePointAt(0);
    return codePoint === 0x200D || codePoint === 0x20E3 || codePoint === 0xFE0F;
  }

  function isAllowedEmojiSequenceCharacter(character, previousCharacter, nextCharacter) {
    const codePoint = character.codePointAt(0);
    if (codePoint === 0x200D) {
      return isEmojiBaseCharacter(previousCharacter || "") && isEmojiBaseCharacter(nextCharacter || "");
    }

    if (codePoint === 0x20E3) {
      return /^[0-9#*]$/.test(previousCharacter || "");
    }

    return isEmojiBaseCharacter(previousCharacter || "") || isEmojiBaseCharacter(nextCharacter || "");
  }

  // Mirrors UnicodeTextPolicy::assertVisibleCharacter; tests/UnicodeTextRuleParityTest.php checks that the two still agree.
  function isAllowedVisibleUnicodeCharacter(character, allowEmojiAuthoredText, previousCharacter, nextCharacter) {
    if (character === "\n" || /^[\x20-\x7E]$/.test(character)) {
      return true;
    }

    if (isEmojiSequenceCharacter(character)) {
      return allowEmojiAuthoredText === true
        && isAllowedEmojiSequenceCharacter(character, previousCharacter, nextCharacter);
    }

    if (/[\p{C}\p{Z}]/u.test(character)) {
      return false;
    }

    if (allowEmojiAuthoredText === true && isEmojiBaseCharacter(character)) {
      return true;
    }

    if (allowEmojiAuthoredText !== true && /^\p{Emoji_Presentation}$/u.test(character)) {
      return false;
    }

    return /^[\p{L}\p{M}\p{N}\p{P}\p{S}]$/u.test(character);
  }

  function unsafeUnicodeComposeCharacters(text, options) {
    const config = options || {};
    const allowEmojiAuthoredText = config.allowEmojiAuthoredText === true;
    const characters = [];
    const source = Array.from(text);
    source.forEach(function (character, index) {
      if (!isAllowedVisibleUnicodeCharacter(
        character,
        allowEmojiAuthoredText,
        source[index - 1] || "",
        source[index + 1] || ""
      )) {
        characters.push(character);
      }
    });
    return characters;
  }

  /**
   * Tidies pasted IRC/chat transcripts for the QDB add form: drops leading
   * timestamps, normalizes irssi-style "< nick>" to "<nick>", trims trailing
   * whitespace and surrounding blank lines. Bracketed timestamps are always
   * stripped; bare ones only when a chat marker follows, so prose such as
   * "12:30 is fine" is left alone.
   */
  function cleanQuoteText(text) {
    const bracketed = /^[ \t]*[\[(](?:\d{4}-\d{2}-\d{2}[ T])?\d{1,2}:\d{2}(?::\d{2})?(?:\s?[AaPp][Mm])?[\])][ \t]*/;
    const bare = /^[ \t]*(?:\d{4}-\d{2}-\d{2}[ T])?\d{1,2}:\d{2}(?::\d{2})?(?:\s?[AaPp][Mm])?(?=[ \t]+(?:<|\*|-!-))[ \t]*/;
    const lines = String(text === null || text === undefined ? "" : text)
      .replace(/\r\n?/g, "\n")
      .split("\n")
      .map(function (line) {
        let cleaned = line.replace(/[ \t]+$/, "");
        cleaned = cleaned.replace(bracketed, "").replace(bare, "");
        cleaned = cleaned.replace(/^(\s*)<\s+([^<>\s]+)>/, "$1<$2>");
        return cleaned.replace(/^[ \t]+(?=[<*])/, "");
      });

    while (lines.length > 0 && lines[0].trim() === "") {
      lines.shift();
    }
    while (lines.length > 0 && lines[lines.length - 1].trim() === "") {
      lines.pop();
    }

    const cleaned = lines.join("\n");
    return { text: cleaned, changed: cleaned !== String(text === null || text === undefined ? "" : text) };
  }

  function normalizeComposeText(text, options) {
    const config = options || {};
    const removeUnsupported = config.removeUnsupported === true;
    const allowUnicodeAuthoredText = config.allowUnicodeAuthoredText === true;
    const allowEmojiAuthoredText = allowUnicodeAuthoredText && config.allowEmojiAuthoredText === true;
    let normalized = "";
    let hadCorrections = false;
    const newlineNormalized = normalizeNewlines(text);
    const source = allowUnicodeAuthoredText && typeof newlineNormalized.normalize === "function"
      ? newlineNormalized.normalize("NFC")
      : newlineNormalized;

    hadCorrections = source !== newlineNormalized;

    for (const character of source) {
      const punctuationReplacement = ASCII_COMPOSE_REPLACEMENTS.get(character);
      if (punctuationReplacement !== undefined) {
        normalized += punctuationReplacement;
        hadCorrections = true;
        continue;
      }

      if (!allowUnicodeAuthoredText) {
        const transliterationReplacement = LATIN_DIACRITIC_REPLACEMENTS.get(character);
        if (transliterationReplacement !== undefined) {
          normalized += transliterationReplacement;
          hadCorrections = true;
          continue;
        }
      }

      normalized += character;
    }

    const unsupportedBeforeRemoval = allowUnicodeAuthoredText
      ? unsafeUnicodeComposeCharacters(normalized, { allowEmojiAuthoredText: allowEmojiAuthoredText })
      : unsupportedComposeCharacters(normalized);
    if (removeUnsupported && unsupportedBeforeRemoval.length > 0) {
      const normalizedCharacters = Array.from(normalized);
      normalized = normalizedCharacters
        .filter(function (character, index) {
          return allowUnicodeAuthoredText
            ? isAllowedVisibleUnicodeCharacter(
              character,
              allowEmojiAuthoredText,
              normalizedCharacters[index - 1] || "",
              normalizedCharacters[index + 1] || ""
            )
            : isAllowedAsciiCharacter(character);
        })
        .join("");
    }

    return {
      text: normalized,
      hadCorrections: hadCorrections,
      unsupportedCount: removeUnsupported ? 0 : unsupportedBeforeRemoval.length,
      removedUnsupportedCount: removeUnsupported ? unsupportedBeforeRemoval.length : 0,
    };
  }

  function normalizeComposeAscii(text, options) {
    const config = Object.assign({}, options || {}, { allowUnicodeAuthoredText: false });
    return normalizeComposeText(text, config);
  }

  function composeDraftKey(form) {
    const kind = form.dataset.composeKind || "compose";
    if (kind === "reply") {
      const threadIdField = form.querySelector('input[name="thread_id"]');
      const parentIdField = form.querySelector('input[name="parent_id"]');
      const threadId = threadIdField ? threadIdField.value : "";
      const parentId = parentIdField ? parentIdField.value : "";
      return `${storageKeys.composeDraftPrefix}:${kind}:${threadId}:${parentId}`;
    }

    // A placement with its own fixed fields (a calendar day) keeps its own draft.
    const scope = form.dataset.composeDraftScope || "";
    return scope !== ""
      ? `${storageKeys.composeDraftPrefix}:${kind}:${scope}`
      : `${storageKeys.composeDraftPrefix}:${kind}`;
  }

  function composeDraftFields(form) {
    return Array.from(form.querySelectorAll("input[name], textarea[name]")).filter(function (field) {
      if (!field.name || field.name === "author_identity_id") {
        return false;
      }

      if (field.tagName === "TEXTAREA") {
        return true;
      }

      if (field.tagName !== "INPUT") {
        return false;
      }

      const type = (field.getAttribute("type") || "text").toLowerCase();
      return type !== "file" && (type !== "hidden" || field.name === "thread_id" || field.name === "parent_id");
    });
  }

  const anonymousComposeAttempts = new WeakMap();

  function serializeComposeDraft(form) {
    const fields = {};
    composeDraftFields(form).forEach(function (field) {
      fields[field.name] = field.value;
    });

    return {
      fields: fields,
      savedAt: Date.now(),
      anonymousAttempt: anonymousComposeAttempts.get(form),
    };
  }

  function saveComposeDraft(form) {
    try {
      localStorage.setItem(composeDraftKey(form), JSON.stringify(serializeComposeDraft(form)));
    } catch (error) {
    }
  }

  function loadComposeDraft(form) {
    try {
      const raw = localStorage.getItem(composeDraftKey(form));
      if (!raw) {
        return null;
      }

      const parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== "object" || !parsed.fields || typeof parsed.fields !== "object") {
        return null;
      }

      return parsed;
    } catch (error) {
      return null;
    }
  }

  function clearComposeDraft(form) {
    try {
      localStorage.removeItem(composeDraftKey(form));
    } catch (error) {
    }
  }

  function rememberRecentlyClearedComposeDraftKey(key) {
    try {
      sessionStorage.setItem(storageKeys.recentlyClearedComposeDraft, key);
    } catch (error) {
    }
  }

  function clearComposeDraftForPendingSubmit(form) {
    const key = composeDraftKey(form);
    const draft = serializeComposeDraft(form);
    clearComposeDraft(form);
    rememberRecentlyClearedComposeDraftKey(key);

    return {
      key: key,
      draft: draft,
    };
  }

  function restoreComposeDraftAfterFailedSubmit(clearedDraft) {
    if (!clearedDraft || !clearedDraft.key || !clearedDraft.draft) {
      return;
    }

    try {
      localStorage.setItem(clearedDraft.key, JSON.stringify(clearedDraft.draft));
    } catch (error) {
    }

    if (recentlyClearedComposeDraftKey() === clearedDraft.key) {
      clearRecentlyClearedComposeDraftKey();
    }
  }

  function recentlyClearedComposeDraftKey() {
    try {
      return sessionStorage.getItem(storageKeys.recentlyClearedComposeDraft) || "";
    } catch (error) {
      return "";
    }
  }

  function clearRecentlyClearedComposeDraftKey() {
    try {
      sessionStorage.removeItem(storageKeys.recentlyClearedComposeDraft);
    } catch (error) {
    }
  }

  function restoreComposeDraft(form) {
    const draft = loadComposeDraft(form);
    if (!draft) {
      return false;
    }

    // Text typed before this script ran wins over the saved draft: the board loads signing on the
    // first keystroke, and restoring then would replace what the person is typing.
    const typedBeforeLoad = composeDraftFields(form).some(function (field) {
      return (field.name === "body" || field.name === "subject") && field.value !== "" && field.value !== field.defaultValue;
    });
    if (typedBeforeLoad) {
      return false;
    }

    if (draft.anonymousAttempt) anonymousComposeAttempts.set(form, draft.anonymousAttempt);
    let restoredAny = false;
    composeDraftFields(form).forEach(function (field) {
      if (!Object.prototype.hasOwnProperty.call(draft.fields, field.name)) {
        return;
      }

      const nextValue = String(draft.fields[field.name] || "");
      if (field.value === nextValue) {
        return;
      }

      field.value = nextValue;
      restoredAny = true;
    });

    return restoredAny;
  }

  function isBackForwardNavigation() {
    try {
      const entry = window.performance.getEntriesByType("navigation")[0];
      return Boolean(entry) && entry.type === "back_forward";
    } catch (error) {
      return false;
    }
  }

  function hasExplicitComposePrefill(fields) {
    if (typeof window === "undefined" || !window.location || !window.location.search) {
      return false;
    }

    try {
      const params = new URLSearchParams(window.location.search);
      return fields.some(function (field) {
        return Boolean(field.name) && params.has(field.name);
      });
    } catch (error) {
      return false;
    }
  }

  function parseServerTimingHeader(value) {
    const metrics = {};
    String(value || "").split(",").forEach(function (entry) {
      const parts = entry.trim().split(";");
      const name = (parts.shift() || "").trim();
      if (!/^[a-z_][a-z0-9_]*$/.test(name)) {
        return;
      }

      const durationPart = parts.find(function (part) {
        return part.trim().startsWith("dur=");
      });
      if (!durationPart) {
        return;
      }

      const duration = Number(durationPart.trim().slice(4));
      if (!Number.isFinite(duration)) {
        return;
      }

      metrics[name] = duration;
    });

    return metrics;
  }

  function parseComposeApiValue(text, key) {
    const prefix = `${key}=`;
    const line = String(text)
      .split("\n")
      .find(function (item) {
        return item.startsWith(prefix);
      });

    return line ? line.slice(prefix.length) : "";
  }

  function parseCreateReplyResponse(text, serverTiming) {
    if (!String(text || "").includes("status=ok")) {
      return {
        ok: false,
        error: parseComposeApiValue(text, "error") || "Unable to create reply.",
        serverTiming: serverTiming || {},
      };
    }

    return {
      ok: true,
      postId: parseComposeApiValue(text, "post_id"),
      threadId: parseComposeApiValue(text, "thread_id"),
      commitSha: parseComposeApiValue(text, "commit_sha"),
      serverTiming: serverTiming || {},
    };
  }

  function parseCreateThreadResponse(text, serverTiming) {
    if (!String(text || "").includes("status=ok")) {
      return {
        ok: false,
        error: parseComposeApiValue(text, "error") || "Unable to create thread.",
        serverTiming: serverTiming || {},
      };
    }

    return {
      ok: true,
      postId: parseComposeApiValue(text, "post_id"),
      threadId: parseComposeApiValue(text, "thread_id"),
      commitSha: parseComposeApiValue(text, "commit_sha"),
      serverTiming: serverTiming || {},
    };
  }

  function isReplyComposeForm(form) {
    return Boolean(form && form.dataset && form.dataset.composeKind === "reply");
  }

  // The whole body is one Pollyanna signed message or one public key block (docs/concepts/pollyanna_message.md).
  function isPollyannaPaste(form) {
    if (!form || !form.dataset || form.dataset.pollyannaMessages !== "1") {
      return false;
    }
    const field = form.querySelector('textarea[name="body"]');
    const text = field ? String(field.value || "").replace(/\r\n/g, "\n").trim() : "";
    const message = text.indexOf("-----BEGIN PGP SIGNED MESSAGE-----\n") === 0 && text.indexOf("\n-----END PGP SIGNATURE-----") !== -1;
    const key = text.indexOf("-----BEGIN PGP PUBLIC KEY BLOCK-----\n") === 0
      && text.endsWith("\n-----END PGP PUBLIC KEY BLOCK-----")
      && text.indexOf("-----BEGIN PGP PUBLIC KEY BLOCK-----", 1) === -1;
    return message || key;
  }

  function isThreadComposeForm(form) {
    return Boolean(form && form.dataset && form.dataset.composeKind === "thread");
  }

  function isQuoteComposeForm(form) {
    return Boolean(form && form.dataset && form.dataset.authoringOperation === "quote");
  }

  function threadCreateApiPath(form) {
    return isQuoteComposeForm(form) ? "/api/create_quote" : "/api/create_thread";
  }

  function threadPrepareApiPath(form) {
    return isQuoteComposeForm(form) ? "/api/prepare_quote" : "/api/prepare_thread";
  }

  function composeFormFieldValue(form, name) {
    const field = form.querySelector(`[name="${name}"]`);
    return field ? field.value : "";
  }

  // The composer's Markdown box decides the format; forms without it leave the server default.
  function composeBodyFormat(form) {
    const toggle = form.querySelector('input[type="checkbox"][name="body_format"]');
    if (!toggle) return "";
    return toggle.checked ? "markdown" : "plain";
  }

  // Only forms with the Markdown box send a format, so other submissions keep their existing fields.
  // A chosen thread theme travels the same way; blank leaves the record without a Theme header.
  function withBodyFormat(form, fields) {
    const format = composeBodyFormat(form);
    if (format) fields.body_format = format;
    const theme = composeFormFieldValue(form, "theme");
    if (theme) fields.theme = theme;
    return fields;
  }

  function collectReplySubmitFields(form) {
    return withBodyFormat(form, {
      thread_id: composeFormFieldValue(form, "thread_id"),
      parent_id: composeFormFieldValue(form, "parent_id"),
      author_identity_id: composeFormFieldValue(form, "author_identity_id"),
      board_tags: composeFormFieldValue(form, "board_tags"),
      body: composeFormFieldValue(form, "body"),
    });
  }

  function collectThreadSubmitFields(form) {
    return withBodyFormat(form, {
      author_identity_id: composeFormFieldValue(form, "author_identity_id"),
      board_tags: composeFormFieldValue(form, "board_tags"),
      subject: composeFormFieldValue(form, "subject"),
      body: composeFormFieldValue(form, "body"),
      event_date: composeFormFieldValue(form, "event_date"),
      event_end_date: composeFormFieldValue(form, "event_end_date"),
      event_time: composeFormFieldValue(form, "event_time"),
      event_end_time: composeFormFieldValue(form, "event_end_time"),
      event_location: composeFormFieldValue(form, "event_location"),
      event_link: composeFormFieldValue(form, "event_link"),
      event_when: composeFormFieldValue(form, "event_when"),
    });
  }

  function collectSignedSubmitFields(form) {
    return isReplyComposeForm(form) ? collectReplySubmitFields(form) : collectThreadSubmitFields(form);
  }

  let pendingReplySequence = 0;
  let pendingThreadSequence = 0;

  // ThreadTitle::withoutLeadingTagLine: a first line of only hashtags is not the title,
  // unless nothing else follows it.
  function withoutLeadingTagLine(body) {
    const lines = String(body || "").split(/\r\n|\r|\n/);
    const first = lines.findIndex((line) => line.trim() !== "");
    if (first < 0 || !/^\s*#[a-z0-9]+(?:-[a-z0-9]+)*(?:\s+#[a-z0-9]+(?:-[a-z0-9]+)*)*\s*$/.test(lines[first])) {
      return String(body || "");
    }
    const rest = lines.slice(first + 1).join("\n");
    return rest.trim() === "" ? String(body || "") : rest;
  }

  function displayThreadTitle(subject, body, fallback) {
    const subjectText = String(subject || "").trim();
    if (subjectText !== "") {
      return subjectText;
    }

    const bodyText = withoutLeadingTagLine(body).replace(/\s+/g, " ").trim();
    if (bodyText !== "") {
      if (bodyText.length <= 80) {
        return bodyText;
      }

      let excerpt = bodyText.slice(0, 80);
      const lastSpace = excerpt.lastIndexOf(" ");
      if (lastSpace >= 24) {
        excerpt = excerpt.slice(0, lastSpace);
      }

      return excerpt.replace(/[ .,;:!?]+$/, "") + "...";
    }

    return String(fallback || "").trim() || "Untitled thread";
  }

  function createPendingReplyCard(reply) {
    const data = reply || {};
    const pendingId = data.pendingId || `pending-reply:${++pendingReplySequence}`;
    const article = document.createElement("article");
    article.id = pendingId;
    article.className = "card post-card pending-reply-card";
    article.setAttribute("data-pending-reply-id", pendingId);
    article.setAttribute("data-parent-id", data.parentId || "");

    if (data.authorLabel) {
      const meta = document.createElement("p");
      meta.className = "meta";
      meta.textContent = data.authorLabel;
      article.appendChild(meta);
    }

    const body = document.createElement("div");
    body.className = "body";
    body.textContent = data.body || "";
    article.appendChild(body);

    const status = document.createElement("p");
    status.className = "meta pending-reply-status";
    status.setAttribute("data-role", "pending-reply-status");
    status.textContent = data.status || "Posting...";
    article.appendChild(status);

    return article;
  }

  function insertPendingReplyCard(composerRoot, card) {
    if (!composerRoot || !card || !composerRoot.parentNode || typeof composerRoot.parentNode.insertBefore !== "function") {
      return false;
    }

    composerRoot.parentNode.insertBefore(card, composerRoot);
    return true;
  }

  function createPendingThreadShell(thread) {
    const data = thread || {};
    const pendingId = data.pendingId || `pending-thread:${++pendingThreadSequence}`;
    const article = document.createElement("article");
    article.id = pendingId;
    article.className = "card pending-thread-shell";
    article.setAttribute("data-pending-thread-id", pendingId);

    const subject = document.createElement("h2");
    subject.textContent = displayThreadTitle(data.subject, data.body, data.pendingId);
    article.appendChild(subject);

    const tags = document.createElement("p");
    tags.className = "meta pending-thread-tags";
    tags.textContent = data.boardTags ? `Board tags: ${data.boardTags}` : "No board tags";
    article.appendChild(tags);

    const body = document.createElement("div");
    body.className = "body";
    body.textContent = data.body || "";
    article.appendChild(body);

    const status = document.createElement("p");
    status.className = "meta pending-thread-status";
    status.setAttribute("data-role", "pending-thread-status");
    status.textContent = data.status || "Creating thread...";
    article.appendChild(status);

    return article;
  }

  function insertPendingThreadShell(composeRoot, shell) {
    if (!composeRoot || !shell) {
      return false;
    }

    // A dialog's own DOM is transient chrome, not part of the thread list,
    // and the dialog navigates away immediately regardless — inserting the
    // full-size, site-themed pending-post card here (with nowhere sensible
    // to put it, since it has no `.card` list ancestor to slot next to)
    // would just flash oversized, off-theme content inside the modal.
    if (typeof composeRoot.closest === "function" && composeRoot.closest("dialog")) {
      return false;
    }

    const form = typeof composeRoot.querySelector === "function" ? composeRoot.querySelector("[data-compose-form]") : null;
    const formCard = form && typeof form.closest === "function" ? form.closest(".card") : null;
    const target = formCard || form || null;

    // A composer after the list ('top'): the new thread goes where the newest threads are, above the first one.
    // An empty board has none, so the shell falls through to just above the composer.
    if (typeof composeRoot.getAttribute === "function" && composeRoot.getAttribute("data-pending-thread-position") === "top") {
      const list = composeRoot.parentNode;
      // Pinned threads stay first; the list board keeps them in their own .pinned-list.
      const threads = list && typeof list.querySelectorAll === "function"
        ? Array.from(list.querySelectorAll(".thread-rows:not(.pinned-list) > .thread-row, .thread-card"))
        : [];
      const firstThread = threads.find(function (thread) {
        return !(typeof thread.querySelector === "function" && thread.querySelector(".pinned-thread-marker"));
      }) || null;
      if (firstThread && firstThread.parentNode && typeof firstThread.parentNode.insertBefore === "function") {
        firstThread.parentNode.insertBefore(shell, firstThread);
        return true;
      }
    }

    if (target && target.parentNode && typeof target.parentNode.insertBefore === "function") {
      if (
        typeof composeRoot.getAttribute === "function" &&
        composeRoot.getAttribute("data-pending-thread-position") === "after"
      ) {
        target.parentNode.insertBefore(shell, target.nextSibling || null);
        return true;
      }

      target.parentNode.insertBefore(shell, target);
      return true;
    }

    if (typeof composeRoot.insertBefore === "function") {
      composeRoot.insertBefore(shell, composeRoot.firstChild || null);
      return true;
    }

    return false;
  }

  function removeNode(node) {
    if (!node || !node.parentNode) {
      return;
    }

    if (typeof node.remove === "function") {
      node.remove();
      return;
    }

    if (typeof node.parentNode.removeChild === "function") {
      node.parentNode.removeChild(node);
    }
  }

  function clearPendingComposeArtifacts(root, form) {
    const scope = root && root.parentNode && typeof root.parentNode.querySelectorAll === "function"
      ? root.parentNode
      : root;
    let removed = 0;

    if (scope && typeof scope.querySelectorAll === "function") {
      Array.from(scope.querySelectorAll("[data-pending-thread-id], [data-pending-reply-id]")).forEach(function (node) {
        if (node.dataset && node.dataset.replyOperation) return;
        removeNode(node);
        removed += 1;
      });
    }

    pendingReplyOperations.clear();
    pendingThreadOperations.clear();

    if (form && form.dataset) {
      delete form.dataset.pendingReplyOperationKey;
      delete form.dataset.pendingThreadOperationKey;
    }

    return removed;
  }

  function isInlineReplyComposer(root) {
    return Boolean(root && typeof root.querySelector === "function" && (root.querySelector("[data-inline-reply-compose]") || root.querySelector("[data-inline-reply-details]")));
  }

  function canonicalReplyUrl(result, returnTo) {
    const suffix = `created_post_id=${encodeURIComponent(result.postId)}`;
    const anchor = `#post-${encodeURIComponent(result.postId)}`;
    if (returnTo) {
      const separator = returnTo.indexOf("?") === -1 ? "?" : "&";
      return `${returnTo}${separator}${suffix}${anchor}`;
    }

    return `/threads/${encodeURIComponent(result.threadId)}?${suffix}${anchor}`;
  }

  function canonicalThreadUrl(result, returnTo) {
    const suffix = `created_post_id=${encodeURIComponent(result.postId)}`;
    if (returnTo && /^\/forte(?:\?|$)/.test(returnTo)) {
      const separator = returnTo.indexOf("?") === -1 ? "?" : "&";
      return `${returnTo}${separator}selected=${encodeURIComponent(result.threadId)}&${suffix}`;
    }

    if (returnTo) {
      const separator = returnTo.indexOf("?") === -1 ? "?" : "&";
      return `${returnTo}${separator}${suffix}`;
    }

    return `/threads/${encodeURIComponent(result.threadId)}?${suffix}`;
  }

  // The loading label (loading_indicator.js, behind its flag): a send that ends on another page
  // shows it, and a failed send clears it so the error can be read.
  function showLoadingIndicator() {
    if (typeof window !== "undefined" && window.forumLoadingIndicator) window.forumLoadingIndicator.show();
  }

  function hideLoadingIndicator() {
    if (typeof window !== "undefined" && window.forumLoadingIndicator && window.forumLoadingIndicator.hide) window.forumLoadingIndicator.hide();
  }

  // A page can keep its reader after a reply is posted (a toy that is still running): it answers
  // forum-reply-posted with preventDefault(). With no answer the reader goes to the post, as always.
  function pageKeepsReader(form, result) {
    if (typeof window.CustomEvent !== "function" || typeof form.dispatchEvent !== "function") return false;
    return !form.dispatchEvent(new window.CustomEvent("forum-reply-posted", {
      bubbles: true, cancelable: true, detail: { postId: result.postId, threadId: result.threadId }
    }));
  }

  function navigateToCanonicalReply(result, returnTo) {
    const url = canonicalReplyUrl(result, returnTo);
    if (typeof window !== "undefined" && window.location) {
      if (typeof window.location.assign === "function") {
        window.location.assign(url);
        return;
      }

      window.location.href = url;
    }
  }

  function navigateToCanonicalThread(result, returnTo) {
    const url = canonicalThreadUrl(result, returnTo);
    if (typeof window !== "undefined" && window.location) {
      if (typeof window.location.assign === "function") {
        window.location.assign(url);
        return;
      }

      window.location.href = url;
    }
  }

  function beginPendingReplyOperation(form, fields) {
    if (form.dataset.pendingReplyOperationKey) {
      return "";
    }

    const key = `reply:${fields.thread_id}:${fields.parent_id}:${Date.now()}:${pendingReplyOperations.size + 1}`;
    pendingReplyOperations.add(key);
    form.dataset.pendingReplyOperationKey = key;
    return key;
  }

  function clearPendingReplyOperation(form, key) {
    if (key) {
      pendingReplyOperations.delete(key);
    }

    if (form && form.dataset) {
      delete form.dataset.pendingReplyOperationKey;
    }
  }

  function beginPendingThreadOperation(form) {
    if (form.dataset.pendingThreadOperationKey) {
      return "";
    }

    const key = `thread:${Date.now()}:${pendingThreadOperations.size + 1}`;
    pendingThreadOperations.add(key);
    form.dataset.pendingThreadOperationKey = key;
    return key;
  }

  function clearPendingThreadOperation(form, key) {
    if (key) {
      pendingThreadOperations.delete(key);
    }

    if (form && form.dataset) {
      delete form.dataset.pendingThreadOperationKey;
    }
  }

  async function submitUrlEncoded(endpoint, fields, signal) {
    const response = await fetch(endpoint, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
      },
      body: new URLSearchParams(fields).toString(),
      signal: signal || undefined,
    });

    return {
      text: await response.text(),
      serverTiming: parseServerTimingHeader(response.headers && typeof response.headers.get === "function"
        ? response.headers.get("Server-Timing")
        : ""),
    };
  }

  function parsePreparedPostJsonResponse(text, serverTiming, fallbackMessage) {
    let data = null;
    try {
      data = JSON.parse(String(text || ""));
    } catch (error) {
      data = null;
    }

    if (!data || data.status !== "ok") {
      const rawError = data && data.error ? String(data.error) : fallbackMessage;
      const classified = classifyPreparedPostFailure(rawError);
      return {
        ok: false,
        error: classified.friendlyMessage,
        rawError: rawError,
        technicalDetails: classified.technicalDetails,
        serverTiming: serverTiming || {},
      };
    }

    return {
      ok: true,
      prepareToken: data.prepare_token || "",
      postId: data.post_id || "",
      threadId: data.thread_id || "",
      recordPath: data.record_path || "",
      canonicalRecord: data.canonical_record || "",
      canonicalSha256: data.canonical_sha256 || "",
      approvalReview: data.approval_review || null,
      signaturePath: data.signature_path || "",
      commitSha: data.commit_sha || "",
      serverTiming: serverTiming || {},
    };
  }

  function isDetachedSignatureVerificationFailure(message) {
    return String(message || "").indexOf("Detached signature verification failed:") === 0;
  }

  function isRetryablePreparedPostIdentityFailure(result) {
    return Boolean(result && result.retryableIdentityMismatch);
  }

  function classifyPreparedPostFailure(rawMessage) {
    const technicalDetails = String(rawMessage || "").trim();
    if (isDetachedSignatureVerificationFailure(technicalDetails)) {
      return {
        friendlyMessage: "The browser signature did not match this prepared post. Refreshing the draft and trying again.",
        technicalDetails: technicalDetails,
      };
    }

    return {
      friendlyMessage: technicalDetails || "Unable to finish signed post.",
      technicalDetails: "",
    };
  }

  function finalPreparedPostFailure(result) {
    const technicalDetails = String((result && (result.technicalDetails || result.rawError)) || "").trim();
    if (isDetachedSignatureVerificationFailure(technicalDetails)) {
      return Object.assign({}, result, {
        error: "Could not verify the browser signature for this post. Open /account/key/ and generate a fresh browser keypair before posting.",
        technicalDetails: technicalDetails,
      });
    }

    return result;
  }

  function finalPreparedApprovalFailure(result) {
    const technicalDetails = String((result && (result.technicalDetails || result.rawError)) || "").trim();
    if (isDetachedSignatureVerificationFailure(technicalDetails)) {
      return Object.assign({}, result, {
        error: "Could not verify the browser signature for this approval. Open /account/key/ and generate a fresh browser keypair before trying again.",
        technicalDetails: technicalDetails,
      });
    }

    return result;
  }

  async function prepareReplyFormForSigning(form) {
    await ensureCurrentComposeAuthorIdentity(form);
    const result = await submitUrlEncoded("/api/prepare_reply", collectReplySubmitFields(form));
    return parsePreparedPostJsonResponse(result.text, result.serverTiming, "Unable to prepare reply for signing.");
  }

  async function prepareThreadFormForSigning(form) {
    await ensureCurrentComposeAuthorIdentity(form);
    const result = await submitUrlEncoded(threadPrepareApiPath(form), collectThreadSubmitFields(form));
    return parsePreparedPostJsonResponse(result.text, result.serverTiming, "Unable to prepare thread for signing.");
  }

  async function signCanonicalRecord(canonicalRecord, expectedIdentityId) {
    const privateKeyArmored = localStorage.getItem(storageKeys.privateKey) || "";
    if (!privateKeyArmored) {
      throw new Error("No saved browser private key is available to sign this post.");
    }

    const publicKeyArmored = localStorage.getItem(storageKeys.publicKey) || "";
    if (!publicKeyArmored) {
      throw new Error("No saved browser public key is available to match this signature.");
    }

    const openpgp = await ensureOpenPgpApi(["readKey", "readPrivateKey", "createMessage", "sign"]);
    const publicKey = await openpgp.readKey({ armoredKey: publicKeyArmored });
    const privateKey = await openpgp.readPrivateKey({ armoredKey: privateKeyArmored });
    const publicFingerprint = String(publicKey.getFingerprint ? publicKey.getFingerprint() : "").trim().toUpperCase();
    const privateFingerprint = String(privateKey.getFingerprint ? privateKey.getFingerprint() : "").trim().toUpperCase();
    if (publicFingerprint === "" || privateFingerprint === "" || publicFingerprint !== privateFingerprint) {
      throw buildFriendlyError(
        "Saved browser private key does not match the published public key. Open /account/key/ and generate or restore a matching browser keypair.",
        `public_key_fingerprint=${publicFingerprint || "unknown"} private_key_fingerprint=${privateFingerprint || "unknown"}`
      );
    }

    const assertExpectedIdentity = function () {
      if (expectedIdentityId && ("openpgp:" + publicFingerprint.toLowerCase() !== expectedIdentityId
        || localStorage.getItem(storageKeys.publicKey) !== publicKeyArmored
        || localStorage.getItem(storageKeys.privateKey) !== privateKeyArmored)) {
        const error = new Error("Your browser identity changed. Try again when it has finished changing.");
        error.code = "identity_changed";
        throw error;
      }
    };
    assertExpectedIdentity();

    localStorage.setItem(storageKeys.fingerprint, publicFingerprint);
    const message = await openpgp.createMessage({ text: canonicalRecord });
    const signature = await openpgp.sign({
      message: message,
      signingKeys: privateKey,
      detached: true,
    });
    assertExpectedIdentity();

    return normalizeNewlines(String(signature || "")).trim() + "\n";
  }

  function preparedPostAuthorIdentityId(prepared) {
    const canonicalRecord = String((prepared && prepared.canonicalRecord) || "");
    const match = canonicalRecord.match(/^Author-Identity-ID:\s*(openpgp:[a-f0-9]{40})\s*$/im);
    if (match) {
      return match[1].toLowerCase();
    }

    return "";
  }

  function preparedPostIdentityMismatch(fields, prepared) {
    const currentIdentityId = currentAuthorIdentityId();
    const fieldIdentityId = String((fields && fields.author_identity_id) || "").trim().toLowerCase();
    const preparedIdentityId = preparedPostAuthorIdentityId(prepared);
    if (currentIdentityId === "") {
      return {
        ok: false,
        error: "Browser identity changed before this post could be signed. Refreshing the draft and trying again.",
        rawError: "Prepared post author identity mismatch: missing current browser identity.",
        technicalDetails: `current_identity_id=missing field_author_identity_id=${fieldIdentityId || "missing"} prepared_author_identity_id=${preparedIdentityId || "missing"}`,
        retryableIdentityMismatch: true,
        serverTiming: prepared && prepared.serverTiming ? prepared.serverTiming : {},
      };
    }

    if ((fieldIdentityId && fieldIdentityId !== currentIdentityId) || (preparedIdentityId && preparedIdentityId !== currentIdentityId)) {
      return {
        ok: false,
        error: "Browser identity changed before this post could be signed. Refreshing the draft and trying again.",
        rawError: "Prepared post author identity mismatch.",
        technicalDetails: `current_identity_id=${currentIdentityId} field_author_identity_id=${fieldIdentityId || "missing"} prepared_author_identity_id=${preparedIdentityId || "missing"}`,
        retryableIdentityMismatch: true,
        serverTiming: prepared && prepared.serverTiming ? prepared.serverTiming : {},
      };
    }

    return null;
  }

  function composeAudioFile(form) {
    return Boolean(window.ForumAudioUpload && window.ForumAudioUpload.has(form));
  }

  function audioSignedLine(state, hash) {
    const ms = Math.max(1, Math.round(state.milliseconds || 0));
    return "Audio-v1: " + [hash, state.type, state.file.size, ms].join(" ");
  }

  function composeImageFile(form) {
    if (window.ForumImageUpload) return window.ForumImageUpload.has(form);
    const field = form.querySelector('[name="image"]');
    return field && field.files && field.files[0] || null;
  }

  const PHOTO_DETAIL_LINE = /^Photo-(?:Camera|Lens|Exposure|Taken|Location): [^\x00-\x1f\x7f]{1,120}$/;

  async function imageSignedFields(fields, preparedImage, description, photoLines = []) {
    if (!Array.isArray(photoLines) || photoLines.some(line => !PHOTO_DETAIL_LINE.test(line))) throw new Error("Photo details are malformed. Remove the image and attach it again.");
    const file = preparedImage.file, width = preparedImage.width, height = preparedImage.height;
    if (new TextEncoder().encode(description).length > 500 || /[\x00-\x1f\x7f]/.test(description)) throw new Error("Image descriptions must be at most 500 bytes and contain no control characters.");
    const hash = Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256", await file.arrayBuffer())), b => b.toString(16).padStart(2, "0")).join("");
    if (fields.body.includes("Image-v1:")) throw new Error("Remove the existing image reference before attaching a new image.");
    const encodedDescription = encodeURIComponent(description).replace(/[!'()*]/g, c => "%" + c.charCodeAt(0).toString(16).toUpperCase());
    fields.body = fields.body.trimEnd() + "\n\nImage-v1: " + [hash, file.type === "image/png" ? "png" : "jpg", file.size, width, height].join(" ") + (encodedDescription ? " " + encodedDescription : "") + photoLines.map(line => "\n" + line).join("");
    return fields;
  }

  async function submitImageCompose(form) {
    if (!navigator.onLine || !window.crypto || !window.crypto.subtle) throw new Error("Image publication requires an online HTTPS connection (or localhost).");
    const withImage = Boolean(composeImageFile(form));
    const withAudio = composeAudioFile(form);
    if (withImage && !window.ForumImageUpload) throw new Error("Image preparation is unavailable. Reload and select the image again.");
    if (withImage) window.ForumImageUpload.lock(form, true);
    if (withAudio) window.ForumAudioUpload.lock(form, true);
    try {
    if (withImage) await window.ForumImageUpload.assertEligible(form);
    if (withAudio) await window.ForumAudioUpload.assertEligible(form);
    const preparedImage = withImage ? await window.ForumImageUpload.ready(form) : null;
    const preparedAudio = withAudio ? await window.ForumAudioUpload.ready(form) : null;
    let fields = collectSignedSubmitFields(form);
    if (preparedImage) fields = await imageSignedFields(fields, preparedImage, composeFormFieldValue(form, "image_description").trim(), window.ForumImageUpload.chosenLines(form));
    if (preparedAudio) {
      if (fields.body.includes("Audio-v1:")) throw new Error("Remove the existing audio reference before attaching new audio.");
      const audioHash = Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256", await preparedAudio.file.arrayBuffer())), b => b.toString(16).padStart(2, "0")).join("");
      fields.body = fields.body.trimEnd() + "\n\n" + audioSignedLine(preparedAudio, audioHash);
    }
    const file = preparedImage ? preparedImage.file : null;
    const identity = JSON.stringify(fields);
    let pending = form.__pendingImagePost;
    if (!pending || pending.identity !== identity) {
      const response = await submitUrlEncoded(isReplyComposeForm(form) ? "/api/prepare_reply" : threadPrepareApiPath(form), fields);
      const prepared = parsePreparedPostJsonResponse(response.text, response.serverTiming, "Unable to prepare image post.");
      if (!prepared.ok) throw new Error(prepared.error);
      pending = { identity: identity, prepared: prepared, signature: await signCanonicalRecord(prepared.canonicalRecord) };
      form.__pendingImagePost = pending;
    }
    // Keep the exact prepared record on failure; retry cannot create a second post.
    if (preparedImage && preparedImage !== form.__imageState) throw new Error('The attachment changed. Review the draft and retry.');
    if (preparedAudio && preparedAudio !== form.__audioState) throw new Error('The attachment changed. Review the draft and retry.');
    const currentIdentity = await (form.__imageIdentity || form.__audioIdentity)();
    if (fields.author_identity_id !== currentIdentity) throw new Error('The signing identity changed. Review the draft and retry.');
    return await finalizePreparedPost(Object.assign({}, fields, { imageFile: file, audioFile: preparedAudio ? preparedAudio.file : null }), pending.prepared, pending.signature);
    } catch (error) {
      // The browser trusts its note that this name may attach images (image_upload.js); the server's
      // refusal is what ends it.
      if (withImage && /^Image attachments require /.test(String(error && error.message))) void window.ForumImageUpload.refused(form);
      throw error;
    } finally {
      if (withImage) window.ForumImageUpload.lock(form, false);
      if (withAudio) window.ForumAudioUpload.lock(form, false);
    }
  }

  async function finalizePreparedPost(fields, prepared, detachedSignature) {
    const payload = {
      prepare_token: prepared.prepareToken,
      post_id: prepared.postId,
      record_path: prepared.recordPath,
      author_identity_id: fields.author_identity_id,
      canonical_record: prepared.canonicalRecord,
      detached_signature: detachedSignature,
    };
    let result;
    if (fields.imageFile || fields.audioFile) {
      const data = new FormData();
      Object.entries(payload).forEach(([key, value]) => {
        // Multipart string fields normalize LF to CRLF. Preserve signed bytes exactly.
        if (key === "canonical_record") data.append("canonical_record_base64", btoa(Array.from(new TextEncoder().encode(value), b => String.fromCharCode(b)).join("")));
        else data.append(key, value);
      });
      if (fields.imageFile) data.append("image", fields.imageFile);
      if (fields.audioFile) data.append("audio", fields.audioFile);
      const response = await fetch("/api/create_prepared_post", { method: "POST", credentials: "same-origin", body: data });
      result = { text: await response.text(), serverTiming: {} };
    } else {
      result = await submitUrlEncoded("/api/create_prepared_post", payload);
    }
    return parsePreparedPostJsonResponse(result.text, result.serverTiming, "Unable to finalize signed post.");
  }

  async function signAndFinalizePreparedPost(fields, prepared, timing) {
    const mismatch = preparedPostIdentityMismatch(fields, prepared);
    if (mismatch) {
      return mismatch;
    }

    markActionTiming(timing, "forum_signing_start");
    const detachedSignature = await signCanonicalRecord(prepared.canonicalRecord);
    markActionTiming(timing, "forum_signing_complete");
    const finalized = await finalizePreparedPost(fields, prepared, detachedSignature);
    finalized.serverTiming = Object.assign({}, prepared.serverTiming || {}, finalized.serverTiming || {});

    return finalized;
  }

  // Approvals from the pending page can run several at once; they share one identity check.
  let approvalIdentityCheck = null;
  function sharedApprovalIdentityCheck() {
    if (!approvalIdentityCheck) {
      approvalIdentityCheck = Promise.resolve(ensureActionIdentity(null, null)).finally(function () {
        approvalIdentityCheck = null;
      });
    }
    return approvalIdentityCheck;
  }

  // Time limits per approval step. A step that runs out fails with its name and how long it waited.
  const APPROVAL_STEP_LIMITS_MS = {
    "approval: identity": 30000,
    "approval: prepare": 30000,
    "approval: sign": 30000,
    "approval: create": 60000,
  };

  async function approvalStep(step, options, run) {
    if (typeof options.onStep === "function") {
      options.onStep(step);
    }
    const limitMs = (options.stepLimitsMs && options.stepLimitsMs[step]) || APPROVAL_STEP_LIMITS_MS[step];
    const controller = typeof AbortController === "function" ? new AbortController() : null;
    const started = Date.now();
    let timer = null;
    const timeout = new Promise(function (resolve, reject) {
      timer = setTimeout(function () {
        if (controller) {
          controller.abort();
        }
        const error = new Error(`${step} did not finish within ${Math.round(limitMs / 1000)} seconds.`);
        error.name = "TimeoutError";
        reject(error);
      }, limitMs);
    });
    try {
      return await Promise.race([run(controller ? controller.signal : null), timeout]);
    } catch (error) {
      if (error && typeof error === "object" && !error.step) {
        error.step = step;
        error.waitedMs = Date.now() - started;
      }
      throw error;
    } finally {
      clearTimeout(timer);
    }
  }

  async function submitSignedApproval(profileSlug, options = {}) {
    await approvalStep("approval: identity", options, sharedApprovalIdentityCheck);
    const authorIdentityId = currentAuthorIdentityId();
    if (!authorIdentityId) {
      return {
        ok: false,
        error: "No saved browser identity is available to sign this approval.",
        technicalDetails: "Approval signing requires a stored browser fingerprint.",
      };
    }

    const preparedResponse = await approvalStep("approval: prepare", options, function (signal) {
      return submitUrlEncoded("/api/prepare_approval", {
        profile_slug: String(profileSlug || ""),
      }, signal);
    });
    const prepared = parsePreparedPostJsonResponse(
      preparedResponse.text,
      preparedResponse.serverTiming,
      "Unable to prepare approval for signing."
    );
    if (!prepared.ok) {
      return prepared;
    }

    const mismatch = preparedPostIdentityMismatch({ author_identity_id: authorIdentityId }, prepared);
    if (mismatch) {
      return mismatch;
    }

    const review = prepared.approvalReview;
    if (!review || !review.label || !review.consequence || !review.target_identity_id) {
      return { ok: false, error: "Approval review is unavailable. Refresh and try again." };
    }
    if (options.confirm !== false && !window.confirm(review.label + "?\n\n" + review.consequence + "\n\nAccount key: " + review.target_identity_id)) {
      return { ok: false, error: "Approval cancelled. No key was approved." };
    }

    const detachedSignature = await approvalStep("approval: sign", options, function () {
      return signCanonicalRecord(prepared.canonicalRecord);
    });
    const finalizedResponse = await approvalStep("approval: create", options, function (signal) {
      return submitUrlEncoded("/api/create_prepared_approval", {
        prepare_token: prepared.prepareToken,
        post_id: prepared.postId,
        record_path: prepared.recordPath,
        author_identity_id: authorIdentityId,
        canonical_record: prepared.canonicalRecord,
        detached_signature: detachedSignature,
      }, signal);
    });
    const finalized = parsePreparedPostJsonResponse(
      finalizedResponse.text,
      finalizedResponse.serverTiming,
      "Unable to finalize signed approval."
    );
    finalized.serverTiming = Object.assign({}, prepared.serverTiming || {}, finalized.serverTiming || {});

    return finalPreparedApprovalFailure(finalized);
  }

  // Confirm that a waiting key of this account may read its messages: prepare the confirm record,
  // sign it with this browser's key, submit. Pass back result.signed to retry: the exact signed
  // request is repeated, and the server treats a repeat of an accepted confirm as success.
  async function submitSignedPrivateAccessConfirmation(targetIdentityId, options = {}) {
    let signed = options.signed || null;
    const fallback = "Couldn't confirm this key.";
    if (!signed) {
      const actorIdentityId = currentAuthorIdentityId();
      if (!actorIdentityId) {
        return { ok: false, error: "No saved browser identity is available to sign this confirm.", signed: null, serverTiming: {} };
      }
      const preparedResponse = await submitUrlEncoded("/api/prepare_private_access_confirmation", {
        actor_identity_id: actorIdentityId,
        target_identity_id: String(targetIdentityId || ""),
      });
      const prepared = parsePreparedPostJsonResponse(preparedResponse.text, preparedResponse.serverTiming, fallback);
      if (!prepared.ok) {
        return Object.assign(prepared, { signed: null });
      }
      signed = {
        prepare_token: prepared.prepareToken,
        canonical_record: prepared.canonicalRecord,
        detached_signature: await signCanonicalRecord(prepared.canonicalRecord, actorIdentityId),
      };
    }

    const response = await submitUrlEncoded("/api/confirm_private_access", signed);
    let data = null;
    try {
      data = JSON.parse(String(response.text || ""));
    } catch (error) {
      data = null;
    }
    if (!data || data.status !== "ok") {
      return { ok: false, error: data && data.error ? String(data.error) : fallback, signed: signed, serverTiming: response.serverTiming };
    }

    return { ok: true, hasAccess: data.has_access === true, signed: signed, serverTiming: response.serverTiming };
  }

  function parseRetractionResponse(text, serverTiming, fallbackMessage) {
    let data = null;
    try {
      data = JSON.parse(String(text || ""));
    } catch (error) {
      data = null;
    }

    if (!data || data.status !== "ok") {
      const rawError = data && data.error ? String(data.error) : fallbackMessage;
      const classified = classifyPreparedPostFailure(rawError);
      return {
        ok: false,
        error: classified.friendlyMessage,
        rawError: rawError,
        technicalDetails: classified.technicalDetails,
        serverTiming: serverTiming || {},
      };
    }

    return {
      ok: true,
      prepareToken: data.prepare_token || "",
      postId: data.post_id || "",
      threadId: data.thread_id || "",
      recordPath: data.record_path || "",
      canonicalRecord: data.canonical_record || "",
      alreadyRetracted: data.already_retracted === true,
      retractionStatus: data.retraction_status || "",
      cleanupStatus: data.cleanup_status || "",
      labelCleanupStatus: data.label_cleanup_status || "",
      failedStep: data.failed_step || "",
      commitSha: data.commit_sha || "",
      serverTiming: serverTiming || {},
    };
  }

  async function submitSignedRetraction(postId) {
    await ensureActionIdentity(null, null);
    const actorIdentityId = currentAuthorIdentityId();
    if (!actorIdentityId) {
      return {
        ok: false,
        error: "No saved browser identity is available to sign this retraction.",
        technicalDetails: "Retraction signing requires a stored browser fingerprint.",
      };
    }

    const preparedResponse = await submitUrlEncoded("/api/prepare_retraction", {
      target_id: String(postId || ""),
      actor_identity_id: actorIdentityId,
    });
    const prepared = parseRetractionResponse(
      preparedResponse.text,
      preparedResponse.serverTiming,
      "Unable to prepare the retraction for signing."
    );
    if (!prepared.ok || prepared.alreadyRetracted) {
      return prepared;
    }

    const detachedSignature = await signCanonicalRecord(prepared.canonicalRecord);
    const finalizedResponse = await submitUrlEncoded("/api/create_prepared_retraction", {
      prepare_token: prepared.prepareToken,
      target_id: prepared.postId,
      record_path: prepared.recordPath,
      actor_identity_id: actorIdentityId,
      canonical_record: prepared.canonicalRecord,
      detached_signature: detachedSignature,
    });
    const finalized = parseRetractionResponse(
      finalizedResponse.text,
      finalizedResponse.serverTiming,
      "Unable to finalize the signed retraction."
    );
    finalized.serverTiming = Object.assign({}, prepared.serverTiming || {}, finalized.serverTiming || {});

    return finalized;
  }

  // Switches how an existing post displays; the signer must be its author or an operator.
  async function submitSignedPostFormat(postId, bodyFormat) {
    await ensureActionIdentity(null, null);
    const actorIdentityId = currentAuthorIdentityId();
    if (!actorIdentityId) {
      return { ok: false, error: "No saved browser identity is available to sign this change." };
    }
    const parse = function (response, fallback) {
      try {
        const data = JSON.parse(response.text);
        if (data && data.status === "ok") return { ok: true, data: data };
        return { ok: false, error: (data && data.error) || fallback };
      } catch (error) {
        return { ok: false, error: fallback };
      }
    };
    const prepared = parse(await submitUrlEncoded("/api/prepare_post_format", {
      post_id: String(postId || ""),
      body_format: String(bodyFormat || ""),
      actor_identity_id: actorIdentityId,
    }), "Unable to prepare the format change.");
    if (!prepared.ok) return prepared;
    const record = prepared.data;
    const detachedSignature = await signCanonicalRecord(record.canonical_record);
    return parse(await submitUrlEncoded("/api/create_prepared_post_format", {
      prepare_token: record.prepare_token,
      post_id: record.post_id,
      record_path: record.record_path,
      actor_identity_id: actorIdentityId,
      canonical_record: record.canonical_record,
      detached_signature: detachedSignature,
    }), "Unable to save the format change.");
  }

  async function retrySignedPreparedPostAfterDetachedFailure(form, prepare, timing, previousResult) {
    markActionTiming(timing, "forum_signature_retry_start");
    await ensureCurrentComposeAuthorIdentity(form);
    const prepared = await prepare(form);
    markActionTiming(timing, "forum_signature_retry_prepare_complete");
    if (!prepared.ok) {
      prepared.serverTiming = Object.assign({}, previousResult.serverTiming || {}, prepared.serverTiming || {});
      return prepared;
    }

    const fields = collectSignedSubmitFields(form);
    const finalized = await signAndFinalizePreparedPost(fields, prepared, timing);
    finalized.serverTiming = Object.assign({}, previousResult.serverTiming || {}, prepared.serverTiming || {}, finalized.serverTiming || {});
    markActionTiming(timing, "forum_signature_retry_complete", { status: finalized.ok ? "ok" : "error" });

    return finalPreparedPostFailure(finalized);
  }

  async function recoverSignedPreparedPostIfNeeded(form, prepare, fields, timing, result, onRetry) {
    const rawError = result && (result.rawError || result.technicalDetails || result.error);
    if (!result || result.ok || (!isDetachedSignatureVerificationFailure(rawError) && !isRetryablePreparedPostIdentityFailure(result))) {
      return result;
    }

    if (typeof onRetry === "function") {
      onRetry();
    }

    return retrySignedPreparedPostAfterDetachedFailure(form, prepare, timing, result);
  }

  async function submitSignedPreparedPost(form, prepare, timing) {
    await ensureCurrentComposeAuthorIdentity(form);
    const fields = collectSignedSubmitFields(form);
    const prepared = await prepare(form);
    markActionTiming(timing, "forum_prepare_complete");
    if (!prepared.ok) {
      return prepared;
    }

    const finalized = await signAndFinalizePreparedPost(fields, prepared, timing);
    return recoverSignedPreparedPostIfNeeded(form, prepare, fields, timing, finalized);
  }

  async function submitSignedReplyFormToApi(form, timing) {
    return submitSignedPreparedPost(form, prepareReplyFormForSigning, timing);
  }

  async function submitSignedThreadFormToApi(form, timing) {
    return submitSignedPreparedPost(form, prepareThreadFormForSigning, timing);
  }

  async function prepareOutboxPost(kind, payload) {
    await ensureActionIdentity(null, null);
    const authorIdentityId = currentAuthorIdentityId();
    if (!authorIdentityId) {
      return { ok: false, error: "No saved browser identity is available to sign this post." };
    }

    const isReply = kind === "reply";
    if (!isReply && kind !== "thread") {
      return { ok: false, error: "This Outbox item cannot be sent as a post." };
    }
    const fields = isReply
      ? {
        thread_id: String((payload && payload.threadId) || ""),
        parent_id: String((payload && payload.parentId) || ""),
        board_tags: String((payload && payload.boardTags) || "general"),
        body: String((payload && payload.body) || ""),
        body_format: String((payload && payload.bodyFormat) || ""),
        theme: String((payload && payload.theme) || ""),
        author_identity_id: authorIdentityId,
      }
      : {
        board_tags: String((payload && payload.boardTags) || "general"),
        subject: String((payload && payload.subject) || ""),
        body: String((payload && payload.body) || ""),
        body_format: String((payload && payload.bodyFormat) || ""),
        theme: String((payload && payload.theme) || ""),
        author_identity_id: authorIdentityId,
      };
    const response = await submitUrlEncoded(isReply ? "/api/prepare_reply" : "/api/prepare_thread", fields);
    const prepared = parsePreparedPostJsonResponse(
      response.text,
      response.serverTiming,
      isReply ? "Unable to prepare reply for signing." : "Unable to prepare thread for signing."
    );
    return { ok: prepared.ok, fields: fields, prepared: prepared, error: prepared.error || "" };
  }

  async function finalizeOutboxPost(fields, prepared) {
    const finalized = await signAndFinalizePreparedPost(fields, prepared, null);
    return finalPreparedPostFailure(finalized);
  }

  async function submitUnsignedReplyFormToApi(form) {
    const response = await fetch("/api/create_reply", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
      },
      body: new URLSearchParams(collectReplySubmitFields(form)).toString(),
    });

    const text = await response.text();
    return parseCreateReplyResponse(
      text,
      parseServerTimingHeader(response.headers && typeof response.headers.get === "function"
        ? response.headers.get("Server-Timing")
        : "")
    );
  }

  async function submitUnsignedThreadFormToApi(form) {
    const response = await fetch(threadCreateApiPath(form), {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
      },
      body: new URLSearchParams(collectThreadSubmitFields(form)).toString(),
    });

    const text = await response.text();
    return parseCreateThreadResponse(
      text,
      parseServerTimingHeader(response.headers && typeof response.headers.get === "function"
        ? response.headers.get("Server-Timing")
        : "")
    );
  }

  if (typeof window !== "undefined") {
    window.__forumComposeNormalization = {
      collectReplySubmitFields: collectReplySubmitFields,
      collectThreadSubmitFields: collectThreadSubmitFields,
      canonicalReplyUrl: canonicalReplyUrl,
      canonicalThreadUrl: canonicalThreadUrl,
      createPendingReplyCard: createPendingReplyCard,
      createPendingThreadShell: createPendingThreadShell,
      clearPendingComposeArtifacts: clearPendingComposeArtifacts,
      insertPendingReplyCard: insertPendingReplyCard,
      insertPendingThreadShell: insertPendingThreadShell,
      isInlineReplyComposer: isInlineReplyComposer,
      cleanQuoteText: cleanQuoteText,
      isQuoteComposeForm: isQuoteComposeForm,
      isReplyComposeForm: isReplyComposeForm,
      isThreadComposeForm: isThreadComposeForm,
      normalizeComposeAscii: normalizeComposeAscii,
      normalizeComposeText: normalizeComposeText,
      parseCreateThreadResponse: parseCreateThreadResponse,
      parseCreateReplyResponse: parseCreateReplyResponse,
      parsePreparedPostJsonResponse: parsePreparedPostJsonResponse,
      parseServerTimingHeader: parseServerTimingHeader,
      prepareReplyFormForSigning: prepareReplyFormForSigning,
      prepareThreadFormForSigning: prepareThreadFormForSigning,
      signCanonicalRecord: signCanonicalRecord,
      submitReplyFormToApi: submitUnsignedReplyFormToApi,
      submitThreadFormToApi: submitUnsignedThreadFormToApi,
      submitSignedReplyFormToApi: submitSignedReplyFormToApi,
      submitSignedThreadFormToApi: submitSignedThreadFormToApi,
      submitUnsignedReplyFormToApi: submitUnsignedReplyFormToApi,
      submitUnsignedThreadFormToApi: submitUnsignedThreadFormToApi,
      threadCreateApiPath: threadCreateApiPath,
      threadPrepareApiPath: threadPrepareApiPath,
    };
  }

  // The keychain: every key this browser has held for the site, kept beside the active key
  // (forum_pki_*), so replacing the active key never loses the old one. Browser state, not a record.
  const keychainStorageKey = "forum_pki_keychain";

  function keychainFingerprint(value) {
    return String(value || "").trim().replace(/^openpgp:/i, "").toUpperCase();
  }

  function keychainEntries() {
    try {
      const parsed = JSON.parse(localStorage.getItem(keychainStorageKey) || "[]");
      return Array.isArray(parsed) ? parsed.filter(function (entry) {
        return entry && /^[A-F0-9]{40}$/.test(String(entry.fingerprint || "")) && String(entry.privateKey || "") !== "";
      }) : [];
    } catch (error) {
      return [];
    }
  }

  function writeKeychain(entries) {
    if (entries.length === 0) {
      localStorage.removeItem(keychainStorageKey);
      return;
    }
    const text = JSON.stringify(entries);
    localStorage.setItem(keychainStorageKey, text);
    if (localStorage.getItem(keychainStorageKey) !== text) {
      throw new Error("The keychain did not read back after saving.");
    }
  }

  // Adds a key, or updates the name of one already there. No key appears twice.
  function addToKeychain(identity) {
    const fingerprint = keychainFingerprint(identity.fingerprint);
    const privateKey = String(identity.privateKey || "");
    if (!/^[A-F0-9]{40}$/.test(fingerprint) || privateKey === "") {
      return false;
    }
    const entries = keychainEntries();
    const existing = entries.find(function (entry) { return entry.fingerprint === fingerprint; });
    const username = String(identity.username || "guest");
    if (existing) {
      if (existing.username === username) return true;
      existing.username = username;
    } else {
      entries.push({
        fingerprint: fingerprint,
        username: username,
        publicKey: String(identity.publicKey || ""),
        privateKey: privateKey,
        addedAt: new Date().toISOString(),
      });
    }
    writeKeychain(entries);
    return true;
  }

  function activeKeyIdentity() {
    return {
      username: localStorage.getItem(storageKeys.username) || "guest",
      publicKey: localStorage.getItem(storageKeys.publicKey) || "",
      privateKey: localStorage.getItem(storageKeys.privateKey) || "",
      fingerprint: localStorage.getItem(storageKeys.fingerprint) || "",
    };
  }

  // Before the active key is replaced: keep it, or refuse the change so nothing is lost.
  function keepActiveKeyBeforeReplacing() {
    try {
      addToKeychain(activeKeyIdentity());
    } catch (error) {
      const failure = new Error("This browser couldn’t keep its current key, so it wasn’t replaced. Free some browser storage and try again.");
      failure.technicalDetails = "Step: save the current key to the keychain (" + keychainStorageKey + ")\nError: " + (error && error.message ? error.message : String(error));
      throw failure;
    }
  }

  // After a key becomes active. It is already in use, so a failure here only costs the copy.
  function rememberActiveKey() {
    try {
      return addToKeychain(activeKeyIdentity());
    } catch (error) {
      if (window.console && typeof window.console.warn === "function") {
        window.console.warn("Keychain: could not add the active key.", error);
      }
      return false;
    }
  }

  // Connect once set a replaced key aside in one slot (forum_pki_previous_*). Move it into the
  // keychain, and delete the slot only once the keychain holds it.
  function migratePreviousKey() {
    const prefix = "forum_pki_previous_";
    try {
      const previous = {
        username: localStorage.getItem(prefix + "username") || "guest",
        publicKey: localStorage.getItem(prefix + "public_key") || "",
        privateKey: localStorage.getItem(prefix + "private_key") || "",
        fingerprint: localStorage.getItem(prefix + "fingerprint") || "",
      };
      if (previous.privateKey === "") return false;
      addToKeychain(previous);
      const fingerprint = keychainFingerprint(previous.fingerprint);
      if (!keychainEntries().some(function (entry) { return entry.fingerprint === fingerprint && entry.privateKey === previous.privateKey; })) {
        return false;
      }
      ["private_key", "public_key", "fingerprint", "username", "published_fingerprint"].forEach(function (field) {
        localStorage.removeItem(prefix + field);
      });
      return true;
    } catch (error) {
      if (window.console && typeof window.console.warn === "function") {
        window.console.warn("Keychain: could not move forum_pki_previous_* into the keychain; it was left in place.", error);
      }
      return false;
    }
  }

  function keychainSummary() {
    const active = keychainFingerprint(localStorage.getItem(storageKeys.fingerprint));
    return keychainEntries().map(function (entry) {
      return { fingerprint: entry.fingerprint, username: entry.username, addedAt: entry.addedAt, active: entry.fingerprint === active };
    });
  }

  // Undo after Remove: the removed key waits here for five minutes, across reloads, then is gone.
  const removedKeyStorageKey = "forum_pki_removed";
  const removedKeyUndoMilliseconds = 5 * 60 * 1000;

  function loadClearedKeypairBackup() {
    let record = null;
    try {
      record = JSON.parse(localStorage.getItem(removedKeyStorageKey) || "null");
    } catch (error) {
      record = null;
    }
    const age = record ? Date.now() - Number(record.removedAt) : NaN;
    if (!record || !record.entry || String(record.entry.privateKey || "") === "" || !(age >= 0 && age < removedKeyUndoMilliseconds)) {
      if (localStorage.getItem(removedKeyStorageKey) !== null) localStorage.removeItem(removedKeyStorageKey);
      return null;
    }
    return record;
  }

  // Keeps the key being removed for Undo. Throws if it can't, so nothing is removed unkept.
  function saveClearedKeypairBackup(fingerprint) {
    const active = keychainFingerprint(localStorage.getItem(storageKeys.fingerprint));
    const entry = keychainEntries().find(function (candidate) { return candidate.fingerprint === fingerprint; })
      || (fingerprint === active ? Object.assign(activeKeyIdentity(), { fingerprint: active, addedAt: new Date().toISOString() }) : null);
    if (!entry || String(entry.privateKey || "") === "") {
      return null;
    }
    const record = {
      entry: entry,
      wasActive: fingerprint === active,
      publishedFingerprint: fingerprint === active ? localStorage.getItem(storageKeys.publishedFingerprint) || "" : "",
      composePromptCancelled: fingerprint === active ? localStorage.getItem(storageKeys.composePromptCancelled) || "" : "",
      // The key in use once the removal is done; a different one later means the removal is old news.
      activeAfter: fingerprint === active ? "" : active,
      removedAt: Date.now(),
    };
    const text = JSON.stringify(record);
    localStorage.setItem(removedKeyStorageKey, text);
    if (localStorage.getItem(removedKeyStorageKey) !== text) {
      throw new Error("The removed key could not be kept for Undo.");
    }
    return record;
  }

  // The removal Account still mentions (message and Undo): only while the key in use is the one
  // that was in use right after it. A key made in the background by a first post, an import or a
  // switch ends the notice; Undo's record itself still expires on its own.
  function pendingRemovalNotice() {
    const record = loadClearedKeypairBackup();
    if (!record) {
      return null;
    }
    const expected = typeof record.activeAfter === "string" ? record.activeAfter : (record.wasActive ? "" : null);
    const active = keychainFingerprint(localStorage.getItem(storageKeys.fingerprint));
    return expected === null || keychainFingerprint(expected) === active ? record : null;
  }

  function clearClearedKeypairBackup() {
    localStorage.removeItem(removedKeyStorageKey);
  }

  // Puts the removed key back in the keychain. It becomes active again only if no key is active now;
  // otherwise Use this key switches to it.
  function restoreClearedKeypairBackup() {
    const record = loadClearedKeypairBackup();
    if (!record) {
      return false;
    }
    addToKeychain(record.entry);
    if (!hasBrowserKeypair()) {
      localStorage.setItem(storageKeys.username, record.entry.username || "guest");
      localStorage.setItem(storageKeys.publicKey, record.entry.publicKey || "");
      localStorage.setItem(storageKeys.privateKey, record.entry.privateKey);
      localStorage.setItem(storageKeys.fingerprint, record.entry.fingerprint);
      if (record.wasActive && record.publishedFingerprint) {
        localStorage.setItem(storageKeys.publishedFingerprint, record.publishedFingerprint);
      } else {
        localStorage.removeItem(storageKeys.publishedFingerprint);
      }
      if (record.wasActive && record.composePromptCancelled) {
        localStorage.setItem(storageKeys.composePromptCancelled, record.composePromptCancelled);
      } else {
        localStorage.removeItem(storageKeys.composePromptCancelled);
      }
    }
    clearClearedKeypairBackup();
    return true;
  }

  let undoExpiryTimer = null;

  function renderUndoState(root) {
    const undoLink = root.querySelector('[data-action="undo-clear-browser-key"]');
    if (!undoLink) {
      return;
    }

    const record = pendingRemovalNotice();
    undoLink.hidden = !record;
    // Hide Undo when its window ends, even if nothing else redraws the page.
    if (undoExpiryTimer && typeof window.clearTimeout === "function") window.clearTimeout(undoExpiryTimer);
    undoExpiryTimer = record && typeof window.setTimeout === "function" ? window.setTimeout(function () {
      undoExpiryTimer = null;
      renderSavedState(root);
    }, Math.max(0, Number(record.removedAt) + removedKeyUndoMilliseconds - Date.now()) + 50) : null;
  }

  function normalizeUsername(value) {
    const normalized = String(value || "")
      .trim()
      .toLowerCase()
      .replace(/[^a-z0-9._-]+/g, "-")
      .replace(/^-+|-+$/g, "");

    return normalized || "guest";
  }

  function currentAuthorIdentityId() {
    const fingerprint = (localStorage.getItem(storageKeys.fingerprint) || "")
      .trim()
      .toLowerCase();
    if (!fingerprint) {
      return "";
    }

    return `openpgp:${fingerprint}`;
  }

  function authorIdentityIdForFingerprint(fingerprint) {
    const normalized = String(fingerprint || "").trim().toLowerCase();
    return normalized ? `openpgp:${normalized}` : "";
  }

  function profileSlugForFingerprint(fingerprint) {
    const normalized = String(fingerprint || "").trim().toLowerCase();
    return normalized ? `openpgp-${normalized}` : "";
  }

  function preferredIdentityHint() {
    const identityId = currentAuthorIdentityId();
    if (identityId) {
      return identityId;
    }

    return normalizeUsername(localStorage.getItem(storageKeys.username) || "guest");
  }

  async function syncIdentityHint(value, timing) {
    if (/^openpgp:/.test(value) && !isRegisteredIdentity()) {
      return;
    }
    const query = new URLSearchParams({ identity_hint: value }).toString();
    markActionTiming(timing, "forum_identity_hint_fetch_start");
    await fetch(`/api/set_identity_hint?${query}`, {
      method: "POST",
      credentials: "same-origin",
    });
    markActionTiming(timing, "forum_identity_hint_response");
  }

  async function clearAuthenticatedIdentity() {
    const response = await fetch("/api/clear_identity", {
      method: "POST",
      credentials: "same-origin",
    });
    const responseText = await response.text();
    if (!response.ok) {
      throw new Error(parseApiErrorResponse(responseText) || "Unable to clear the authenticated identity.");
    }
    // Signed out: a private site's offline copies go too (pwa_registration.js).
    if (typeof window.forumDropPrivateOfflineCopies === "function") {
      try { await window.forumDropPrivateOfflineCopies(); } catch (error) { console.warn("[offline reading] could not remove saved private copies", error); }
    }
  }

  async function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text);
      return;
    }

    const textarea = document.createElement("textarea");
    textarea.value = text;
    textarea.setAttribute("readonly", "readonly");
    textarea.style.position = "absolute";
    textarea.style.left = "-9999px";
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand("copy");
    document.body.removeChild(textarea);
  }

  async function readClipboardText() {
    if (typeof navigator !== "undefined"
      && navigator.clipboard
      && typeof navigator.clipboard.readText === "function") {
      try {
        return await navigator.clipboard.readText();
      } catch (error) {
        if (typeof window.prompt !== "function") {
          throw error;
        }
      }
    }

    if (typeof window.prompt === "function") {
      return window.prompt("Paste your armored private key:", "") || "";
    }

    throw new Error("Clipboard read is unavailable. Paste the private key manually.");
  }

  function setStatus(node, message, kind) {
    const technicalDetails = arguments.length > 3 && arguments[3] && typeof arguments[3].technicalDetails === "string"
      ? arguments[3].technicalDetails.trim()
      : "";
    if (!node) {
      return;
    }

    node.hidden = message.trim() === "" && technicalDetails === "";
    const messageNode = typeof node.querySelector === "function"
      ? node.querySelector('[data-role="browser-key-status-message"]')
      : null;
    if (messageNode) {
      messageNode.textContent = message;
    } else {
      node.textContent = message;
    }
    node.dataset.kind = kind || "info";
    renderTechnicalStatus(node, technicalDetails);
  }

  function createTechnicalStatusToggle(node) {
    if (!node || typeof node.appendChild !== "function" || typeof document === "undefined" || typeof document.createElement !== "function") {
      return null;
    }

    const spacer = document.createTextNode(" ");
    const toggle = document.createElement("a");
    toggle.href = "#";
    toggle.textContent = "details";
    toggle.setAttribute("data-role", "browser-key-status-technical-toggle");
    toggle.hidden = true;

    const detailsBreak = document.createElement("br");
    detailsBreak.setAttribute("data-role", "browser-key-status-technical-break");
    detailsBreak.hidden = true;

    const details = document.createElement("code");
    details.setAttribute("data-role", "browser-key-status-technical-details");
    details.hidden = true;
    details.style.whiteSpace = "pre-wrap";

    toggle.addEventListener("click", function (event) {
      event.preventDefault();
      detailsBreak.hidden = false;
      details.hidden = false;
      toggle.hidden = true;
    });

    node.appendChild(spacer);
    node.appendChild(toggle);
    node.appendChild(detailsBreak);
    node.appendChild(details);

    return {
      toggle: toggle,
      detailsBreak: detailsBreak,
      details: details,
    };
  }

  function renderTechnicalStatus(node, technicalDetails) {
    if (!node || typeof node.querySelector !== "function") {
      return;
    }

    let toggle = node.querySelector('[data-role="browser-key-status-technical-toggle"]');
    let detailsBreak = node.querySelector('[data-role="browser-key-status-technical-break"]');
    let details = node.querySelector('[data-role="browser-key-status-technical-details"]');
    if ((!toggle || !detailsBreak || !details) && technicalDetails !== "") {
      const created = createTechnicalStatusToggle(node);
      if (created) {
        toggle = created.toggle;
        detailsBreak = created.detailsBreak;
        details = created.details;
      }
    }

    if (!toggle || !detailsBreak || !details) {
      return;
    }

    if (technicalDetails === "") {
      toggle.hidden = true;
      toggle.textContent = "details";
      detailsBreak.hidden = true;
      details.hidden = true;
      details.textContent = "";
      return;
    }

    toggle.hidden = false;
    toggle.textContent = "details";
    detailsBreak.hidden = true;
    details.hidden = true;
    details.textContent = technicalDetails;
  }

  function parseApiErrorResponse(text) {
    const lines = String(text || "").trim().split("\n");
    const errorLine = lines.find(function (line) {
      return line.indexOf("error=") === 0;
    });

    if (errorLine) {
      return errorLine.slice("error=".length).trim();
    }

    return String(text || "").trim();
  }

  function classifyIdentityBootstrapFailure(rawMessage, diagnosticContext) {
    const technicalDetails = String(rawMessage || "").trim();
    const fallback = "Could not prepare your browser identity automatically. Open /account/key/ to finish manually.";

    if (technicalDetails === "") {
      return {
        friendlyMessage: fallback,
        technicalDetails: "",
      };
    }

    if (technicalDetails.indexOf("Unable to inspect OpenPGP public key.") === 0
      || technicalDetails === "OpenPGP public key is missing a fingerprint or user ID."
      || technicalDetails === "public_key is required."
      || technicalDetails === "public_key must be ASCII only.") {
      return {
        friendlyMessage: "Could not verify the new browser key automatically. Open /account/key/ to finish manually.",
        technicalDetails: technicalDetails,
      };
    }

    if (technicalDetails.indexOf("Canonical write committed at ") === 0) {
      return {
        friendlyMessage: "Your browser identity may have been saved, but the forum could not finish refreshing it automatically. Open /account/key/ to finish manually.",
        technicalDetails: technicalDetails,
      };
    }

    if (technicalDetails === "Write APIs are disabled against the committed fixture repository. Initialize a local writable copy and set FORUM_REPOSITORY_ROOT."
      || technicalDetails === "Writable repository must be a git checkout before writes are allowed."
      || technicalDetails.indexOf("Unable to write canonical file: ") === 0
      || technicalDetails.indexOf("Unable to stage canonical write: ") === 0
      || technicalDetails.indexOf("Unable to commit canonical write: ") === 0
      || technicalDetails.indexOf("Unable to read commit SHA: ") === 0) {
      return {
        friendlyMessage: "This forum could not save your browser identity automatically. Open /account/key/ to finish manually.",
        technicalDetails: technicalDetails,
      };
    }

    if (technicalDetails === "Identity bootstrap signature verification failed: signature_verification_failed") {
      const attemptId = diagnosticContext && typeof diagnosticContext.bootstrapAttemptId === "string"
        ? diagnosticContext.bootstrapAttemptId
        : "";
      return {
        friendlyMessage: `${fallback} Diagnostic code: signature_verification_failed.`,
        technicalDetails: attemptId
          ? `${technicalDetails}\nAttempt ID: ${attemptId}`
          : technicalDetails,
      };
    }

    return {
      friendlyMessage: fallback,
      technicalDetails: technicalDetails,
    };
  }

  function buildFriendlyError(message, technicalDetails) {
    const error = new Error(message);
    error.technicalDetails = technicalDetails;
    return error;
  }

  function identityBootstrapFailureError(rawMessage, diagnosticContext) {
    const failure = classifyIdentityBootstrapFailure(rawMessage, diagnosticContext);
    const error = buildFriendlyError(failure.friendlyMessage, failure.technicalDetails);
    return error;
  }

  function newIdentityBootstrapAttemptId() {
    const cryptoApi = window.crypto || (typeof crypto !== "undefined" ? crypto : null);
    if (cryptoApi && typeof cryptoApi.randomUUID === "function") {
      return String(cryptoApi.randomUUID()).toLowerCase();
    }

    return `bootstrap-${Date.now().toString(36)}-${Math.random().toString(36).slice(2) || "0"}`;
  }

  function selectedOpenPgpBundleVersion() {
    const loader = window.__forumOpenPgpLoader || null;
    const version = loader && typeof loader.selectedVersion === "string"
      ? loader.selectedVersion.trim()
      : "";
    return /^[A-Za-z0-9._-]{1,64}$/.test(version) ? version : "unknown";
  }

  function openPgpUnavailableError(technicalDetails) {
    const details = String(technicalDetails || "").trim() || "OpenPGP.js failed to load.";
    if (window.isSecureContext === false) {
      return buildFriendlyError(
        "Browser OpenPGP is unavailable on this HTTP page. You can post anonymously or switch to HTTPS for browser identity.",
        details
      );
    }

    return buildFriendlyError("OpenPGP.js failed to load.", details);
  }

  async function ensureOpenPgpApi(requiredMethods) {
    const loader = window.__forumOpenPgpLoader || null;
    if (loader && typeof loader.load === "function") {
      try {
        await loader.load();
      } catch (error) {
        const loaderPath = loader.selectedPath ? ` (${loader.selectedPath})` : "";
        const message = error instanceof Error ? error.message : String(error || "unknown error");
        throw openPgpUnavailableError(`OpenPGP loader failed${loaderPath}: ${message}`);
      }
    } else if (loader && loader.ready && typeof loader.ready.then === "function") {
      try {
        await loader.ready;
      } catch (error) {
        const loaderPath = loader.selectedPath ? ` (${loader.selectedPath})` : "";
        const message = error instanceof Error ? error.message : String(error || "unknown error");
        throw openPgpUnavailableError(`OpenPGP loader failed${loaderPath}: ${message}`);
      }
    }

    const api = window.openpgp;
    const missingMethods = requiredMethods.filter(function (method) {
      return !api || typeof api[method] !== "function";
    });
    if (missingMethods.length > 0) {
      throw openPgpUnavailableError("OpenPGP API missing method(s): " + missingMethods.join(", "));
    }

    return api;
  }

  function statusFromError(error, fallbackMessage) {
    if (error instanceof Error) {
      return {
        message: error.message,
        technicalDetails: typeof error.technicalDetails === "string" ? error.technicalDetails.trim() : "",
      };
    }

    return {
      message: fallbackMessage,
      technicalDetails: "",
    };
  }

  function hasBrowserKeypair() {
    return Boolean(
      localStorage.getItem(storageKeys.publicKey) &&
      localStorage.getItem(storageKeys.privateKey)
    );
  }

  function automaticGuestKeypairEnabled() {
    const options = window.forumBrowserIdentityOptions || {};
    return options.automaticGuestKeypairEnabled === true;
  }

  function storedFingerprint() {
    return (localStorage.getItem(storageKeys.fingerprint) || "")
      .trim()
      .toUpperCase();
  }

  function publishedFingerprint() {
    return (localStorage.getItem(storageKeys.publishedFingerprint) || "")
      .trim()
      .toUpperCase();
  }

  // A key is registered once the server has it; until then it is a guest key kept in this browser.
  function isRegisteredIdentity() {
    return hasBrowserKeypair() && publishedFingerprint() !== "" && publishedFingerprint() === storedFingerprint();
  }

  function identityPreparationState() {
    const hasKeypair = hasBrowserKeypair();
    const fingerprint = storedFingerprint();
    const published = publishedFingerprint();

    if (!hasKeypair) {
      return "needs_consent";
    }

    if (fingerprint === "") {
      return "needs_fingerprint";
    }

    if (published !== fingerprint) {
      return "needs_publish";
    }

    return "ready";
  }

  function pageHasSignedActionSurfaces(root) {
    const scope = root || document;
    return Boolean(scope && typeof scope.querySelector === "function" && scope.querySelector(
      "[data-compose-root], [data-thread-reactions-root], .post-card[data-post-id], [data-pending-approvals-root], [data-signed-approval-form]"
    ));
  }

  function pageHasVoteSurfaces(root) {
    const scope = root || document;
    return Boolean(scope && typeof scope.querySelector === "function" && scope.querySelector(
      "[data-thread-reactions-root], .post-card[data-post-id]"
    ));
  }

  function identityStatusNodes(root) {
    const scope = root || document;
    if (!scope || typeof scope.querySelectorAll !== "function") {
      return [];
    }

    return Array.from(scope.querySelectorAll(
      '[data-role="compose-identity-status"], [data-role="browser-key-status"]'
    ));
  }

  function identityStateMessage(state) {
    switch (state) {
      case "loading_openpgp":
        return "Loading browser identity tools...";
      case "needs_fingerprint":
        return "Finishing saved browser identity...";
      // No key yet, or a key kept in this browser: the composer's name row says who you post as,
      // and the first signed action registers the key.
      case "needs_consent":
      case "needs_publish":
        return "";
      case "generating":
        return "Generating browser keypair...";
      case "publishing":
        return "Publishing your public key in the background...";
      case "ready":
        return "";
      case "failed":
        return "Unable to prepare your browser identity.";
      case "idle":
      default:
        return "Ready.";
    }
  }

  function identityStateKind(state) {
    if (state === "ready") {
      return "ok";
    }

    if (state === "failed") {
      return "error";
    }

    return "info";
  }

  function renderIdentityPreparationState(root, state, options) {
    const config = options || {};
    const message = config.message || identityStateMessage(state);
    const technicalDetails = typeof config.technicalDetails === "string" ? config.technicalDetails : "";
    identityStatusNodes(root).forEach(function (node) {
      setStatus(node, message, config.kind || identityStateKind(state), { technicalDetails: technicalDetails });
    });
  }

  function normalizedArmoredPrivateKey(text) {
    const armored = normalizeNewlines(String(text || "")).trim();
    if (armored === "") {
      throw new Error("Paste an armored OpenPGP private key first.");
    }

    if (armored.indexOf("-----BEGIN PGP PRIVATE KEY BLOCK-----") === -1) {
      throw new Error("Paste an armored OpenPGP private key block.");
    }

    return armored + "\n";
  }

  function privateKeyLooksDecrypted(privateKey) {
    if (privateKey && typeof privateKey.isDecrypted === "function") {
      return privateKey.isDecrypted();
    }

    if (privateKey && typeof privateKey.getKeys === "function") {
      const keys = privateKey.getKeys();
      if (Array.isArray(keys) && keys.length > 0) {
        return keys.every(function (key) {
          const packet = key && key.keyPacket ? key.keyPacket : null;
          return !packet || typeof packet.isDecrypted !== "function" || packet.isDecrypted();
        });
      }
    }

    return true;
  }

  function usernameFromPrivateKey(privateKey) {
    if (privateKey && typeof privateKey.getUserIDs === "function") {
      const userIds = privateKey.getUserIDs();
      if (Array.isArray(userIds) && userIds.length > 0) {
        const firstUserId = String(userIds[0] || "").trim();
        const displayName = firstUserId.replace(/\s*<[^>]*>\s*$/, "").trim();
        return normalizeUsername(displayName || firstUserId || "guest");
      }
    }

    return normalizeUsername(localStorage.getItem(storageKeys.username) || "guest");
  }

  async function armoredPublicKeyFromPrivateKey(privateKey) {
    if (!privateKey || typeof privateKey.toPublic !== "function") {
      throw new Error("Could not derive a public key from that private key.");
    }

    const publicKey = privateKey.toPublic();
    if (typeof publicKey === "string") {
      return normalizeNewlines(publicKey).trim() + "\n";
    }

    if (publicKey && typeof publicKey.armor === "function") {
      return normalizeNewlines(String(await publicKey.armor())).trim() + "\n";
    }

    throw new Error("Could not export the derived public key.");
  }

  async function deriveIdentityFromPrivateKey(armoredPrivateKey) {
    const privateKeyArmored = normalizedArmoredPrivateKey(armoredPrivateKey);
    const openpgp = await ensureOpenPgpApi(["readPrivateKey"]);
    let privateKey;

    try {
      privateKey = await openpgp.readPrivateKey({ armoredKey: privateKeyArmored });
    } catch (error) {
      throw buildFriendlyError(
        "Could not read that private key. Paste an armored OpenPGP private key block.",
        error instanceof Error ? error.message : String(error || "")
      );
    }

    const fingerprint = String(privateKey && typeof privateKey.getFingerprint === "function"
      ? privateKey.getFingerprint()
      : "").trim().toUpperCase();
    if (fingerprint === "") {
      throw new Error("That private key is missing a readable fingerprint.");
    }

    if (!privateKeyLooksDecrypted(privateKey)) {
      throw new Error("That private key is passphrase protected. Import an unencrypted browser private key.");
    }

    return {
      username: usernameFromPrivateKey(privateKey),
      publicKey: await armoredPublicKeyFromPrivateKey(privateKey),
      privateKey: privateKeyArmored,
      fingerprint: fingerprint,
    };
  }

  function saveImportedBrowserIdentity(identity, preserveText = false) {
    keepActiveKeyBeforeReplacing();
    localStorage.setItem(storageKeys.username, normalizeUsername(identity.username || "guest"));
    localStorage.setItem(storageKeys.publicKey, normalizeNewlines(String(identity.publicKey || "")).trim() + "\n");
    localStorage.setItem(storageKeys.privateKey, preserveText ? identity.privateKey : normalizedArmoredPrivateKey(identity.privateKey || ""));
    localStorage.setItem(storageKeys.fingerprint, String(identity.fingerprint || "").trim().toUpperCase());
    localStorage.removeItem(storageKeys.publishedFingerprint);
    localStorage.removeItem(storageKeys.composePromptCancelled);
    rememberActiveKey();
  }

  function browserIdentitySnapshot() {
    const keys = [
      storageKeys.username,
      storageKeys.publicKey,
      storageKeys.privateKey,
      storageKeys.fingerprint,
      storageKeys.publishedFingerprint,
      storageKeys.composePromptCancelled,
    ];
    const snapshot = {};
    keys.forEach(function (key) {
      const value = localStorage.getItem(key);
      if (value !== null) {
        snapshot[key] = String(value);
      }
    });
    return snapshot;
  }

  function restoreBrowserIdentitySnapshot(snapshot) {
    [
      storageKeys.username,
      storageKeys.publicKey,
      storageKeys.privateKey,
      storageKeys.fingerprint,
      storageKeys.publishedFingerprint,
      storageKeys.composePromptCancelled,
    ].forEach(function (key) {
      if (Object.prototype.hasOwnProperty.call(snapshot, key)) {
        localStorage.setItem(key, snapshot[key]);
      } else {
        localStorage.removeItem(key);
      }
    });
  }

  function scheduleIdentityPrewarm(root) {
    if (identityPrewarmStarted || !pageHasSignedActionSurfaces(root)) {
      return false;
    }

    identityPrewarmStarted = true;
    requestIdle(async function () {
      const timing = startActionTiming("identity_prewarm");
      markActionTiming(timing, "forum_identity_prewarm_start");
      try {
        const loader = window.__forumOpenPgpLoader || null;
        if (loader && typeof loader.load === "function") {
          await loader.load();
        } else if (loader && loader.ready && typeof loader.ready.then === "function") {
          await loader.ready;
        }
        markActionTiming(timing, "forum_openpgp_ready");

        if (pageHasVoteSurfaces(root)) {
          storedVoteIdentityReadiness = hasBrowserKeypair() && publishedFingerprint() !== "" ? "in_flight" : "not_applicable";
          const ready = await ensureStoredIdentityReady(root, timing);
          storedVoteIdentityReadiness = ready ? "ready" : "not_applicable";
        } else if (hasBrowserKeypair()) {
          if (storedFingerprint() === "") {
            await ensureStoredFingerprint();
          }

          const identityId = currentAuthorIdentityId();
          if (identityId !== "") {
            void syncIdentityHint(identityId).catch(function () {});
          }
        }

        completeActionTiming(timing, "ok");
      } catch (error) {
        if (pageHasVoteSurfaces(root)) {
          storedVoteIdentityReadiness = "failed";
        }
        markActionTiming(timing, "forum_openpgp_failed");
        timing.errorKind = error instanceof Error && error.name ? error.name : "error";
        completeActionTiming(timing, "error");
      }
    });

    return true;
  }

  async function ensureStoredIdentityReady(root, timing) {
    // A key that was never registered stays local until its first signed action.
    if (!hasBrowserKeypair() || publishedFingerprint() === ""
      || publishedFingerprint() !== String(await ensureStoredFingerprint()).trim().toUpperCase()) {
      return false;
    }

    await ensureReadyIdentity(root, null, {
      existingIdentityOnly: true,
      verifyPublishedIdentity: true,
      timing: timing,
    });
    return true;
  }

  function storedVoteIdentityReadinessState() {
    return storedVoteIdentityReadiness;
  }

  function scheduleAutomaticGuestIdentity(root) {
    if (window.location && /^#invite=/.test(window.location.hash || "")) return false;
    if (automaticGuestIdentityStarted || !automaticGuestKeypairEnabled() || hasBrowserKeypair()) {
      return false;
    }

    automaticGuestIdentityStarted = true;
    void ensureReadyIdentity(root, null, { publishPublicKey: false }).catch(function () {
      // A later signed action or the Account Key page retains the existing
      // recovery path. Do not surface background setup errors unprompted.
    });

    return true;
  }

  function renderSavedState(root) {
    if (!root || typeof root.querySelector !== "function") {
      // Composers and other surfaces outside Account still follow a new key or its registration.
      if (typeof window.dispatchEvent === "function") {
        window.dispatchEvent(new Event("forum:identity-changed"));
      }
      return;
    }

    if (root.dataset && root.dataset.authenticatedIdentityId === currentAuthorIdentityId()
      && root.dataset.authenticatedUsername) {
      localStorage.setItem(storageKeys.username, root.dataset.authenticatedUsername);
    }
    const publicKey = localStorage.getItem(storageKeys.publicKey) || "";
    const privateKey = localStorage.getItem(storageKeys.privateKey) || "";
    const username = localStorage.getItem(storageKeys.username) || "guest";
    const fingerprint = (localStorage.getItem(storageKeys.fingerprint) || "")
      .trim()
      .toLowerCase();
    const publicKeyField = root.querySelector('[data-role="public-key-field"]');
    const usernameField = root.querySelector('[data-role="username-field"]');
    const privateKeyViewer = root.querySelector('[data-role="private-key-viewer"]');
    const publicKeyViewer = root.querySelector('[data-role="public-key-viewer"]');
    const identityIdField = root.querySelector('[data-role="identity-id-field"]');
    const profileLinks = root.querySelectorAll
      ? Array.from(root.querySelectorAll('[data-role="profile-link"]'))
      : [root.querySelector('[data-role="profile-link"]')].filter(Boolean);
    const profileLinkWraps = root.querySelectorAll
      ? Array.from(root.querySelectorAll('[data-role="profile-link-wrap"]'))
      : [root.querySelector('[data-role="profile-link-wrap"]')].filter(Boolean);
    const privateSiteEnabled = document.documentElement
      && document.documentElement.dataset.approvedMembersOnly === "1";
    const serverAllowsProfileLink = root.dataset && root.dataset.profileLinkAuthorized === "1";
    const preserveServerProfileLink = privateSiteEnabled && serverAllowsProfileLink;

    if (publicKeyField && !publicKeyField.value) {
      publicKeyField.value = publicKey;
    }

    if (usernameField) {
      usernameField.textContent = username;
    }

    if (privateKeyViewer) {
      privateKeyViewer.textContent = privateKey || "No browser private key saved yet.";
    }

    if (publicKeyViewer) {
      publicKeyViewer.textContent = publicKey || "No browser public key saved yet.";
    }

    if (identityIdField) {
      identityIdField.textContent = fingerprint ? `openpgp:${fingerprint}` : "none";
    }

    profileLinks.forEach(function (profileLink) {
      if (!preserveServerProfileLink) {
        profileLink.href = fingerprint ? `/profiles/openpgp-${fingerprint}` : "/account/key/";
        profileLink.textContent = fingerprint ? "View profile" : "Open profile";
      }
    });
    profileLinkWraps.forEach(function (profileLinkWrap) {
      profileLinkWrap.hidden = privateSiteEnabled ? !serverAllowsProfileLink : !isRegisteredIdentity();
    });

    renderUndoState(root);
    if (typeof window.dispatchEvent === "function") {
      window.dispatchEvent(new Event("forum:identity-changed"));
    }
  }

  async function generateBrowserKey(root, preferredUsername, timing) {
    const openpgp = await ensureOpenPgpApi(["generateKey", "readKey"]);

    const username = normalizeUsername(preferredUsername || localStorage.getItem(storageKeys.username) || "guest");
    markActionTiming(timing, "forum_key_generation_start");
    const result = await openpgp.generateKey({
      type: "ecc",
      curve: "ed25519",
      userIDs: [{ name: username }],
      format: "armored",
      // GnuPG rejects a key whose packet timestamp is even slightly ahead of
      // the server clock. Leave a small margin for browser/server clock skew.
      date: new Date(Date.now() - browserKeyCreationBackdateMilliseconds),
    });
    const key = await openpgp.readKey({ armoredKey: result.publicKey });
    const fingerprint = String(key.getFingerprint()).toUpperCase();
    markActionTiming(timing, "forum_key_generation_end");

    keepActiveKeyBeforeReplacing();
    localStorage.setItem(storageKeys.username, username);
    localStorage.setItem(storageKeys.publicKey, result.publicKey);
    localStorage.setItem(storageKeys.privateKey, result.privateKey);
    localStorage.setItem(storageKeys.fingerprint, fingerprint);
    localStorage.removeItem(storageKeys.publishedFingerprint);
    rememberActiveKey();
    await syncIdentityHint(preferredIdentityHint(), timing);
    renderSavedState(root);

    return username;
  }

  async function publishPublicKey(root, timing, diagnosticContext) {
    const context = diagnosticContext || {
      bootstrapAttemptId: newIdentityBootstrapAttemptId(),
      bootstrapRetryIndex: 0,
      openPgpBundleVersion: selectedOpenPgpBundleVersion(),
    };
    const publicKey = localStorage.getItem(storageKeys.publicKey) || "";
    const fingerprint = await ensureStoredFingerprint();
    if (!publicKey) {
      throw new Error("No browser public key is available to publish.");
    }

    if (await serverKnowsCurrentIdentity(fingerprint)) {
      if (fingerprint) {
        localStorage.setItem(storageKeys.publishedFingerprint, fingerprint);
      }
      await syncIdentityHint(preferredIdentityHint(), timing);
      renderSavedState(root);
      return;
    }

    markActionTiming(timing, "forum_link_identity_fetch_start");
    let preparedResponse;
    try {
      preparedResponse = await fetch(`/api/prepare_identity`, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: new URLSearchParams({
          public_key: publicKey,
          bootstrap_attempt_id: context.bootstrapAttemptId,
          bootstrap_retry_index: String(context.bootstrapRetryIndex),
          openpgp_bundle_version: context.openPgpBundleVersion,
        }).toString(),
      });
    } catch (error) {
      // Older installations may not expose the signed identity endpoints yet.
      const legacyResponse = await fetch(`/api/link_identity`, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: new URLSearchParams({ public_key: publicKey }).toString(),
      });
      if (!legacyResponse.ok) {
        throw buildFriendlyError(
          "Could not verify the new browser key automatically. Open /account/key/ to finish manually.",
          "Unable to inspect OpenPGP public key."
        );
      }
      if (fingerprint) {
        localStorage.setItem(storageKeys.publishedFingerprint, fingerprint);
      }
      await syncIdentityHint(preferredIdentityHint(), timing);
      renderSavedState(root);
      return;
    }
    const preparedText = await preparedResponse.text();
    markActionTiming(timing, "forum_link_identity_response");

    let prepared;
    try {
      prepared = JSON.parse(preparedText);
    } catch (error) {
      prepared = null;
    }
    if (!prepared || prepared.status !== "ok") {
      const rawError = prepared && prepared.error ? String(prepared.error) : "Unable to prepare browser identity.";
      if (rawError === "Identity already exists for this fingerprint.") {
        localStorage.setItem(storageKeys.publishedFingerprint, fingerprint);
        await syncIdentityHint(preferredIdentityHint(), timing);
        renderSavedState(root);
        return;
      }
      throw identityBootstrapFailureError(rawError, context);
    }

    const detachedSignature = await signCanonicalRecord(String(prepared.canonical_record || ""));
    const finalizedResponse = await fetch(`/api/create_identity`, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
      },
      body: new URLSearchParams({
        prepare_token: String(prepared.prepare_token || ""),
        canonical_record: String(prepared.canonical_record || ""),
        detached_signature: detachedSignature,
        bootstrap_attempt_id: context.bootstrapAttemptId,
        bootstrap_retry_index: String(context.bootstrapRetryIndex),
        openpgp_bundle_version: context.openPgpBundleVersion,
      }).toString(),
    });
    const finalizedText = await finalizedResponse.text();
    let finalized;
    try {
      finalized = JSON.parse(finalizedText);
    } catch (error) {
      finalized = null;
    }
    if (!finalized || finalized.status !== "ok") {
      throw identityBootstrapFailureError(
        finalized && finalized.error ? String(finalized.error) : "Unable to finalize browser identity.",
        context
      );
    }

    if (fingerprint) {
      localStorage.setItem(storageKeys.publishedFingerprint, fingerprint);
    }
    await syncIdentityHint(preferredIdentityHint(), timing);
    renderSavedState(root);
  }

  // A first registration can fail for reasons that clear on their own: a dropped
  // connection, a busy write lock, a slow server response, or a write that committed
  // before its response was lost. Each attempt first asks whether the server already
  // has the key, so retrying is safe; only refusals that cannot change are final.
  const identityPublishRetryDelaysMilliseconds = [1000, 2000, 4000, 8000];

  function isFinalIdentityPublishFailure(error) {
    const details = error instanceof Error
      ? [error.technicalDetails, error.message].filter(function (part) { return typeof part === "string"; }).join("\n")
      : String(error || "");
    return /This key is retired\.|public_key is required\.|public_key must be ASCII only\.|No browser public key is available to publish\.|Write APIs are disabled|Writable repository must be a git checkout|The browser identity changed|Browser OpenPGP is unavailable|OpenPGP\.js failed to load/.test(details);
  }

  function waitMilliseconds(milliseconds) {
    return new Promise(function (resolve) { setTimeout(resolve, milliseconds); });
  }

  async function publishPublicKeyWithRetry(root, timing) {
    const bootstrapAttemptId = newIdentityBootstrapAttemptId();
    const openPgpBundleVersion = selectedOpenPgpBundleVersion();
    const publicKeyAtStart = localStorage.getItem(storageKeys.publicKey) || "";
    let lastError = null;
    for (let retryIndex = 0; retryIndex <= identityPublishRetryDelaysMilliseconds.length; retryIndex += 1) {
      if (retryIndex > 0) {
        await waitMilliseconds(identityPublishRetryDelaysMilliseconds[retryIndex - 1]);
        // Another tab may have replaced the key; publishing that one is its job.
        if ((localStorage.getItem(storageKeys.publicKey) || "") !== publicKeyAtStart) {
          throw lastError;
        }
        await ensureStoredFingerprint();
      }
      try {
        await publishPublicKey(root, timing, {
          bootstrapAttemptId: bootstrapAttemptId,
          bootstrapRetryIndex: retryIndex,
          openPgpBundleVersion: openPgpBundleVersion,
        });
        return;
      } catch (error) {
        lastError = error;
        if (isFinalIdentityPublishFailure(error)) {
          throw error;
        }
      }
    }
    throw lastError;
  }

  async function serverKnowsCurrentIdentity(fingerprint) {
    const profileSlug = profileSlugForFingerprint(fingerprint);
    if (!profileSlug) {
      return false;
    }

    // Profile lookup is intentionally unavailable to lobby users. In private
    // mode, the prepare endpoint remains the authoritative duplicate check.
    if (document.documentElement && document.documentElement.dataset.approvedMembersOnly === "1") {
      return false;
    }

    try {
      const response = await fetch(
        `/api/get_profile?profile_slug=${encodeURIComponent(profileSlug)}`,
        {
          method: "GET",
          credentials: "same-origin",
        }
      );

      return response.ok;
    } catch (error) {
      return false;
    }
  }

  async function ensureStoredFingerprint() {
    const existing = localStorage.getItem(storageKeys.fingerprint) || "";
    const publicKey = localStorage.getItem(storageKeys.publicKey) || "";
    if (!publicKey) {
      return existing;
    }

    const openpgp = await ensureOpenPgpApi(["readKey"]);
    const key = await openpgp.readKey({ armoredKey: publicKey });
    const fingerprint = String(key.getFingerprint()).toUpperCase();
    if (fingerprint && fingerprint !== existing.trim().toUpperCase()) {
      localStorage.setItem(storageKeys.fingerprint, fingerprint);
    }

    return fingerprint;
  }

  async function ensureReadyIdentity(root, statusNode, options) {
    const config = options || {};
    if (identityPreparationPromise !== null) {
      await identityPreparationPromise;
      return finishReadyIdentity(root, statusNode, config);
    }

    const pending = prepareReadyIdentity(root, statusNode, config);
    identityPreparationPromise = pending;
    try {
      return await pending;
    } finally {
      if (identityPreparationPromise === pending) {
        identityPreparationPromise = null;
      }
    }
  }

  async function prepareReadyIdentity(root, statusNode, options) {
    const config = options || {};
    const timing = config.timing || null;

    if (!hasBrowserKeypair()) {
      if (config.existingIdentityOnly === true) {
        return false;
      }
      setStatus(statusNode, "Creating your account…", "info");
      await generateBrowserKey(root, config.temporaryName || "", timing);
    }

    // Keep the normal action path flat: compose/reaction flows intentionally
    // begin signing as soon as their existing identity is ready. The separate
    // finish helper below is only needed when an action joins background guest
    // preparation already in flight.
    const verifyPublishedIdentity = config.verifyPublishedIdentity !== false;
    const publishPublicKey = config.publishPublicKey !== false;
    const publishedFingerprint = (localStorage.getItem(storageKeys.publishedFingerprint) || "")
      .trim()
      .toUpperCase();
    const fingerprint = String(await ensureStoredFingerprint()).trim().toUpperCase();

    if (!publishPublicKey) {
      void syncIdentityHint(preferredIdentityHint(), timing).catch(function () {});
      return;
    }

    if (fingerprint === "" || publishedFingerprint !== fingerprint) {
      setStatus(statusNode, "Creating your account…", "info");
      await publishPublicKeyWithRetry(root, timing);
    } else if (verifyPublishedIdentity && !(await serverKnowsCurrentIdentity(fingerprint))) {
      setStatus(statusNode, "Finishing browser identity setup...", "info");
      await publishPublicKeyWithRetry(root, timing);
    } else {
      const sync = syncIdentityHint(preferredIdentityHint(), timing);
      if (verifyPublishedIdentity) {
        await sync;
      } else {
        void sync.catch(function () {});
      }
    }
  }

  async function finishReadyIdentity(root, statusNode, options) {
    const config = options || {};
    const timing = config.timing || null;
    const verifyPublishedIdentity = config.verifyPublishedIdentity !== false;
    const publishPublicKey = config.publishPublicKey !== false;
    if (config.existingIdentityOnly === true && !hasBrowserKeypair()) {
      return false;
    }
    const publishedFingerprint = (localStorage.getItem(storageKeys.publishedFingerprint) || "")
      .trim()
      .toUpperCase();

    const fingerprint = String(await ensureStoredFingerprint()).trim().toUpperCase();
    if (!publishPublicKey) {
      void syncIdentityHint(preferredIdentityHint(), timing).catch(function () {});
      return;
    }

    if (fingerprint === "" || publishedFingerprint !== fingerprint) {
      setStatus(statusNode, "Creating your account…", "info");
      await publishPublicKeyWithRetry(root, timing);
    } else if (verifyPublishedIdentity && !(await serverKnowsCurrentIdentity(fingerprint))) {
      setStatus(statusNode, "Finishing browser identity setup...", "info");
      await publishPublicKeyWithRetry(root, timing);
    } else {
      const sync = syncIdentityHint(preferredIdentityHint(), timing);
      if (verifyPublishedIdentity) {
        await sync;
      } else {
        void sync.catch(function () {});
      }
    }
  }

  async function authenticatePrivateSiteIfAvailable() {
    const privateSiteEnabled = document.documentElement
      && document.documentElement.dataset.approvedMembersOnly === "1";
    const privateSiteAuth = window.PrivateSiteAuth;
    if (!privateSiteAuth || typeof privateSiteAuth.authenticate !== "function") {
      return;
    }
    if (!privateSiteEnabled) {
      // Public sites stay on the page; a failed sign-in is retried by the next action that needs it.
      if (typeof privateSiteAuth.authenticateInPlace === "function") {
        await privateSiteAuth.authenticateInPlace().catch(function () {});
      }
      return;
    }

    await privateSiteAuth.authenticate();
  }

  function normalizeProfileName(value) {
    const raw = String(value || '').trim();
    const name = normalizeUsername(raw);
    if (!raw || name.length > 80 || (name === 'guest' && raw.toLowerCase() !== 'guest')) {
      throw new Error('Enter a username using letters, numbers, dots, underscores or hyphens (up to 80 characters).');
    }
    return name;
  }

  // Name the existing key with a signed profile-name record; posts keep the same owner.
  async function saveRegisteredName(chosen, root, statusNode) {
    const username = normalizeProfileName(chosen);
    await ensureActionIdentity(root || null, statusNode || null);
    const identity = currentAuthorIdentityId();
    const pendingKey = "forum_pending_profile_name:" + identity;
    const assertIdentity = () => {
      if (currentAuthorIdentityId() !== identity) throw new Error("Browser identity changed. Return to the original key to retry naming.");
    };
    const postName = async (endpoint, values) => {
      assertIdentity();
      const response = await fetch(endpoint, { method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded" }, body: new URLSearchParams(values).toString() });
      const result = await response.json();
      if (!response.ok || result.status !== "ok") throw new Error(result.error || "Unable to save username.");
      return result;
    };
    let pending = JSON.parse(localStorage.getItem(pendingKey) || "null");
    if (!pending) {
      const prepared = await postName("/api/prepare_profile_name", { author_identity_id: identity, username: username });
      assertIdentity();
      const signature = await signCanonicalRecord(prepared.canonical_record);
      assertIdentity();
      pending = { prepare_token: prepared.prepare_token, record_path: prepared.record_path,
        author_identity_id: identity, canonical_record: prepared.canonical_record, detached_signature: signature };
      // Persist before sending: a lost response must not strand a one-time initial name.
      localStorage.setItem(pendingKey, JSON.stringify(pending));
    }
    let result;
    try {
      result = await postName("/api/finalize_profile_name", pending);
    } catch (error) {
      // Committed recovery runs first; definitive unaccepted requests must not strand a later retry.
      if (/^Prepared post not found\.|^Prepared profile name mismatch or expiry\.|^Username changes are disabled\.|^A newer username was saved\./.test(error.message)) {
        if (localStorage.getItem(pendingKey) === JSON.stringify(pending)) localStorage.removeItem(pendingKey);
      }
      throw error;
    }
    assertIdentity();
    localStorage.setItem(storageKeys.username, result.username);
    if (localStorage.getItem(pendingKey) === JSON.stringify(pending)) localStorage.removeItem(pendingKey);
    window.dispatchEvent(new Event("forum:identity-changed"));
    return result.username;
  }

  // A failed key creation or registration, reported beside the action with Retry; the cause stays in the details.
  function accountCreationFailure(error) {
    const failure = new Error("Couldn't create your account.");
    const status = statusFromError(error, "Unable to prepare your browser identity.");
    failure.technicalDetails = [status.message, status.technicalDetails].filter(Boolean).join(" ");
    failure.accountCreationFailure = true;
    failure.cause = error;
    return failure;
  }

  // The browser has no connection, or a request never reached the server (as opposed to a refusal from it).
  function isConnectionFailure(error) {
    if (typeof navigator !== "undefined" && navigator.onLine === false) return true;
    for (let current = error; current; current = current.cause) {
      if (current instanceof TypeError && /fetch|network|load failed/i.test(String(current.message || ""))) return true;
    }
    return false;
  }

  async function ensureComposeIdentity(root, statusNode, timing) {
    try {
      await ensureActionIdentity(root, statusNode, { timing: timing });
    } catch (error) {
      throw accountCreationFailure(error);
    }
  }

  async function ensureActionIdentity(root, statusNode, options) {
    const config = options || {};
    return ensureReadyIdentity(root, statusNode, {
      temporaryName: config.temporaryName,
      existingIdentityOnly: config.existingIdentityOnly === true,
      verifyPublishedIdentity: config.verifyPublishedIdentity === true,
      timing: config.timing || null,
    });
  }

  if (typeof window !== "undefined") {
    // A key that was active before the keychain existed joins it on the first load.
    rememberActiveKey();
    migratePreviousKey();
    window.__forumBrowserIdentity = {
      // Pledge forms claim a username before posting (pledge_field.js).
      saveRegisteredName: saveRegisteredName,
      // Installs a key handed over from another page (key_handoff.js) exactly as a backup restore does.
      importPrivateKey: function (text, fingerprint, options) {
        return importAccountPrivateKey(document.createElement("div"), String(text), String(fingerprint || "").toLowerCase(), options || {});
      },
      currentAuthorIdentityId: currentAuthorIdentityId,
      keychain: keychainSummary,
      ensureActionIdentity: ensureActionIdentity,
      ensureReadyIdentity: ensureReadyIdentity,
      ensureStoredIdentityReady: ensureStoredIdentityReady,
      storedVoteIdentityReadinessState: storedVoteIdentityReadinessState,
      hasBrowserKeypair: hasBrowserKeypair,
      isRegisteredIdentity: isRegisteredIdentity,
      identityPreparationState: identityPreparationState,
      pageHasSignedActionSurfaces: pageHasSignedActionSurfaces,
      pageHasVoteSurfaces: pageHasVoteSurfaces,
      renderIdentityPreparationState: renderIdentityPreparationState,
      scheduleIdentityPrewarm: scheduleIdentityPrewarm,
      scheduleAutomaticGuestIdentity: scheduleAutomaticGuestIdentity,
      classifyIdentityBootstrapFailure: classifyIdentityBootstrapFailure,
      accountCreationFailure: accountCreationFailure,
      statusFromError: statusFromError,
      ensureOpenPgpApi: ensureOpenPgpApi,
      deriveIdentityFromPrivateKey: deriveIdentityFromPrivateKey,
      saveImportedBrowserIdentity: saveImportedBrowserIdentity,
      readClipboardText: readClipboardText,
      signCanonicalRecord: signCanonicalRecord,
    };
  }

  function composeAuthorIdentityField(form) {
    return form.querySelector('[name="author_identity_id"]') || form.querySelector('input[name="author_identity_id"]');
  }

  function ensureComposeAuthorIdentity(form) {
    let field = composeAuthorIdentityField(form);
    if (!field) {
      if (!form || typeof form.appendChild !== "function") {
        return;
      }

      field = document.createElement("input");
      field.type = "hidden";
      field.name = "author_identity_id";
      form.appendChild(field);
    }

    field.value = currentAuthorIdentityId();
  }

  async function ensureCurrentComposeAuthorIdentity(form) {
    if (hasBrowserKeypair()) {
      await ensureStoredFingerprint();
    }

    ensureComposeAuthorIdentity(form);
    return currentAuthorIdentityId();
  }

  function rootIsBrowserSigningBound(root) {
    if (!root) {
      return true;
    }

    if (root.dataset) {
      return root.dataset.browserSigningBound === "1";
    }

    if (typeof root.getAttribute === "function") {
      return root.getAttribute("data-browser-signing-bound") === "1";
    }

    return false;
  }

  function markRootBrowserSigningBound(root) {
    if (!root) {
      return;
    }

    if (root.dataset) {
      root.dataset.browserSigningBound = "1";
      return;
    }

    if (typeof root.setAttribute === "function") {
      root.setAttribute("data-browser-signing-bound", "1");
    }
  }

  // options.replace: install over a different key, only after the person explicitly chose Replace.
  async function importAccountPrivateKey(root, text, expectedFingerprint = "", options = {}) {
    const previousIdentity = browserIdentitySnapshot();
    const previousKeychain = localStorage.getItem(keychainStorageKey);
    const identity = await deriveIdentityFromPrivateKey(text);
    const newFingerprint = identity.fingerprint.toLowerCase();
    if (expectedFingerprint) {
      if (newFingerprint !== expectedFingerprint) {
        throw new Error("This backup's key doesn't match its fingerprint, so it wasn't restored.");
      }
      identity.privateKey = text;
    }
    if (JSON.stringify(previousIdentity) !== JSON.stringify(browserIdentitySnapshot())) {
      throw new Error("The browser identity changed. Try restoring again.");
    }
    // A different key replaces the active one: the keychain keeps the old key, and the session
    // signs out of it before signing in with the new one.
    const authState = typeof document.querySelector === "function" ? document.querySelector("[data-private-site-auth-state]") : null;
    const rootData = root.dataset || {};
    const sessionFingerprint = String(rootData.authenticatedIdentityId || (authState && authState.dataset && authState.dataset.authenticatedIdentityId) || "")
      .replace(/^openpgp:/, "").toLowerCase();
    const previousFingerprint = keychainFingerprint(previousIdentity[storageKeys.fingerprint]).toLowerCase();
    const switching = (previousFingerprint !== "" && previousFingerprint !== newFingerprint)
      || (sessionFingerprint !== "" && sessionFingerprint !== newFingerprint);
    if (switching) {
      await clearAuthenticatedIdentity();
      rootData.authenticatedIdentityId = "";
      rootData.authenticatedUsername = "";
      if (authState && authState.dataset) authState.dataset.authenticatedIdentityId = "";
    }
    const identityKeys = [storageKeys.username, storageKeys.publicKey, storageKeys.privateKey, storageKeys.fingerprint];
    let installed = null;
    const stillInstalled = () => installed && identityKeys.every((key, index) => localStorage.getItem(key) === installed[index]);
    try {
      saveImportedBrowserIdentity(identity, Boolean(expectedFingerprint));
      installed = identityKeys.map(key => localStorage.getItem(key));
      renderSavedState(root);
      await publishPublicKeyWithRetry(root);
      if (!stillInstalled()) throw new Error("The browser identity changed in another tab. Restore again when other identity actions have finished.");
      if (switching && window.PrivateSiteAuth && typeof window.PrivateSiteAuth.authenticateInPlace === "function") {
        // A switch stays on the page; a failure here puts the previous key back below.
        const result = await window.PrivateSiteAuth.authenticateInPlace({ force: true });
        if (result && result.identityId) rootData.authenticatedIdentityId = result.identityId;
      } else if (expectedFingerprint && window.PrivateSiteAuth && typeof window.PrivateSiteAuth.authenticate === "function") {
        // A restored key must also resume the public site's session, not only members-only sessions.
        await window.PrivateSiteAuth.authenticate();
      } else {
        await authenticatePrivateSiteIfAvailable();
      }
      if (!stillInstalled()) throw new Error("The browser identity changed in another tab. Restore again when other identity actions have finished.");
      return identity;
    } catch (error) {
      // Do not overwrite a newer identity installed by another tab during a request.
      if (!installed || stillInstalled()) {
        restoreBrowserIdentitySnapshot(previousIdentity);
        // A failed restore leaves the keychain as it was, apart from keeping the key that stays active.
        if (previousKeychain === null) localStorage.removeItem(keychainStorageKey);
        else localStorage.setItem(keychainStorageKey, previousKeychain);
        rememberActiveKey();
        // The session was signed out of the old key; sign it back in, quietly and best effort.
        if (switching && previousFingerprint !== "") {
          await authenticatePrivateSiteIfAvailable().catch(function () {});
        }
      }
      throw error;
    } finally {
      renderSavedState(root);
      const field = root.querySelector('[data-role="public-key-field"]');
      if (field) field.value = localStorage.getItem(storageKeys.publicKey) || "";
    }
  }

  // Use this key: the chosen keychain entry becomes active the way a restore does,
  // so the session signs out of the old key and in with this one.
  async function useKeychainKey(root, fingerprint) {
    const wanted = keychainFingerprint(fingerprint);
    const entry = keychainEntries().find(function (candidate) { return candidate.fingerprint === wanted; });
    if (!entry) {
      const missing = new Error("That key is no longer in this browser. Reload Account to see the keys it has.");
      missing.technicalDetails = "Step: find the key in the keychain (" + keychainStorageKey + ")\nFingerprint: " + wanted;
      throw missing;
    }
    return importAccountPrivateKey(root, entry.privateKey, wanted.toLowerCase());
  }

  function bindAccountKeyPage(root) {
    if (rootIsBrowserSigningBound(root)) {
      return false;
    }
    markRootBrowserSigningBound(root);

    const statusNode = root.querySelector('[data-role="browser-key-status"]');
    const publicKeyField = root.querySelector('[data-role="public-key-field"]');
    const generateButton = root.querySelector('[data-action="generate-browser-key"]');
    const clearButton = root.querySelector('[data-action="clear-browser-key"]');
    const clearIdentityButton = root.querySelector('[data-action="clear-browser-identity"]');
    const undoClearLink = root.querySelector('[data-action="undo-clear-browser-key"]');
    const copyPublicButton = root.querySelector('[data-action="copy-public-key"]');
    const copyPrivateButton = root.querySelector('[data-action="copy-private-key"]');
    const restorePrivateButton = root.querySelector('[data-action="restore-private-key"]');
    // Deferred scripts run while readyState is already "interactive", so this
    // page can be bound before key_backup_ui.js (deferred after this file) has
    // run. Bind the backup dialog now if it is there, else once the rest load;
    // ForumKeyBackupUI.bind ignores a second call.
    const bindKeyBackup = function () {
      if (!window.ForumKeyBackupUI) return;
      window.ForumKeyBackupUI.bind(root, {
        snapshot: browserIdentitySnapshot,
        restore: async (text, fingerprint) => {
          const identity = await importAccountPrivateKey(root, text, fingerprint);
          setStatus(statusNode, `Restored browser keypair for ${identity.username}. Public key linked.`, "ok");
          return identity;
        },
      });
    };
    bindKeyBackup();
    if (!window.ForumKeyBackupUI) {
      document.addEventListener("DOMContentLoaded", bindKeyBackup, { once: true });
      window.addEventListener("load", bindKeyBackup, { once: true });
    }


    renderSavedState(root);
    if (hasBrowserKeypair()) {
      void syncIdentityHint(preferredIdentityHint()).catch(function () {});
    }

    window.addEventListener("pageshow", function () {
      renderSavedState(root);
      if (hasBrowserKeypair()) {
        void ensureStoredFingerprint().then(function () {
          renderSavedState(root);
          return syncIdentityHint(preferredIdentityHint());
        }).catch(function () {});
      }
    });

    const nameInput = root.querySelector('[data-role="account-name-input"]');
    const nameEditor = root.querySelector('[data-role="name-editor"]');
    const retryButton = root.querySelector('[data-action="retry-account-action"]');
    let retryAction = null;

    // A failed account action leaves a Retry beside its message.
    function offerRetry(action) {
      retryAction = action;
      if (retryButton) retryButton.hidden = action === null;
    }

    if (retryButton) retryButton.addEventListener("click", function () {
      const action = retryAction;
      offerRetry(null);
      if (action) void action();
    });

    async function saveProfileName(chosen) {
      if (!hasBrowserKeypair()) {
        throw new Error("Set up this browser first.");
      }
      const username = await saveRegisteredName(chosen, root, statusNode);
      root.dataset.authenticatedUsername = username;
      if (nameEditor) nameEditor.hidden = true;
      renderSavedState(root);
      setStatus(statusNode, "Username saved. Your key and approval are unchanged.", "ok");
    }

    async function renameTo(chosen, button) {
      if (button) button.disabled = true;
      offerRetry(null);
      try {
        await saveProfileName(chosen);
      } catch (error) {
        setStatus(statusNode, window.ForumFailureDetails.message(error, "Unable to save username."), "error",
          { technicalDetails: window.ForumFailureDetails.network(error) ? `save username: ${error.name}: ${error.message}` : "" });
        offerRetry(function () { return renameTo(chosen, button); });
      } finally {
        if (button) button.disabled = false;
      }
    }

    if (nameEditor) {
      nameEditor.addEventListener("submit", function (event) {
        event.preventDefault();
        const input = nameEditor.querySelector('[data-role="name-editor-input"]');
        void renameTo(input ? input.value : "", nameEditor.querySelector('[type="submit"]'));
      });
    }

    async function publishNewKey(username) {
      setStatus(statusNode, "Publishing your public key in the background...", "info");
      try {
        await publishPublicKeyWithRetry(root);
        await authenticatePrivateSiteIfAvailable();
      } catch (error) {
        setStatus(statusNode, "Couldn't publish your key.", "error", {
          technicalDetails: error instanceof Error ? [error.message, error.technicalDetails].filter(Boolean).join("\n") : "",
        });
        offerRetry(function () { return publishNewKey(username); });
        return;
      }
      if (publicKeyField) {
        publicKeyField.value = localStorage.getItem(storageKeys.publicKey) || "";
      }
      setStatus(statusNode, `Browser keypair ready for ${username}. Public key linked.`, "ok");
    }

    if (generateButton) {
      generateButton.addEventListener("click", async function () {
        generateButton.disabled = true;
        offerRetry(null);

        try {
          const username = nameInput ? normalizeUsername(nameInput.value) : "guest";
          if (nameInput && hasBrowserKeypair()) {
            if (username === "guest") {
              throw new Error("Type a name first.");
            }
            // Name an existing automatic key; never replace it to choose a name.
            if (hasBrowserKeypair()) {
              await renameTo(username, null);
              return;
            }
          }
          setStatus(statusNode, "Generating browser keypair...", "info");
          await generateBrowserKey(root, username);
          if (publicKeyField) {
            publicKeyField.value = localStorage.getItem(storageKeys.publicKey) || "";
          }
          // Continue is a deliberate setup, so register the key now and show the signed-in account.
          await publishNewKey(username);
        } catch (error) {
          setStatus(statusNode, error instanceof Error ? error.message : "Unable to generate browser keypair.", "error");
        } finally {
          generateButton.disabled = false;
        }
      });
    }

    // The name field isn't in a form, so Enter presses Continue.
    if (nameInput && generateButton) {
      nameInput.addEventListener("keydown", function (event) {
        if (event.key === "Enter" && !event.isComposing) {
          event.preventDefault();
          if (!generateButton.disabled) generateButton.click();
        }
      });
    }

    if (typeof root.addEventListener === "function") root.addEventListener("click", async function (event) {
      const button = event.target && event.target.closest ? event.target.closest('[data-action="use-keychain-key"]') : null;
      if (!button || button.disabled) {
        return;
      }
      root.querySelectorAll('[data-action="use-keychain-key"]').forEach(function (other) { other.disabled = true; });
      try {
        setStatus(statusNode, "Switching keys…", "info");
        const identity = await useKeychainKey(root, button.dataset.fingerprint || "");
        setStatus(statusNode, `Now using ${identity.username}’s key.`, "ok");
      } catch (error) {
        const status = statusFromError(error, "Unable to switch to that key.");
        setStatus(statusNode, status.message, "error", { technicalDetails: status.technicalDetails || error.technicalDetails });
      } finally {
        root.querySelectorAll('[data-action="use-keychain-key"]').forEach(function (other) { other.disabled = false; });
      }
    });

    if (restorePrivateButton) {
      restorePrivateButton.addEventListener("click", async function () {
        restorePrivateButton.disabled = true;
        try {
          setStatus(statusNode, "Reading private key from clipboard...", "info");
          const text = await readClipboardText();
          setStatus(statusNode, "Validating and linking your public key...", "info");
          const identity = await importAccountPrivateKey(root, text);
          setStatus(statusNode, `Restored browser keypair for ${identity.username}. Public key linked.`, "ok");
        } catch (error) {
          const status = statusFromError(error, "Unable to restore browser private key.");
          setStatus(statusNode, status.message, "error", { technicalDetails: status.technicalDetails });
        } finally {
          restorePrivateButton.disabled = false;
        }
      });
    }

    // Saved private-message copies (private_message_cache.js) belong to one key; remove them with it.
    // When no key is left in this browser, the whole cache goes, as before.
    function clearSavedMessageCopies(fingerprint, everything) {
      const cache = window.ForumPrivateMessageCache;
      const work = cache && !everything && typeof cache.clearOwner === "function"
        ? cache.clearOwner(fingerprint)
        : cache && everything ? cache.clearAll()
          : everything ? new Promise(function (resolve) {
            const call = window.indexedDB.deleteDatabase("forum-private-message-cache-v1");
            call.onsuccess = call.onerror = function () { resolve(); };
          }) : Promise.resolve();
      return Promise.race([
        Promise.resolve(work).catch(function () {}),
        new Promise(function (resolve) { if (typeof window.setTimeout === "function") window.setTimeout(resolve, 3000); }),
      ]);
    }

    // Remove: one key leaves this browser, from the keychain and, if it is in use, from the active slot.
    // The remove dialog names the key (data-remove-fingerprint); none named means the key in use.
    async function clearBrowserIdentity() {
      const dialog = root.querySelector('[data-role="remove-dialog"]');
      const active = keychainFingerprint(localStorage.getItem(storageKeys.fingerprint));
      const target = keychainFingerprint(dialog && dialog.dataset.removeFingerprint) || active;
      const removingActive = target !== "" && target === active;
      let kept = null;
      try {
        if (!target) {
          throw new Error("No key is selected to remove.");
        }
        kept = saveClearedKeypairBackup(target);
        if (removingActive) {
          await clearAuthenticatedIdentity();
          // The session is signed out now, so a restored or new key signs in again.
          root.dataset.authenticatedIdentityId = "";
          root.dataset.authenticatedUsername = "";
        }
        writeKeychain(keychainEntries().filter(function (entry) { return entry.fingerprint !== target; }));
        if (removingActive) {
          localStorage.removeItem(storageKeys.username);
          localStorage.removeItem(storageKeys.publicKey);
          localStorage.removeItem(storageKeys.privateKey);
          localStorage.removeItem(storageKeys.fingerprint);
          localStorage.removeItem(storageKeys.publishedFingerprint);
          localStorage.removeItem(storageKeys.composePromptCancelled);
        }
        await clearSavedMessageCopies(target, keychainEntries().length === 0);
        renderSavedState(root);
        if (publicKeyField && removingActive) {
          publicKeyField.value = "";
        }

        setStatus(statusNode, removingActive
          ? "Cleared the saved browser keypair from local storage."
          : `Removed ${kept ? kept.entry.username : "that"} key from this browser.`, "ok");
        if (removingActive && document.documentElement
          && document.documentElement.dataset.approvedMembersOnly === "1"
          && window.location
          && typeof window.location.assign === "function") {
          window.location.assign("/lobby/");
        }
      } catch (error) {
        // Nothing was deleted unless the keychain write succeeded; drop an Undo that would restore a key still here.
        if (kept && keychainEntries().some(function (entry) { return entry.fingerprint === target; })) {
          clearClearedKeypairBackup();
        }
        const status = statusFromError(error, "Unable to remove that key from this browser.");
        setStatus(statusNode, status.message, "error", {
          technicalDetails: status.technicalDetails || "Step: remove key " + target + " from this browser\nError: " + status.message,
        });
        renderSavedState(root);
      }
    }

    if (clearButton) {
      clearButton.addEventListener("click", clearBrowserIdentity);
    }

    if (clearIdentityButton) {
      clearIdentityButton.addEventListener("click", clearBrowserIdentity);
    }

    // After a reload inside the Undo window, say what was removed so Undo isn't shown alone.
    const pendingRemoval = pendingRemovalNotice();
    if (pendingRemoval) {
      setStatus(statusNode, pendingRemoval.wasActive
        ? "Cleared the saved browser keypair from local storage."
        : `Removed ${pendingRemoval.entry.username || "that"} key from this browser.`, "ok");
      renderSavedState(root);
    }

    if (undoClearLink) {
      undoClearLink.addEventListener("click", async function (event) {
        event.preventDefault();

        try {
          const restored = restoreClearedKeypairBackup();
          if (!restored) {
            setStatus(statusNode, "That key is gone from this browser. Use a key from another device to bring it back from a saved copy.", "error");
            renderSavedState(root);
            return;
          }

          await syncIdentityHint(preferredIdentityHint());
          renderSavedState(root);
          if (publicKeyField) {
            publicKeyField.value = localStorage.getItem(storageKeys.publicKey) || "";
          }
          setStatus(statusNode, "Restored the recently cleared browser keypair.", "ok");
        } catch (error) {
          const status = statusFromError(error, "Unable to restore the cleared browser keypair.");
          setStatus(statusNode, status.message, "error", {
            technicalDetails: status.technicalDetails || "Step: put the removed key back (" + removedKeyStorageKey + ")\nError: " + status.message,
          });
        }
      });
    }

    if (copyPublicButton) {
      copyPublicButton.addEventListener("click", async function () {
        const publicKey = localStorage.getItem(storageKeys.publicKey) || "";
        if (!publicKey) {
          setStatus(statusNode, "No saved public key is available to copy.", "error");
          return;
        }

        await copyText(publicKey);
        setStatus(statusNode, "Copied the saved public key.", "ok");
      });
    }

    if (copyPrivateButton) {
      copyPrivateButton.addEventListener("click", async function () {
        const privateKey = localStorage.getItem(storageKeys.privateKey) || "";
        if (!privateKey) {
          setStatus(statusNode, "No saved private key is available to copy.", "error");
          return;
        }

        await copyText(privateKey);
        setStatus(statusNode, "Copied the saved private key.", "ok");
      });
    }

    return true;
  }

  function bindComposePage(root) {
    if (rootIsBrowserSigningBound(root)) {
      return false;
    }
    markRootBrowserSigningBound(root);

    const form = root.querySelector("[data-compose-form]");
    const statusNode = root.querySelector('[data-role="compose-identity-status"]');
    const submitButtons = form ? Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]')) : [];
    const textFields = form ? composeDraftFields(form).filter(function (field) {
      if (field.tagName === "TEXTAREA") {
        return true;
      }

      if (field.tagName !== "INPUT") {
        return false;
      }

      const type = (field.getAttribute("type") || "text").toLowerCase();
      return type === "text" || type === "search";
    }) : [];
    const fieldNormalizationStatusNodes = form ? Array.from(root.querySelectorAll('[data-role="compose-field-normalization-status"]')) : [];
    const removeUnsupportedButtons = form ? Array.from(root.querySelectorAll('[data-action="remove-unsupported-compose-characters"]')) : [];
    const clearFieldsButtons = form ? Array.from(root.querySelectorAll('[data-action="clear-compose-fields"]')) : [];
    const cleanQuoteButtons = form ? Array.from(root.querySelectorAll('[data-action="clean-quote-text"]')) : [];
    const normalizationStatusNode = root.querySelector('[data-role="compose-normalization-status"]');
    const normalizationMessageNode = root.querySelector('[data-role="compose-normalization-message"]');
    if (!form) {
      return;
    }
    const audioInput = form.querySelector('[name="audio"]');
    if (audioInput && window.ForumAudioUpload) {
      window.ForumAudioUpload.bind(form, async function () {
        if (!localStorage.getItem(storageKeys.privateKey) || !localStorage.getItem(storageKeys.publicKey)) return '';
        return 'openpgp:' + String(await ensureStoredFingerprint()).toLowerCase();
      });
    }
    const imageInput = form.querySelector('[name="image"]');
    if (imageInput) {
      imageInput.disabled = !window.ForumImageUpload;
      if (window.ForumImageUpload) window.ForumImageUpload.bind(form, async function () {
        if (!localStorage.getItem(storageKeys.privateKey) || !localStorage.getItem(storageKeys.publicKey)) return '';
        return 'openpgp:' + String(await ensureStoredFingerprint()).toLowerCase();
      });
    }
    const draftKey = composeDraftKey(form);
    const unicodeAuthoredTextEnabled = root.dataset.unicodeAuthoredText === "1";
    const emojiAuthoredTextEnabled = unicodeAuthoredTextEnabled && root.dataset.emojiAuthoredText === "1";

    function updateComposeNormalizationStatus(message, kind) {
      if (!normalizationStatusNode) {
        return;
      }

      if (!message) {
        normalizationStatusNode.hidden = true;
        normalizationStatusNode.dataset.kind = "";
        if (normalizationMessageNode) {
          normalizationMessageNode.textContent = "";
        } else {
          normalizationStatusNode.textContent = "";
        }
        return;
      }

      normalizationStatusNode.hidden = false;
      normalizationStatusNode.dataset.kind = kind || "";
      if (normalizationMessageNode) {
        normalizationMessageNode.textContent = message;
      } else {
        normalizationStatusNode.textContent = message;
      }
    }

    function fieldStatusNode(field) {
      return fieldNormalizationStatusNodes.find(function (node) {
        return node.dataset.composeFieldStatusFor === field.name;
      }) || null;
    }

    function fieldRemoveButton(field) {
      return removeUnsupportedButtons.find(function (button) {
        return button.dataset.composeFieldRemoveFor === field.name;
      }) || null;
    }

    function clearFieldNormalizationStatuses() {
      fieldNormalizationStatusNodes.forEach(function (node) {
        node.hidden = true;
        node.dataset.kind = "";
        const messageNode = node.querySelector('[data-role="compose-field-normalization-message"]');
        if (messageNode) {
          messageNode.textContent = "";
        } else {
          node.textContent = "";
        }
      });

      removeUnsupportedButtons.forEach(function (button) {
        button.hidden = true;
        button.disabled = true;
      });
    }

    function updateFieldNormalizationStatus(field, message, kind, allowRemoval) {
      const node = fieldStatusNode(field);
      const button = fieldRemoveButton(field);
      if (!node) {
        return;
      }

      if (!message) {
        node.hidden = true;
        node.dataset.kind = "";
        const emptyMessageNode = node.querySelector('[data-role="compose-field-normalization-message"]');
        if (emptyMessageNode) {
          emptyMessageNode.textContent = "";
        } else {
          node.textContent = "";
        }
        if (button) {
          button.hidden = true;
          button.disabled = true;
        }
        return;
      }

      node.hidden = false;
      node.dataset.kind = kind || "";
      const messageNode = node.querySelector('[data-role="compose-field-normalization-message"]');
      if (messageNode) {
        messageNode.textContent = message;
      } else {
        node.textContent = message;
      }
      if (button) {
        button.hidden = !allowRemoval;
        button.disabled = !allowRemoval;
      }
    }

    function setSubmitButtonsDisabled(disabled) {
      submitButtons.forEach(function (button) {
        button.disabled = disabled;
      });
    }

    function normalizeComposeField(field, options) {
      const source = field.value;
      const config = Object.assign({}, options || {}, {
        allowUnicodeAuthoredText: unicodeAuthoredTextEnabled && (field.name === "subject" || field.name === "body"),
        allowEmojiAuthoredText: emojiAuthoredTextEnabled && (field.name === "subject" || field.name === "body"),
      });
      const result = normalizeComposeText(source, config);
      if (field.value !== result.text) {
        const start = field.selectionStart;
        const end = field.selectionEnd;
        const direction = field.selectionDirection;
        field.value = result.text;
        if (typeof start === "number" && typeof end === "number" && typeof field.setSelectionRange === "function") {
          field.setSelectionRange(
            normalizeComposeText(source.slice(0, start), config).text.length,
            normalizeComposeText(source.slice(0, end), config).text.length,
            direction
          );
        }
      }

      return result;
    }

    function fieldLabel(field) {
      return field.dataset.composeFieldLabel || field.name || "field";
    }

    function fieldByName(name) {
      return textFields.find(function (field) {
        return field.name === name;
      }) || null;
    }

    function normalizeComposeFields(options) {
      const config = options || {};
      const removeUnsupported = config.removeUnsupported !== false;
      const persistDraft = config.persistDraft !== false;
      const unsupportedFields = [];

      clearFieldNormalizationStatuses();

      textFields.forEach(function (field) {
        const result = normalizeComposeField(field, { removeUnsupported: removeUnsupported });
        if (result.unsupportedCount > 0) {
          unsupportedFields.push(field);
          updateFieldNormalizationStatus(
            field,
            fieldLabel(field) + " contains unsupported characters.",
            "error",
            true
          );
        } else if (result.removedUnsupportedCount > 0) {
          updateFieldNormalizationStatus(
            field,
            "Removed "
              + result.removedUnsupportedCount
              + " unsupported character"
              + (result.removedUnsupportedCount === 1 ? "" : "s")
              + " from "
              + fieldLabel(field)
              + ".",
            "ok",
            false
          );
        }
      });

      if (unsupportedFields.length > 0) {
        updateComposeNormalizationStatus("Remove unsupported characters before submitting.", "error");
      } else {
        updateComposeNormalizationStatus("", "");
      }

      if (persistDraft) {
        saveComposeDraft(form);
      }

      return {
        hasUnsupported: unsupportedFields.length > 0,
      };
    }

    function removeUnsupportedFromField(field) {
      if (!field) {
        return;
      }

      const result = normalizeComposeField(field, { removeUnsupported: true });
      if (result.removedUnsupportedCount > 0) {
        updateFieldNormalizationStatus(
          field,
          "Removed "
            + result.removedUnsupportedCount
            + " unsupported character"
            + (result.removedUnsupportedCount === 1 ? "" : "s")
            + " from "
            + fieldLabel(field)
            + ".",
          "ok",
          false
        );
      }

      const summary = normalizeComposeFields({ removeUnsupported: false });
      if (!summary.hasUnsupported && result.removedUnsupportedCount > 0) {
        updateFieldNormalizationStatus(
          field,
          "Removed "
            + result.removedUnsupportedCount
            + " unsupported character"
            + (result.removedUnsupportedCount === 1 ? "" : "s")
            + " from "
            + fieldLabel(field)
            + ".",
          "ok",
          false
        );
      }
    }

    function restoreComposeUiState({ persistDraft = true } = {}) {
      submitInFlight = false;
      setSubmitButtonsDisabled(false);
      normalizeComposeFields({ removeUnsupported: false, persistDraft });
    }

    function resetComposeFormToServerState() {
      form.reset();
      clearComposeDraft(form);
    }

    function resetPublishedComposeForm() {
      anonymousComposeAttempts.delete(form);
      form.reset();
      // A prefilled form can have the published text as its default value.
      composeDraftFields(form).forEach(function (field) {
        if (field.name === "subject" || field.name === "body") field.value = "";
      });
      if (window.ForumImageUpload) window.ForumImageUpload.clear(form);
      if (window.ForumAudioUpload) window.ForumAudioUpload.clear(form);
      delete form.__pendingImagePost;
    }

    // The form ends as it began: empty, with no draft, ready for another reply.
    function finishPublishedReply(result) {
      if (!pageKeepsReader(form, result)) {
        publishedInThisForm = true;
        navigateToCanonicalReply(result, composeFormFieldValue(form, "return_to"));
        return;
      }
      resetPublishedComposeForm();
      clearComposeDraft(form);
      clearRecentlyClearedComposeDraftKey();
      hideLoadingIndicator();
      setStatus(statusNode, "", "ok");
      restoreComposeUiState({ persistDraft: false });
      refreshComposeIdentityFromStorage();
    }

    function clearComposeFields() {
      anonymousComposeAttempts.delete(form);
      if (window.ForumImageUpload) window.ForumImageUpload.clear(form);
      if (window.ForumAudioUpload) window.ForumAudioUpload.clear(form);
      const imageField = form.querySelector('[name="image"]');
      if (imageField) imageField.value = "";
      delete form.__pendingImagePost;
      textFields.forEach(function (field) {
        field.value = "";
      });
      const themeChoice = form.querySelector('select[name="theme"]');
      if (themeChoice) themeChoice.value = "";
      clearComposeDraft(form);
      normalizeComposeFields({ removeUnsupported: false, persistDraft: false });
    }

    function cleanQuoteBody() {
      const bodyField = fieldByName("body");
      if (!bodyField) {
        return;
      }

      const result = cleanQuoteText(bodyField.value);
      if (result.changed) {
        bodyField.value = result.text;
      }
      normalizeComposeFields({ removeUnsupported: false });
      if (normalizationStatusNode && normalizationStatusNode.dataset.kind === "error") {
        return;
      }
      updateComposeNormalizationStatus(
        result.changed ? "Cleaned up the pasted quote." : "Nothing to clean up.",
        "ok"
      );
    }

    function clearTransientComposeStatus() {
      if (!statusNode) {
        return;
      }

      statusNode.textContent = "";
      statusNode.hidden = true;
      if (statusNode.dataset) {
        statusNode.dataset.kind = "";
      }
      renderTechnicalStatus(statusNode, "");
    }

    function anonymousComposeFields() {
      const fields = collectSignedSubmitFields(form);
      delete fields.author_identity_id;
      return JSON.stringify(fields);
    }

    function attachAnonymousComposeAttempt() {
      if (!(isThreadComposeForm(form) || isReplyComposeForm(form)) || isQuoteComposeForm(form)
          || !window.crypto || typeof window.crypto.getRandomValues !== "function") return;
      const fields = anonymousComposeFields();
      let attempt = anonymousComposeAttempts.get(form);
      if (!attempt || attempt.fields !== fields) {
        const bytes = window.crypto.getRandomValues(new Uint8Array(16));
        attempt = { fields, id: Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("") };
        anonymousComposeAttempts.set(form, attempt);
      }
      let input = form.querySelector('[name="compose_attempt"]');
      if (!input) {
        input = document.createElement("input");
        input.type = "hidden";
        input.name = "compose_attempt";
        form.appendChild(input);
      }
      input.value = attempt.id;
      saveComposeDraft(form);
    }

    async function reconcileAnonymousComposeAttempt() {
      const attempt = anonymousComposeAttempts.get(form);
      if (!attempt || !/^[a-f0-9]{32}$/.test(attempt.id) || attempt.fields !== anonymousComposeFields()) return;
      const fields = JSON.stringify(serializeComposeDraft(form).fields);
      const postId = (isReplyComposeForm(form) ? "reply-" : "thread-") + attempt.id;
      try {
        const response = await fetch("/api/get_post?post_id=" + encodeURIComponent(postId), { cache: "no-store" });
        if (!response.ok) return;
        const record = await response.text();
        if (!record.split("\n").includes("Post-ID: " + postId)) return;
        // Clear only text the server holds; a post that differs leaves the draft for a fresh send.
        const sameText = (text) => text.replace(/\r\n?/g, "\n").trim().normalize("NFC");
        const separator = record.indexOf("\n\n");
        if (separator < 0 || sameText(record.slice(separator + 2)) !== sameText(composeFormFieldValue(form, "body"))) return;
        if (submitInFlight || anonymousComposeAttempts.get(form) !== attempt
            || attempt.fields !== anonymousComposeFields()
            || JSON.stringify(serializeComposeDraft(form).fields) !== fields) return;
        const saved = loadComposeDraft(form);
        if (saved?.anonymousAttempt?.id !== attempt.id || JSON.stringify(saved.fields) !== fields) return;
        clearComposeDraft(form);
        resetPublishedComposeForm();
        restoreComposeUiState({ persistDraft: false });
      } catch (error) {
        // A failed lookup leaves the draft available for a retry.
      }
    }

    function isAnonymousComposeSubmitter(submitter) {
      return Boolean(submitter && submitter.dataset && submitter.dataset.action === "submit-anonymous-compose");
    }

    // Post with no connection: the text goes to the Outbox, queued, so nothing is sent until the connection returns.
    // Anonymous posts and images can't be sent from the Outbox, so they stay in the composer.
    async function keepComposeWhileOffline(submitter, timing) {
      const outboxCompose = window.forumOutboxCompose;
      if (isAnonymousComposeSubmitter(submitter) || composeImageFile(form) || !outboxCompose || typeof outboxCompose.queueFromForm !== "function") {
        setStatus(statusNode, "You're offline. Your text stays here; post it once you're back online.", "error");
        completeActionTiming(timing, "offline");
        restoreComposeUiState();
        return;
      }
      try {
        await outboxCompose.queueFromForm(form);
      } catch (error) {
        setStatus(statusNode, statusFromError(error, "Unable to save this post on this device.").message, "error");
        completeActionTiming(timing, "offline");
        restoreComposeUiState();
        return;
      }
      clearComposeFields();
      if (typeof outboxCompose.showUnsentReplies === "function") void outboxCompose.showUnsentReplies();
      setStatus(statusNode, "Saved on this device, not sent. It will be sent when you're back online.", "ok");
      if (statusNode) {
        const link = document.createElement("a");
        link.href = "/tools/outbox/";
        link.textContent = "Outbox";
        statusNode.append(" ", link);
      }
      completeActionTiming(timing, "queued_offline");
      restoreComposeUiState({ persistDraft: false });
    }

    async function submitOptimisticReply(timing) {
      const fields = collectReplySubmitFields(form);
      const operationKey = beginPendingReplyOperation(form, fields);
      if (operationKey === "") {
        return true;
      }

      let pendingCard = null;
      let clearedDraft = null;

      try {
        setStatus(statusNode, "Preparing signed reply...", "ok");
        markFirstFeedback(timing);
        markActionTiming(timing, "forum_fetch_start");
        const prepared = await prepareReplyFormForSigning(form);
        markActionTiming(timing, "forum_prepare_complete");
        timing.serverTiming = prepared.serverTiming || {};
        if (!prepared.ok) {
          throw new Error(prepared.error);
        }

        pendingCard = createPendingReplyCard({
          pendingId: `post-${prepared.postId}`,
          parentId: fields.parent_id,
          body: fields.body,
        });
        insertPendingReplyCard(root, pendingCard);
        clearedDraft = clearComposeDraftForPendingSubmit(form);

        setStatus(statusNode, "Posting signed reply...", "ok");
        let result = await signAndFinalizePreparedPost(fields, prepared, timing);
        result = await recoverSignedPreparedPostIfNeeded(form, prepareReplyFormForSigning, fields, timing, result, function () {
          setStatus(statusNode, "Refreshing signature and retrying reply...", "ok");
        });
        markActionTiming(timing, "forum_response_received");
        timing.serverTiming = result.serverTiming || {};
        if (!result.ok) {
          throw new Error(result.error);
        }

        markActionTiming(timing, "forum_reconcile_complete");
        completeActionTiming(timing, "ok");
        publishedInThisForm = true;
        navigateToCanonicalReply(result);
        return true;
      } catch (error) {
        removeNode(pendingCard);
        restoreComposeDraftAfterFailedSubmit(clearedDraft);
        throw error;
      } finally {
        clearPendingReplyOperation(form, operationKey);
      }
    }

    async function submitOptimisticThread(timing) {
      const fields = collectThreadSubmitFields(form);
      const operationKey = beginPendingThreadOperation(form);
      if (operationKey === "") {
        return true;
      }

      let pendingShell = null;
      let clearedDraft = null;

      try {
        setStatus(statusNode, "Preparing signed thread...", "ok");
        markFirstFeedback(timing);
        markActionTiming(timing, "forum_fetch_start");
        const prepared = await prepareThreadFormForSigning(form);
        markActionTiming(timing, "forum_prepare_complete");
        timing.serverTiming = prepared.serverTiming || {};
        if (!prepared.ok) {
          throw new Error(prepared.error);
        }

        pendingShell = createPendingThreadShell({
          pendingId: `post-${prepared.postId}`,
          subject: fields.subject,
          boardTags: fields.board_tags,
          body: fields.body,
        });
        insertPendingThreadShell(root, pendingShell);
        clearedDraft = clearComposeDraftForPendingSubmit(form);

        setStatus(statusNode, "Creating signed thread...", "ok");
        let result = await signAndFinalizePreparedPost(fields, prepared, timing);
        result = await recoverSignedPreparedPostIfNeeded(form, prepareThreadFormForSigning, fields, timing, result, function () {
          setStatus(statusNode, "Refreshing signature and retrying thread...", "ok");
        });
        markActionTiming(timing, "forum_response_received");
        timing.serverTiming = result.serverTiming || {};
        if (!result.ok) {
          throw new Error(result.error);
        }

        markActionTiming(timing, "forum_reconcile_complete");
        completeActionTiming(timing, "ok");
        publishedInThisForm = true;
        navigateToCanonicalThread(result, composeFormFieldValue(form, "return_to"));
        return true;
      } catch (error) {
        removeNode(pendingShell);
        restoreComposeDraftAfterFailedSubmit(clearedDraft);
        throw error;
      } finally {
        clearPendingThreadOperation(form, operationKey);
      }
    }

    async function submitSignedReplyAndNavigate(timing) {
      const clearedDraft = clearComposeDraftForPendingSubmit(form);
      try {
        setStatus(statusNode, "Posting signed reply...", "ok");
        markFirstFeedback(timing);
        markActionTiming(timing, "forum_fetch_start");
        const result = await submitSignedReplyFormToApi(form, timing);
        markActionTiming(timing, "forum_response_received");
        timing.serverTiming = result.serverTiming || {};
        if (!result.ok) {
          restoreComposeDraftAfterFailedSubmit(clearedDraft);
          throw new Error(result.error);
        }

        markActionTiming(timing, "forum_reconcile_complete");
        completeActionTiming(timing, "ok");
        finishPublishedReply(result);
        return true;
      } catch (error) {
        restoreComposeDraftAfterFailedSubmit(clearedDraft);
        throw error;
      }
    }

    function clearComposeAuthorIdentity(form) {
      let field = composeAuthorIdentityField(form);
      if (!field) {
        if (!form || typeof form.appendChild !== "function") {
          return;
        }

        field = document.createElement("input");
        field.type = "hidden";
        field.name = "author_identity_id";
        form.appendChild(field);
      }

      field.value = "";
    }

    function shouldHonorRecentlyClearedDraft() {
      return recentlyClearedComposeDraftKey() === draftKey;
    }

    function refreshComposeIdentityFromStorage() {
      ensureComposeAuthorIdentity(form);
      renderIdentityPreparationState(root, identityPreparationState());
      if (!hasBrowserKeypair()) {
        return;
      }

      void ensureStoredFingerprint().then(function () {
        ensureComposeAuthorIdentity(form);
        renderIdentityPreparationState(root, identityPreparationState());
      }).catch(function () {});
    }

    refreshComposeIdentityFromStorage();
    // A key changed in this window (Account) signs the draft with the new key.
    // A key switched in another tab still trips the signing-identity check.
    window.addEventListener("forum:identity-changed", function () {
      ensureComposeAuthorIdentity(form);
    });

    if (hasBrowserKeypair()) {
      void syncIdentityHint(preferredIdentityHint()).catch(function () {});
    }

    let publishedInThisForm = false;

    if (root.dataset.composeSubmitted === "1") {
      resetComposeFormToServerState();
      normalizeComposeFields({ removeUnsupported: false, persistDraft: false });
    } else if (shouldHonorRecentlyClearedDraft()) {
      // A link opened after publishing carries new text; Back to one carries the published text.
      if (hasExplicitComposePrefill(textFields) && !isBackForwardNavigation()) {
        resetComposeFormToServerState();
      } else {
        resetPublishedComposeForm();
        restoreComposeDraft(form);
        // The browser restores typed text after this runs, so pageshow has to clear it again.
        publishedInThisForm = isBackForwardNavigation();
      }
      clearRecentlyClearedComposeDraftKey();
      normalizeComposeFields({ removeUnsupported: false, persistDraft: false });
    } else if (hasExplicitComposePrefill(textFields)) {
      normalizeComposeFields({ removeUnsupported: false });
    } else {
      restoreComposeDraft(form);
      normalizeComposeFields({ removeUnsupported: false });
    }

    // The server refused this attempt's ID for good; keep the text and send it under a fresh ID next time.
    if (root.dataset.composeAttemptRetired !== undefined) {
      anonymousComposeAttempts.delete(form);
      saveComposeDraft(form);
    }

    textFields.forEach(function (field) {
      // Saving during a submit would bring the published text back after Back.
      field.addEventListener("input", function () {
        normalizeComposeFields({ removeUnsupported: false, persistDraft: !submitInFlight });
      });
      field.addEventListener("change", function () {
        if (!submitInFlight) saveComposeDraft(form);
      });
    });

    removeUnsupportedButtons.forEach(function (button) {
      button.addEventListener("click", function () {
        removeUnsupportedFromField(fieldByName(button.dataset.composeFieldRemoveFor || ""));
      });
    });

    clearFieldsButtons.forEach(function (button) {
      button.addEventListener("click", clearComposeFields);
    });

    cleanQuoteButtons.forEach(function (button) {
      button.addEventListener("click", cleanQuoteBody);
    });

    function primaryComposeSubmitter() {
      return submitButtons.find(function (button) {
        return !button.disabled && !isAnonymousComposeSubmitter(button);
      }) || null;
    }

    function submitComposeFromKeyboard(event) {
      if (!event || !(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey) {
        return;
      }

      if (event.key !== "Enter") {
        return;
      }

      // Any typing field submits: the body, and also Title, tags and the event fields.
      const target = event.target || null;
      const inputType = target && target.tagName === "INPUT"
        ? String((typeof target.getAttribute === "function" && target.getAttribute("type")) || "text").toLowerCase()
        : "";
      const typingInput = inputType !== "" && !["checkbox", "radio", "file", "button", "submit", "reset", "image", "hidden"].includes(inputType);
      if (!target || (target.tagName !== "TEXTAREA" && !typingInput)) {
        return;
      }

      const submitter = primaryComposeSubmitter();
      if (!submitter) {
        return;
      }

      event.preventDefault();
      if (typeof form.requestSubmit === "function") {
        form.requestSubmit(submitter);
        return;
      }

      submitter.click();
    }

    form.addEventListener("keydown", submitComposeFromKeyboard);

    let replyRenderDocumentPromise = null;
    let reconciledReplyDocument = null;
    // A reply can change thread state the root card shows: a `title:` line retitles the
    // thread, and the signals line names it. The fetched page is server-rendered and
    // identical for every viewer, so copying those two pieces is the same as a reload.
    function syncThreadRootFromDocument(doc) {
      const liveRoot = document.querySelector('.thread-root-card');
      const canonicalRoot = doc.querySelector('.thread-root-card');
      if (!liveRoot || !canonicalRoot) return;
      const liveHeading = liveRoot.querySelector('h1');
      const heading = canonicalRoot.querySelector('h1');
      if (liveHeading && heading && liveHeading.textContent !== heading.textContent) {
        liveHeading.textContent = heading.textContent;
        if (doc.title) document.title = doc.title;
      }
      const liveSignals = liveRoot.querySelector('[data-role="post-signals"][data-signal-scope="thread"]');
      const signals = canonicalRoot.querySelector('[data-role="post-signals"][data-signal-scope="thread"]');
      if (liveSignals && signals && liveSignals.outerHTML !== signals.outerHTML) liveSignals.replaceWith(document.importNode(signals, true));
    }
    function loadReplyRenderDocument(url) {
      if (!replyRenderDocumentPromise) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 15000);
        replyRenderDocumentPromise = (async () => {
          let step = 'Fetch thread';
          let status;
          try {
            const response = await fetch(url, {credentials:'same-origin', cache:'no-store', signal:controller.signal});
            status = response.status;
            if (!response.ok) throw new Error('HTTP ' + status);
            step = 'Read thread response';
            const html = await response.text();
            step = 'Parse thread HTML';
            return {doc:new DOMParser().parseFromString(html, 'text/html'), status, redirected:response.redirected};
          } catch (cause) {
            const summary = controller.signal.aborted ? 'The thread took too long to load.'
              : status >= 400 ? 'The server returned HTTP ' + status + '.' : 'The thread could not be loaded.';
            throw Object.assign(new Error(summary), {cause, step:controller.signal.aborted ? step + ' (15 s timeout)' : step, status, summary});
          }
        })().finally(() => { clearTimeout(timer); replyRenderDocumentPromise = null; });
      }
      return replyRenderDocumentPromise;
    }
    const continuation = isReplyComposeForm(form) && window.ForumReplyContinuation && !window.location.pathname.startsWith('/forte')
      ? window.ForumReplyContinuation.bind(form, root, {
        card: createPendingReplyCard, insert: insertPendingReplyCard, clearDraft: clearComposeDraft,
        prepare: async function (captured, attachment, description, photoLines) {
          let fields = Object.assign({}, captured);
          try {
            await ensureActionIdentity(null, isRegisteredIdentity() ? null : statusNode);
          } catch (error) {
            throw accountCreationFailure(error);
          } finally {
            if (statusNode && statusNode.dataset.kind === "info") setStatus(statusNode, "", "ok");
          }
          const identity = currentAuthorIdentityId();
          if (fields.author_identity_id && fields.author_identity_id !== identity) throw new Error("The signing identity changed. Restore that identity and retry.");
          fields.author_identity_id = identity;
          let imageFile;
          if (attachment) {
            const image = await window.ForumImagePrepare.prepare(attachment);
            fields = await imageSignedFields(fields, image, description, photoLines || []);
            imageFile = image.file;
          }
          const response = await submitUrlEncoded('/api/prepare_reply', fields);
          const prepared = parsePreparedPostJsonResponse(response.text, response.serverTiming, "Unable to prepare reply.");
          if (!prepared.ok) throw new Error(prepared.error);
          return {fields: Object.assign({}, fields, imageFile ? {imageFile} : {}), prepared};
        },
        finalize: async function (delivery) {
          const result = await finalizeOutboxPost(delivery.fields, delivery.prepared);
          return result.retryableIdentityMismatch
            ? Object.assign({}, result, {error:"The signing identity changed. Restore that identity and retry."})
            : result;
        },
        clearImage: function () {
          window.ForumImageUpload?.clear(form);
          const description = form.querySelector('[name="image_description"]');
          if (description) description.value = '';
        },
        renderPost: async function (postId, threadId, commitSha, diagnostic = {}) {
          const url = canonicalReplyUrl({postId, threadId, commitSha:commitSha || ''});
          diagnostic.step = 'Fetch thread';
          diagnostic.reads = 1;
          let result = await loadReplyRenderDocument(url);
          // An in-flight snapshot can predate another reply's confirmation.
          if (!result.doc.getElementById('post-' + postId)) {
            diagnostic.reads++;
            result = await loadReplyRenderDocument(url);
          }
          const {doc, status, redirected} = result;
          Object.assign(diagnostic, {step:'Find reply card', status, redirected});
          const post = doc.getElementById('post-' + postId);
          if (!post?.matches('.post-card[data-post-id]')) {
            const summary = post ? 'The reply has an unexpected format.' : 'The loaded thread did not include this reply.';
            throw Object.assign(new Error(summary), {summary});
          }
          diagnostic.step = 'Prepare reply card';
          const catalog = doc.querySelector('[data-agent-response-mode-catalog]');
          if (catalog && !document.querySelector('[data-agent-response-mode-catalog]')) document.body.append(document.importNode(catalog, true));
          // Reconcile grouping and bylines of earlier cards as a reload would,
          // preserving their bound controls and the active composer itself.
          const editor = form.querySelector('[name="body"]');
          const editorTop = editor.getBoundingClientRect().top;
          if (reconciledReplyDocument !== doc) {
            reconciledReplyDocument = doc;
            syncThreadRootFromDocument(doc);
            for (const canonical of doc.querySelectorAll('.post-card[data-post-id]')) {
              const live = document.getElementById(canonical.id);
              if (!live?.matches('.post-card[data-post-id]')) continue;
              if (canonical.hasAttribute('data-replies')) live.setAttribute('data-replies', canonical.getAttribute('data-replies'));
              for (const name of ['continuation', 'meta-deferred']) live.classList.toggle(name, canonical.classList.contains(name));
              if (canonical.hasAttribute('data-time')) live.setAttribute('data-time', canonical.getAttribute('data-time'));
              else live.removeAttribute('data-time');
              const currentByline = live.querySelector(':scope > [data-post-byline]');
              const byline = canonical.querySelector(':scope > [data-post-byline]');
              if (currentByline?.outerHTML !== byline?.outerHTML) {
                currentByline?.remove();
                if (byline) {
                  const index = Array.from(canonical.children).indexOf(byline);
                  live.insertBefore(document.importNode(byline, true), live.children[index] || null);
                }
              }
            }
          }
          if (document.activeElement === editor) window.scrollBy(0, editor.getBoundingClientRect().top - editorTop);
          return document.importNode(post, true);
        },
        bindPost: post => window.ForumThreadReactions?.bindWithin(post),
        confirm: async function (delivery) {
          const controller = new AbortController();
          const timer = setTimeout(() => controller.abort(), 10000);
          let text;
          try {
            const response = await fetch('/api/get_post?post_id=' + encodeURIComponent(delivery.prepared.postId), {credentials:'same-origin', cache:'no-store', signal:controller.signal});
            if (response.status === 404) return false;
            if (!response.ok) throw new Error("Unable to check this reply. Retry when the connection is available.");
            text = await response.text();
          } catch (error) {
            if (controller.signal.aborted) throw new Error("Checking this reply took too long. Retry.");
            throw error;
          } finally { clearTimeout(timer); }
          if (!text.includes('Post-ID: ' + delivery.prepared.postId + '\n') || !text.includes('Thread-ID: ' + delivery.fields.thread_id + '\n') || text.slice(text.indexOf('\n\n') + 2).trimEnd() !== delivery.prepared.canonicalRecord.slice(delivery.prepared.canonicalRecord.indexOf('\n\n') + 2).trimEnd()) {
            throw new Error("The saved reply does not match its server record. Keep this page open and contact the operator.");
          }
          return true;
        }
      }) : null;
    let submitInFlight = false;
    form.addEventListener("submit", async function (event) {
      if (isPollyannaPaste(form)) {
        // Already signed by its author's key: send it as typed and let the server check it.
        return;
      }
      event.preventDefault();
      if (submitInFlight) {
        return;
      }

      const submitter = event.submitter;
      const timing = startActionTiming(`compose_${form.dataset.composeKind || "submit"}`);
      submitInFlight = true;
      setSubmitButtonsDisabled(true);
      const normalizationResult = normalizeComposeFields({ removeUnsupported: false });
      if (normalizationResult.hasUnsupported) {
        submitInFlight = false;
        setSubmitButtonsDisabled(false);
        completeActionTiming(timing, "validation_error");
        return;
      }

      try {
        if (typeof navigator !== "undefined" && navigator.onLine === false) {
          await keepComposeWhileOffline(submitter, timing);
          return;
        }

        if (isAnonymousComposeSubmitter(submitter) && composeImageFile(form)) {
          throw new Error("Image attachments require signed publication by an approved member. Remove the image to post anonymously.");
        }
        if (isAnonymousComposeSubmitter(submitter) && composeAudioFile(form)) {
          throw new Error("Audio attachments require signed publication by an approved member. Remove the audio to post anonymously.");
        }
        if (isAnonymousComposeSubmitter(submitter)) {
          clearComposeAuthorIdentity(form);
          attachAnonymousComposeAttempt();
          setStatus(statusNode, "Sending anonymous post...", "ok");
          markFirstFeedback(timing);
          completeActionTiming(timing, "submit");
          showLoadingIndicator();
          form.submit();
          return;
        }

        // A reply with audio can't be kept as a pending card yet, so it posts the ordinary way.
        if (continuation && !composeAudioFile(form)) {
          const fields = collectReplySubmitFields(form);
          const image = form.__imageState;
          if (image?.error) throw image.error;
          const attachment = image && (image.file || image.sourceFile);
          if (!fields.body.trim() && !attachment) throw new Error("Write a reply before posting.");
          const description = composeFormFieldValue(form, "image_description").trim();
          if (attachment && (new TextEncoder().encode(description).length > 500 || /[\x00-\x1f\x7f]/.test(description))) throw new Error("Image descriptions must be at most 500 bytes and contain no control characters.");
          continuation.send(fields, attachment, description, attachment && window.ForumImageUpload ? window.ForumImageUpload.chosenLines(form) : []);
          setStatus(statusNode, "", "ok");
          restoreComposeUiState();
          completeActionTiming(timing, "queued");
          return;
        }

        showLoadingIndicator();
        markActionTiming(timing, "forum_identity_start");
        await ensureComposeIdentity(root, statusNode, timing);
        markActionTiming(timing, "forum_identity_ready");
        ensureComposeAuthorIdentity(form);
        if (composeImageFile(form) || composeAudioFile(form)) {
          setStatus(statusNode, composeAudioFile(form) && !composeImageFile(form) ? "Checking, signing and uploading audio…" : "Validating, signing and uploading image…", "ok");
          const result = await submitImageCompose(form);
          if (!result.ok) throw new Error(result.error);
          clearComposeDraftForPendingSubmit(form);
          completeActionTiming(timing, "ok");
          if (isReplyComposeForm(form)) {
            finishPublishedReply(result);
            return;
          }
          publishedInThisForm = true;
          navigateToCanonicalThread(result, composeFormFieldValue(form, "return_to"));
          return;
        }
        if (isThreadComposeForm(form) && await submitOptimisticThread(timing)) {
          return;
        }

        if (isReplyComposeForm(form) && isInlineReplyComposer(root) && await submitOptimisticReply(timing)) {
          return;
        }

        if (isReplyComposeForm(form) && await submitSignedReplyAndNavigate(timing)) {
          return;
        }

        hideLoadingIndicator();
        setStatus(statusNode, "Unable to identify compose form type.", "error");
        completeActionTiming(timing, "validation_error");
        restoreComposeUiState();
      } catch (error) {
        hideLoadingIndicator();
        timing.errorKind = error instanceof Error && error.name ? error.name : "error";
        // A post that may have reached the server is never queued again (that could publish it twice); say what happened instead.
        const status = isConnectionFailure(error)
          ? {
            message: form.querySelector('[data-action="save-compose-outbox"]')
              ? "Couldn't reach the server. Your text is still here: try again, or Save to Outbox to send it later."
              : "Couldn't reach the server. Your text is still here: try again.",
            technicalDetails: statusFromError(error, "").technicalDetails || (error && error.message) || "",
          }
          : statusFromError(error, "Unable to prepare your browser identity. Use /account/key/ manually.");
        setStatus(
          statusNode,
          status.message,
          "error",
          { technicalDetails: status.technicalDetails }
        );
        if (error && error.accountCreationFailure && statusNode) {
          // Retry posts the same draft again; registration is re-checked first.
          const retry = document.createElement("button");
          retry.type = "button";
          retry.className = "compose-identity-retry";
          retry.textContent = "Retry";
          retry.addEventListener("click", function () {
            setStatus(statusNode, "", "ok");
            form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
          });
          statusNode.append(" ", retry);
        }
        markFirstFeedback(timing);
        completeActionTiming(timing, "error");
        restoreComposeUiState();
      }
    });

    window.addEventListener("pageshow", function (event) {
      clearPendingComposeArtifacts(root, form);
      clearTransientComposeStatus();
      refreshComposeIdentityFromStorage();

      if (publishedInThisForm || shouldHonorRecentlyClearedDraft()) {
        publishedInThisForm = false;
        resetPublishedComposeForm();
        refreshComposeIdentityFromStorage();
        if (shouldHonorRecentlyClearedDraft()) clearRecentlyClearedComposeDraftKey();
        restoreComposeDraft(form);
        restoreComposeUiState({ persistDraft: false });
        return;
      }

      restoreComposeUiState();
      if (event && event.persisted) void reconcileAnonymousComposeAttempt();
    });

    void reconcileAnonymousComposeAttempt();
    return true;
  }

  function initBrowserSigning(root) {
    const scope = root && typeof root.querySelector === "function" ? root : document;
    scheduleIdentityPrewarm(scope);
    scheduleAutomaticGuestIdentity(scope);

    const accountRoot = scope.matches && scope.matches("[data-account-key-root]")
      ? scope
      : scope.querySelector("[data-account-key-root]");
    if (accountRoot) {
      bindAccountKeyPage(accountRoot);
    }

    const composeRoots = scope.matches && scope.matches("[data-compose-root]")
      ? [scope]
      : typeof scope.querySelectorAll === "function"
        ? Array.from(scope.querySelectorAll("[data-compose-root]"))
        : typeof scope.querySelector === "function"
          ? [scope.querySelector("[data-compose-root]")].filter(Boolean)
          : [];
    composeRoots.forEach(function (composeRoot) {
      bindComposePage(composeRoot);
    });
  }

  window.ForumBrowserSigning = window.ForumBrowserSigning || {};
  window.ForumBrowserSigning.init = initBrowserSigning;
  window.ForumBrowserSigning.ensureActionIdentity = ensureActionIdentity;
  window.ForumBrowserSigning.saveRegisteredName = saveRegisteredName;
  window.ForumBrowserSigning.normalizeProfileName = normalizeProfileName;
  window.ForumBrowserSigning.submitSignedApproval = submitSignedApproval;
  window.ForumBrowserSigning.submitSignedPrivateAccessConfirmation = submitSignedPrivateAccessConfirmation;
  window.ForumBrowserSigning.submitSignedRetraction = submitSignedRetraction;
  window.ForumBrowserSigning.submitSignedPostFormat = submitSignedPostFormat;
  window.ForumBrowserSigning.signCanonicalRecord = signCanonicalRecord;
  window.ForumBrowserSigning.prepareOutboxPost = prepareOutboxPost;
  window.ForumBrowserSigning.finalizeOutboxPost = finalizeOutboxPost;

  // Approved members' pages fetch this script later, with the messaging scripts,
  // after DOMContentLoaded has fired; set up right away then, or the composer
  // never gets its Ctrl+Enter shortcut.
  if (document.readyState === "interactive" || document.readyState === "complete") {
    initBrowserSigning(document);
  } else {
    document.addEventListener("DOMContentLoaded", function () {
      initBrowserSigning(document);
    });
  }
})();
