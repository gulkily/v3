(function () {
  let actionTimingSequence = 0;
  const pendingReactionOperations = new Set();
  const boundThreadRoots = new WeakSet();
  const boundPostRoots = new WeakSet();
  const reactionStateVersion = 1;
  const reactionMarkerLimit = 1000;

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
      key_generation_ms: timingDelta(timing, "forum_key_generation_start", "forum_key_generation_end"),
      link_identity_ms: timingDelta(timing, "forum_link_identity_fetch_start", "forum_link_identity_response"),
      identity_hint_ms: timingDelta(timing, "forum_identity_hint_fetch_start", "forum_identity_hint_response"),
      prepare_ms: timingDelta(timing, "forum_action_start", "forum_prepare_complete"),
      network_ms: timingDelta(timing, "forum_fetch_start", "forum_response_received"),
      server_timing: timing.serverTiming || {},
      error_kind: timing.errorKind || "",
    });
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

  // Details for a status line use the site's shared disclosure (ForumFailureDetails: closed,
  // with Copy), placed after the line. It goes away when the line is hidden or rewritten.
  const detailWatchers = new WeakMap();

  function detailFields(technicalDetails) {
    const fields = {};
    technicalDetails.split("\n").forEach((line, index) => {
      const pair = line.match(/^([a-z_]+): (.*)$/);
      if (pair) fields[pair[1]] = pair[2];
      else if (line.trim() !== "") fields[index === 0 ? "detail" : `detail_${index}`] = line.trim();
    });
    return fields;
  }

  function renderTechnicalFeedback(node, technicalDetails) {
    const shared = typeof window !== "undefined" ? window.ForumFailureDetails : null;
    if (!node || !shared || typeof node.after !== "function") {
      return;
    }
    // Disconnecting also drops the watcher's queued records, so the rewrite that led here
    // does not take away the Details shown below.
    if (detailWatchers.has(node)) detailWatchers.get(node).disconnect();
    detailWatchers.delete(node);
    shared.clear(node);
    if (technicalDetails === "") {
      return;
    }
    shared.show(node, null, detailFields(technicalDetails));
    if (typeof MutationObserver === "function") {
      const watcher = new MutationObserver(() => {
        watcher.disconnect();
        detailWatchers.delete(node);
        shared.clear(node);
      });
      watcher.observe(node, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ["hidden"] });
      detailWatchers.set(node, watcher);
    }
  }

  // Feedback line -> reactions on it that are waiting in the Outbox. Each entry's finish()
  // shows the result once the Outbox retry loop sees the item accepted or refused.
  const outboxNotices = new Map();

  function addOutboxNotice(node, itemId, text, finish) {
    if (!node || !itemId) return;
    const notices = (outboxNotices.get(node) || []).filter((notice) => notice.itemId !== itemId);
    notices.push({ itemId, text, finish });
    outboxNotices.set(node, notices);
  }

  // A reaction safely in the Outbox is still on its way, not a failure: the status line says
  // only this, in the muted "pending" kind; why it is waiting goes in Details.
  const pendingSendText = "Sending…";

  function outboxNoticeLabel() {
    return pendingSendText;
  }

  // While this page's own request for an Outbox item is running, it holds a lock named for
  // the item, so an Outbox pass (here or in another tab) does not take the "sending" item for
  // an interrupted one and send it a second time. Keep the name in step with outbox_sender.js.
  async function holdInFlight(item) {
    const locks = typeof navigator !== "undefined" && navigator.locks && typeof navigator.locks.request === "function";
    if (!item || !item.id || !locks) return () => {};
    let release = () => {};
    await new Promise((granted) => {
      navigator.locks.request(`forum-outbox-in-flight:${item.id}`, () => new Promise((done) => {
        release = done;
        granted();
      })).catch(() => granted());
    });
    return release;
  }

  // Shows "Sending…" if the server has not answered after a short wait; stop() cancels it.
  function quietAfterWait(node, outboxItem) {
    if (!outboxItem || typeof setTimeout !== "function") return { stop() {} };
    const timer = setTimeout(() => setFeedback(node, pendingSendText, "pending"), reactionQuietAfterMs);
    return { stop() { clearTimeout(timer); } };
  }

  function pendingSendDetails(feedback) {
    return [feedback.message, feedback.technicalDetails, "Saved in your Outbox; it will be sent automatically."]
      .filter(Boolean).join("\n");
  }

  // Called after each Outbox pass: an accepted reaction item is removed from storage,
  // a refused one is kept as rejected.
  async function settleOutboxNotices(results) {
    if (!outboxNotices.size || !outboxAvailable()) return;
    let stored = [];
    try { stored = await window.forumOutboxStorage.list(); } catch (ignored) { return; }
    const byId = new Map(stored.map((item) => [item.id, item]));
    const resultById = new Map((results || []).filter(Boolean).map((item) => [item.id, item]));
    outboxNotices.forEach((notices, node) => {
      const remaining = [];
      const finished = [];
      notices.forEach((notice) => {
        const item = byId.get(notice.itemId);
        if (!item || item.state === "accepted") {
          finished.push([notice, true, resultById.get(notice.itemId) || item || null]);
        } else if (["rejected", "conflicted", "cancelled", "needs_attention"].indexOf(item.state) !== -1) {
          finished.push([notice, false, item]);
        } else {
          remaining.push(notice);
        }
      });
      if (remaining.length) outboxNotices.set(node, remaining); else outboxNotices.delete(node);
      finished.forEach(([notice, accepted, item]) => notice.finish(accepted, item));
    });
  }

  function setFeedback(node, message, kind) {
    const technicalDetails = arguments.length > 3 && arguments[3] && typeof arguments[3].technicalDetails === "string"
      ? arguments[3].technicalDetails.trim()
      : "";
    if (!node) {
      return;
    }

    // A reaction waiting in the Outbox keeps saying so until the Outbox resends it.
    const notices = (outboxNotices.get(node) || []).map((notice) => notice.text)
      .filter((text) => message.indexOf(text) === -1);
    const text = notices.length ? `${message} ${notices.join(" ")}`.trim() : message;
    if (text === "" && technicalDetails === "") {
      node.textContent = "";
      node.removeAttribute("data-kind");
      node.hidden = true;
      renderTechnicalFeedback(node, "");
      return;
    }
    node.textContent = text;
    node.setAttribute("data-kind", kind);
    node.hidden = false;
    renderTechnicalFeedback(node, technicalDetails);
  }

  // Retry beside a failed account creation presses the same reaction again.
  function offerReactionRetry(node, button) {
    if (!node || typeof document.createElement !== "function") {
      return;
    }
    const retry = document.createElement("button");
    retry.type = "button";
    retry.className = "reaction-retry";
    retry.textContent = "Retry";
    retry.addEventListener("click", function (event) {
      event.stopPropagation();
      node.hidden = true;
      button.click();
    });
    node.append(" ", retry);
  }

  function qdbFeedbackNode(root) {
    return root.querySelector('[data-role="qdb-reaction-feedback"]');
  }

  function reactionFeedbackTarget(root, legacyRole) {
    const sharedNode = qdbFeedbackNode(root);

    return {
      node: sharedNode || root.querySelector(`[data-role="${legacyRole}"]`),
      isSharedQdbStatus: sharedNode !== null,
    };
  }

  function clearQdbFeedback(node, isSharedQdbStatus) {
    if (!node || !isSharedQdbStatus) {
      return;
    }

    node.textContent = "";
    node.removeAttribute("data-kind");
    node.hidden = true;
  }

  function reactionStorage() {
    try {
      if (typeof window !== "undefined" && window.localStorage) {
        return window.localStorage;
      }
      if (typeof localStorage !== "undefined") {
        return localStorage;
      }
    } catch (error) {
    }

    return null;
  }

  function reactionSiteNamespace() {
    const runtime = typeof window !== "undefined" ? window.forumBrowserRuntime : null;
    const namespace = runtime && typeof runtime.namespace === "string" ? runtime.namespace : "";

    return /^[a-z][a-z0-9-]*$/.test(namespace) ? namespace : "";
  }

  function reactionIdentityId(candidate) {
    const identityId = String(candidate || "").trim().toLowerCase();

    return identityId === "" ? "" : identityId;
  }

  function currentReactionIdentityId() {
    try {
      const helper = typeof window !== "undefined" ? window.__forumBrowserIdentity : null;
      if (helper && typeof helper.currentAuthorIdentityId === "function") {
        const helperIdentityId = reactionIdentityId(helper.currentAuthorIdentityId());
        if (helperIdentityId !== "") {
          return helperIdentityId;
        }
      }

      const storage = reactionStorage();
      const fingerprint = storage ? String(storage.getItem("forum_pki_fingerprint") || "").trim().toLowerCase() : "";
      return /^[a-f0-9]{40}$/.test(fingerprint) ? `openpgp:${fingerprint}` : "";
    } catch (error) {
      return "";
    }
  }

  function reactionStorageKey(namespace, identityId) {
    return `forum-reaction-state-v${reactionStateVersion}:${namespace}:${encodeURIComponent(identityId)}`;
  }

  function reactionMarker(kind, id, tag) {
    const targetKind = String(kind || "");
    const targetId = String(id || "");
    const reactionTag = String(tag || "");

    if (!/^(thread|post)$/.test(targetKind) || targetId === "" || reactionTag === "") {
      return null;
    }

    return { kind: targetKind, id: targetId, tag: reactionTag };
  }

  function reactionMarkerKey(marker) {
    return JSON.stringify([marker.kind, marker.id, marker.tag]);
  }

  function reactionMarkersForIdentity(identityId) {
    const namespace = reactionSiteNamespace();
    const normalizedIdentityId = reactionIdentityId(identityId);
    const storage = reactionStorage();
    if (namespace === "" || normalizedIdentityId === "" || !storage) {
      return [];
    }

    try {
      const value = storage.getItem(reactionStorageKey(namespace, normalizedIdentityId));
      const parsed = JSON.parse(value || "null");
      if (!parsed || parsed.version !== reactionStateVersion || !Array.isArray(parsed.markers)) {
        return [];
      }

      const uniqueMarkers = new Map();
      parsed.markers.slice(-reactionMarkerLimit).forEach(function (rawMarker) {
        const marker = rawMarker && reactionMarker(rawMarker.kind, rawMarker.id, rawMarker.tag);
        if (marker) {
          uniqueMarkers.set(reactionMarkerKey(marker), marker);
        }
      });

      return Array.from(uniqueMarkers.values());
    } catch (error) {
      return [];
    }
  }

  function rememberReactionMarker(kind, id, tag, identityId) {
    const marker = reactionMarker(kind, id, tag);
    const namespace = reactionSiteNamespace();
    const normalizedIdentityId = reactionIdentityId(identityId || currentReactionIdentityId());
    const storage = reactionStorage();
    if (!marker || namespace === "" || normalizedIdentityId === "" || !storage) {
      return false;
    }

    try {
      const markers = reactionMarkersForIdentity(normalizedIdentityId);
      const uniqueMarkers = new Map(markers.map(function (existingMarker) {
        return [reactionMarkerKey(existingMarker), existingMarker];
      }));
      uniqueMarkers.set(reactionMarkerKey(marker), marker);
      storage.setItem(reactionStorageKey(namespace, normalizedIdentityId), JSON.stringify({
        version: reactionStateVersion,
        markers: Array.from(uniqueMarkers.values()).slice(-reactionMarkerLimit),
      }));
      return true;
    } catch (error) {
      return false;
    }
  }

  function reactionButtonTargetId(button, kind) {
    if (!button || typeof button.getAttribute !== "function") {
      return "";
    }

    if (kind === "post") {
      const buttonPostId = button.getAttribute("data-post-id") || "";
      if (buttonPostId !== "") {
        return buttonPostId;
      }

      const postRoot = typeof button.closest === "function" ? button.closest(".post-card[data-post-id]") : null;
      return postRoot ? (postRoot.getAttribute("data-post-id") || "") : "";
    }

    const threadRoot = typeof button.closest === "function" ? button.closest("[data-thread-reactions-root]") : null;
    return threadRoot ? (threadRoot.getAttribute("data-thread-id") || "") : "";
  }

  function qdbVoteTagsForRoot(root) {
    if (!root || typeof root.querySelector !== "function") {
      return new Set();
    }

    const pair = root.querySelector("[data-qdb-vote-pair]");
    const encodedTags = pair && typeof pair.getAttribute === "function" ? pair.getAttribute("data-qdb-vote-tags") : "";
    try {
      const tags = JSON.parse(encodedTags || "[]");
      return new Set(Array.isArray(tags) ? tags.filter(function (tag) {
        return typeof tag === "string" && tag !== "";
      }) : []);
    } catch (error) {
      return new Set();
    }
  }

  function isQdbVoteMarkerForRoot(marker, root) {
    return marker.kind === "thread" && qdbVoteTagsForRoot(root).has(marker.tag);
  }

  function hydrateQdbVoteMarker(marker, target) {
    if (!marker || marker.kind !== "thread") {
      return;
    }

    matchingRoots(target || (typeof document !== "undefined" ? document : null), "[data-thread-reactions-root]").forEach(function (root) {
      if ((root.getAttribute("data-thread-id") || "") !== marker.id || !isQdbVoteMarkerForRoot(marker, root)) {
        return;
      }

      const pair = root.querySelector("[data-qdb-vote-pair]");
      if (!pair || typeof pair.querySelectorAll !== "function") {
        return;
      }

      Array.from(pair.querySelectorAll('[data-action="apply-thread-tag"]')).forEach(function (button) {
        if (!(button instanceof HTMLButtonElement)) {
          return;
        }

        button.disabled = true;
        button.setAttribute("aria-pressed", "true");
        if (button.getAttribute("data-tag") === marker.tag) {
          button.setAttribute("data-vote-chosen", "true");
        }
      });
    });
  }

  function hydrateReactionMarker(marker, root) {
    const target = root || (typeof document !== "undefined" ? document : null);
    if (!target || typeof target.querySelectorAll !== "function") {
      return;
    }

    const action = marker.kind === "thread" ? "apply-thread-tag" : "apply-post-tag";
    Array.from(target.querySelectorAll(`[data-action="${action}"]`)).forEach(function (button) {
      const reactionRoot = marker.kind === "thread"
        ? (typeof button.closest === "function" ? button.closest("[data-thread-reactions-root]") : null)
        : (typeof button.closest === "function" ? button.closest(".post-card[data-post-id]") : null);
      if (!(button instanceof HTMLButtonElement)
        || button.getAttribute("data-tag") !== marker.tag
        || reactionButtonTargetId(button, marker.kind) !== marker.id
        || isQdbVoteMarkerForRoot(marker, reactionRoot)) {
        return;
      }

      button.disabled = true;
      setConfirmedReactionButton(button, button.getAttribute("data-applied-label") || "Applied");
    });
  }

  function hydrateRememberedReactions(root) {
    reactionMarkersForIdentity(currentReactionIdentityId()).forEach(function (marker) {
      hydrateQdbVoteMarker(marker, root);
      hydrateReactionMarker(marker, root);
    });
  }

  function parseResponseValue(text, key) {
    const prefix = `${key}=`;
    const line = String(text)
      .split("\n")
      .find((item) => item.startsWith(prefix));

    return line ? line.slice(prefix.length) : "";
  }

  function reactionOperationKey(kind, id, tag) {
    return `${kind}:${id}:${tag}`;
  }

  function beginPendingReaction(key) {
    if (pendingReactionOperations.has(key)) {
      return false;
    }

    pendingReactionOperations.add(key);
    return true;
  }

  function clearPendingReaction(key) {
    pendingReactionOperations.delete(key);
  }

  // A Like with a heart and count (partials/like_button.php) keeps its word in a hidden
  // label span; every other reaction button is its own label.
  function reactionLabelNode(button) {
    const label = typeof button.querySelector === "function" ? button.querySelector("[data-reaction-label]") : null;
    return label || button;
  }

  function captureButtonState(button) {
    return {
      disabled: button.disabled,
      textContent: reactionLabelNode(button).textContent,
      ariaPressed: button.getAttribute("aria-pressed"),
    };
  }

  function restoreButtonState(button, state) {
    button.disabled = state.disabled;
    reactionLabelNode(button).textContent = state.textContent;
    if (state.ariaPressed === null || state.ariaPressed === undefined) {
      if (typeof button.removeAttribute === "function") {
        button.removeAttribute("aria-pressed");
      }
    } else {
      button.setAttribute("aria-pressed", state.ariaPressed);
    }
  }

  function setPendingReactionButton(button, appliedLabel) {
    button.disabled = true;
    reactionLabelNode(button).textContent = appliedLabel;
    button.setAttribute("aria-pressed", "true");
  }

  function setConfirmedReactionButton(button, appliedLabel) {
    reactionLabelNode(button).textContent = appliedLabel;
    button.setAttribute("aria-pressed", "true");
  }

  function viewerSignalName() {
    try {
      return String(window.localStorage.getItem("forum_pki_username") || "").trim();
    } catch (error) {
      return "";
    }
  }

  // The signals line is server-rendered for every viewer; after the viewer's own saved,
  // counted reaction, add their name in place so the line matches what the next load shows.
  function appendSignalActor(signalsNode, tag, name) {
    if (!signalsNode || !name || typeof signalsNode.querySelector !== "function") {
      return;
    }
    const segment = signalsNode.querySelector(`[data-signal-tag="${tag}"]`);
    const names = segment ? segment.querySelector("[data-signal-names]") : null;
    const more = segment ? segment.querySelector("[data-signal-more]") : null;
    if (!segment || !names) {
      return;
    }
    const existing = String(names.textContent || "").split(",").map((part) => part.trim());
    if (existing.includes(name)) {
      return;
    }
    const count = parseInt(segment.getAttribute("data-signal-count") || "0", 10) || 0;
    if (count < 3) {
      names.appendChild(document.createTextNode((names.childNodes.length ? ", " : "") + name));
    } else if (more) {
      more.textContent = ` +${count - 2}`;
      more.hidden = false;
    }
    segment.setAttribute("data-signal-count", String(count + 1));
    showReactionCount(signalsNode, tag, count + 1, name);
    // A folded segment's names live on the card's Like button instead.
    if (segment.hasAttribute("data-signal-folded")) {
      return;
    }
    segment.hidden = false;
    signalsNode.hidden = false;
  }

  // The card's Like shows the same count the signals line keeps, and the names in its tooltip.
  function showReactionCount(signalsNode, tag, count, name) {
    const card = typeof signalsNode.closest === "function" ? signalsNode.closest(".post-card") : null;
    const button = card ? card.querySelector(`button.reaction-like[data-tag="${tag}"]`) : null;
    const countNode = button ? button.querySelector("[data-reaction-count]") : null;
    if (!countNode) {
      return;
    }
    countNode.textContent = String(count);
    countNode.hidden = false;
    const title = button.getAttribute("title") || "";
    button.setAttribute("title", title ? `${title}, ${name}` : `Liked by ${name}`);
  }

  function notifyReactionApplied() {
    if (typeof document.dispatchEvent !== "function" || typeof Event !== "function") {
      return;
    }
    document.dispatchEvent(new Event("forum:thread-reaction-applied"));
  }

  function threadScoreFormat(scoreNode) {
    if (!scoreNode || typeof scoreNode.getAttribute !== "function") {
      return "labeled";
    }

    return scoreNode.getAttribute("data-score-format") || "labeled";
  }

  function formatThreadScoreText(scoreNode, scoreTotal, voteCount) {
    const format = threadScoreFormat(scoreNode);
    if (format === "likes") {
      // The Prompts page's count: "1 like", "2 likes", nothing at zero.
      const likes = Math.max(0, Number(scoreTotal) || 0);
      return likes === 0 ? "" : `${likes} ${likes === 1 ? "like" : "likes"}`;
    }
    if (format === "bare-ratio" && voteCount !== undefined && voteCount !== "") {
      return `(${scoreTotal}/${voteCount})`;
    }
    if (format === "bare" || format === "bare-ratio") {
      return `(${scoreTotal})`;
    }
    return `Score: ${scoreTotal}`;
  }

  function threadScoreParts(scoreNode) {
    if (!scoreNode || typeof scoreNode.querySelector !== "function") {
      return null;
    }

    const scoreValueNode = scoreNode.querySelector('[data-role="thread-score-value"]');
    const voteCountNode = scoreNode.querySelector('[data-role="thread-vote-count"]');
    if (!scoreValueNode || !voteCountNode) {
      return null;
    }

    return { scoreValueNode, voteCountNode };
  }

  function setScoreSignClass(scoreValueNode, scoreTotal) {
    if (!scoreValueNode || !scoreValueNode.classList) {
      return;
    }

    scoreValueNode.classList.remove("quote-card-score-positive", "quote-card-score-negative");
    const numericScore = Number(scoreTotal);
    if (numericScore > 0) {
      scoreValueNode.classList.add("quote-card-score-positive");
    } else if (numericScore < 0) {
      scoreValueNode.classList.add("quote-card-score-negative");
    }
  }

  function parsedThreadScore(scoreNode) {
    if (!scoreNode) {
      return null;
    }

    const format = threadScoreFormat(scoreNode);
    if (format === "likes") {
      const text = String(scoreNode.textContent || "").trim();
      const likes = text.match(/^(\d+) likes?$/);
      return text === "" ? 0 : (likes ? Number(likes[1]) : null);
    }
    const pattern = format === "bare-ratio"
      ? /^\((-?\d+)\/\d+\)$/
      : format === "bare"
        ? /^\((-?\d+)\)$/
        : /^Score:\s*(-?\d+)$/;
    const match = String(scoreNode.textContent || "").match(pattern);
    return match ? Number(match[1]) : null;
  }

  function setThreadScore(scoreNode, scoreTotal, voteCount) {
    if (scoreNode && scoreTotal !== "") {
      const parts = threadScoreParts(scoreNode);
      if (parts) {
        parts.scoreValueNode.textContent = String(scoreTotal);
        if (voteCount !== undefined && voteCount !== "") {
          parts.voteCountNode.textContent = String(voteCount);
        }
        setScoreSignClass(parts.scoreValueNode, scoreTotal);
        return;
      }
      scoreNode.textContent = formatThreadScoreText(scoreNode, scoreTotal, voteCount);
    }
  }

  function setOptimisticThreadReactionState(button, scoreNode, tag, appliedLabel, previousState) {
    setPendingReactionButton(button, appliedLabel);

    if (tag !== "like" || previousState.button.ariaPressed === "true") {
      return;
    }

    const score = parsedThreadScore(scoreNode);
    if (score !== null && scoreNode) {
      scoreNode.textContent = formatThreadScoreText(scoreNode, score + 1);
    }
  }

  function captureThreadReactionState(button, scoreNode) {
    const parts = threadScoreParts(scoreNode);
    return {
      button: captureButtonState(button),
      scoreText: scoreNode ? scoreNode.textContent : null,
      scoreValueText: parts ? parts.scoreValueNode.textContent : null,
      voteCountText: parts ? parts.voteCountNode.textContent : null,
    };
  }

  function restoreThreadReactionState(button, scoreNode, state) {
    restoreButtonState(button, state.button);
    if (scoreNode && state.scoreText !== null) {
      const parts = threadScoreParts(scoreNode);
      if (parts && state.scoreValueText !== null && state.voteCountText !== null) {
        parts.scoreValueNode.textContent = state.scoreValueText;
        parts.voteCountNode.textContent = state.voteCountText;
        setScoreSignClass(parts.scoreValueNode, state.scoreValueText);
        return;
      }
      scoreNode.textContent = state.scoreText;
    }
  }

  function capturePostReactionState(root, button) {
    return {
      button: captureButtonState(button),
      hidden: root.hidden,
    };
  }

  function setOptimisticPostReactionState(button, appliedLabel) {
    setPendingReactionButton(button, appliedLabel);
  }

  function restorePostReactionState(root, button, state) {
    restoreButtonState(button, state.button);
    root.hidden = state.hidden;
  }

  // Unified reaction record bytes; must match ReactionRecordParser::build() exactly.
  function reactionRecord(kind, recordId, created, target, tag, author, actionAt) {
    return `Record-ID: ${recordId}\nCreated-At: ${created}\nTarget-Kind: ${kind}\nTarget-ID: ${target}\nOperation: add\nTags: ${tag}\nAuthor-Identity-ID: ${author}\n`
      + (actionAt ? `Action-At: ${actionAt}\n` : "") + "\n";
  }

  async function signedReactionFields(kind, target, tag) {
    const storage = reactionStorage();
    if (!storage || !storage.getItem("forum_pki_private_key")) return {};
    const signing = window.ForumBrowserSigning;
    if (!signing || typeof signing.signCanonicalRecord !== "function") {
      throw new Error("Signing tools unavailable. Please retry.");
    }
    const author = currentReactionIdentityId();
    if (!/^openpgp:[a-f0-9]{40}$/.test(author)) throw new Error("Signing identity unavailable. Please retry.");
    const random = new Uint8Array(16);
    window.crypto.getRandomValues(random);
    const suffix = Array.from(random, byte => byte.toString(16).padStart(2, "0")).join("");
    const prefix = kind === "thread" ? "thread-label" : "post-reaction";
    const now = new Date().toISOString();
    const created = now.replace(/\.\d{3}Z$/, "Z");
    // A post mark keeps its millisecond so two taps in one second keep their order (PostResolution).
    const record = reactionRecord(kind, `${prefix}-${suffix}`, created, target, tag, author, kind === "post" ? now : null);
    return { canonical_record: record, detached_signature: await signing.signCanonicalRecord(record) };
  }

  // A slow request keeps going in the background; the Outbox takes over only after this.
  const reactionFetchTimeoutMs = 60000;
  // With no answer by then, the status line turns to the quiet "Sending…" (the tap never waits).
  const reactionQuietAfterMs = 2000;
  const outboxRetryDelaysMs = [15000, 30000, 60000, 120000, 300000];
  let outboxRetryTimer = null;
  let outboxRetryAttempt = 0;

  function retryableReactionError(message, technicalDetails) {
    const error = new Error(message);
    error.retryable = true;
    error.technicalDetails = technicalDetails || "";
    return error;
  }

  function outboxAvailable() {
    return typeof window !== "undefined" && window.forumOutbox && window.forumOutboxStorage
      && typeof window.forumOutboxStorage.save === "function";
  }

  function outboxPayload(kind, target, tag) {
    return kind === "thread"
      ? { kind: "thread_tag", threadId: target, tag }
      : { kind: "post_tag", postId: target, tag };
  }

  function samePendingReaction(item, payload) {
    const other = item && item.payload ? item.payload : {};
    return item && item.action === "reaction" && !item.intent
      && ["accepted", "cancelled"].indexOf(item.state) === -1
      && other.kind === payload.kind && other.tag === payload.tag
      && (other.threadId || "") === (payload.threadId || "") && (other.postId || "") === (payload.postId || "");
  }

  function reactionSummary(kind, target, tag) {
    const label = tag ? tag.charAt(0).toUpperCase() + tag.slice(1) : "Reaction";
    let title = "";
    try {
      title = kind === "thread"
        ? String((document.querySelector("h1") || {}).textContent || "").trim()
        : "";
    } catch (ignored) { /* Summary text is only a convenience. */ }
    return `${label} ${title || `${kind} ${target}`}`.slice(0, 160);
  }

  // Saved before identity setup or any request, so a reaction is never lost to a failed load.
  async function enqueueReaction(kind, target, tag) {
    if (!outboxAvailable()) return null;
    try {
      const payload = outboxPayload(kind, target, tag);
      const existing = (await window.forumOutboxStorage.list()).find((item) => samePendingReaction(item, payload));
      const now = new Date().toISOString();
      const item = window.forumOutbox.createItem(Object.assign({}, existing || {
        id: window.forumOutbox.createIntentId("reaction"),
        action: "reaction",
        createdAt: now,
        target: { kind, id: target },
        summary: reactionSummary(kind, target, tag),
        payload,
        actionAt: now,
      }, { state: "sending", updatedAt: now, outcome: null }));
      await window.forumOutboxStorage.save(item);
      return item;
    } catch (error) {
      return null;
    }
  }

  function reactionFailureState(error) {
    if (error && error.retryable) return "waiting_for_connection";
    const sender = window.forumOutboxSender;
    return sender && typeof sender.failureState === "function" ? sender.failureState(error) : "rejected";
  }

  // Removed only once the server confirmed the reaction; otherwise kept with what went wrong.
  async function settleReaction(item, error) {
    if (!item || !outboxAvailable()) return;
    try {
      if (!error) {
        await window.forumOutboxStorage.remove(item.id);
        return;
      }
      const message = error instanceof Error ? error.message : String(error || "Unable to apply tag.");
      const details = error && typeof error.technicalDetails === "string" ? error.technicalDetails : "";
      await window.forumOutboxStorage.save(window.forumOutbox.transition(item, reactionFailureState(error), details ? { message, details } : { message }));
      if (error.retryable) scheduleOutboxRetry();
    } catch (ignored) { /* The Outbox page still shows the item as sending and recovers it later. */ }
  }

  function processOutbox() {
    const sender = window.forumOutboxSender;
    if (!sender || typeof sender.processQueuedOutbox !== "function") return Promise.resolve([]);
    return sender.processQueuedOutbox().catch(() => []);
  }

  function scheduleOutboxRetry() {
    if (outboxRetryTimer || typeof setTimeout !== "function") return;
    const delay = outboxRetryDelaysMs[Math.min(outboxRetryAttempt, outboxRetryDelaysMs.length - 1)];
    outboxRetryAttempt += 1;
    outboxRetryTimer = setTimeout(async () => {
      outboxRetryTimer = null;
      const results = await processOutbox();
      await settleOutboxNotices(results);
      if (results.some((item) => item && item.state === "waiting_for_connection")) {
        scheduleOutboxRetry();
      } else {
        outboxRetryAttempt = 0;
      }
    }, delay);
  }

  // Used by the Outbox sender to resend a saved reaction with this page's signing path.
  async function submitSavedReaction(kind, target, tag) {
    await ensureReactionIdentity(null, null, null);
    const result = await submitReaction(kind, target, tag);
    if (!result.text.includes("status=ok")) {
      throw refusalError(result.text, `resend ${kind} tag`);
    }
    return {
      threadId: parseResponseValue(result.text, "thread_id"),
      postId: parseResponseValue(result.text, "post_id"),
      commitSha: parseResponseValue(result.text, "commit_sha"),
      viewerIsApproved: parseResponseValue(result.text, "viewer_is_approved") === "yes",
    };
  }

  // The server writes one record at a time, so the page sends one reaction at a time, in
  // click order: a second click waits here instead of waiting on the server's write lock.
  let reactionSendChain = Promise.resolve();
  function submitReaction(kind, target, tag) {
    const run = reactionSendChain.then(() => submitReactionNow(kind, target, tag));
    reactionSendChain = run.catch(() => {});
    return run;
  }

  // Record times have whole seconds, and a post's latest state mark wins, so two marks
  // on one target in the same second would tie. The next one waits for a new second.
  const lastReactionSecond = new Map();
  async function waitForNewSecond(key) {
    const last = lastReactionSecond.get(key);
    if (last === undefined || typeof setTimeout !== "function") return;
    const wait = (last + 1) * 1000 - Date.now();
    if (wait > 0) await new Promise((done) => setTimeout(done, wait + 5));
  }

  async function submitReactionNow(kind, target, tag) {
    const targetKey = `${kind}:${target}`;
    await waitForNewSecond(targetKey);
    try {
      return await sendReactionNow(kind, target, tag);
    } finally {
      lastReactionSecond.set(targetKey, Math.floor(Date.now() / 1000));
    }
  }

  async function sendReactionNow(kind, target, tag) {
    const fields = { [kind === "thread" ? "thread_id" : "post_id"]: target, tag,
      ...await signedReactionFields(kind, target, tag) };
    const send = async () => {
      const controller = typeof AbortController === "function" ? new AbortController() : null;
      const timer = controller ? setTimeout(() => controller.abort(), reactionFetchTimeoutMs) : null;
      let response;
      let text;
      try {
        response = await fetch(kind === "thread" ? "/api/apply_thread_tag" : "/api/apply_post_tag", {
          method: "POST", credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: new URLSearchParams(fields).toString(),
          signal: controller ? controller.signal : undefined,
        });
        text = await response.text();
      } catch (error) {
        // Safari reports every network-level failure as "Load failed"; say what happened instead.
        throw retryableReactionError(window.ForumFailureDetails.network(error, true),
          error && error.message ? `${error.name || "Error"}: ${error.message}` : "");
      } finally {
        if (timer) clearTimeout(timer);
      }
      if (response.status === 503 || response.status === 502 || response.status === 504) {
        throw retryableReactionError("The server is busy.", `HTTP ${response.status}`);
      }
      return { text, serverTiming: parseServerTimingHeader(
        response.headers && typeof response.headers.get === "function" ? response.headers.get("Server-Timing") : "") };
    };
    let result = await send();
    let prepared = null;
    try { prepared = JSON.parse(result.text); } catch (error) { /* Legacy text response. */ }
    if (prepared && prepared.error_code === "clock_skew" && fields.canonical_record) {
      // Never sign a server response that silently changes the requested action.
      const lines = fields.canonical_record.split("\n");
      const replacement = String(prepared.canonical_record || "").split("\n");
      if (lines.slice(2).join("\n") !== replacement.slice(2).join("\n")
          || !replacement[0].startsWith(`Record-ID: ${kind === "thread" ? "thread-label" : "post-reaction"}-`)
          || !/^Created-At: \d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(replacement[1])
          || !prepared.prepare_token) throw new Error("Prepared reaction does not match your action.");
      fields.canonical_record = prepared.canonical_record;
      fields.detached_signature = await window.ForumBrowserSigning.signCanonicalRecord(fields.canonical_record);
      fields.prepare_token = prepared.prepare_token;
      result = await send();
    }
    return result;
  }

  async function applyThreadTag(threadId, tag) { return submitReaction("thread", threadId, tag); }
  async function applyPostTag(postId, tag) { return submitReaction("post", postId, tag); }

  async function ensureReactionIdentity(root, feedbackNode, timing) {
    let helper = window.__forumBrowserIdentity;
    const readiness = function () {
      return helper && (helper.ensureActionIdentity || helper.ensureReadyIdentity);
    };
    const notReady = typeof readiness() !== "function";
    let loaderFailure = null;
    if (notReady && window.ForumLazyComposeSigning && typeof window.ForumLazyComposeSigning.load === "function") {
      setFeedback(feedbackNode, "Loading identity tools...", "ok");
      try {
        await window.ForumLazyComposeSigning.load();
      } catch (error) {
        loaderFailure = error;
      }
      helper = window.__forumBrowserIdentity;
    }

    if (typeof readiness() !== "function") {
      if (loaderFailure instanceof Error) {
        const failure = new Error("Couldn't load identity tools. Reload the page and try again. If this keeps happening, contact the site operator.");
        failure.technicalDetails = loaderFailure.technicalDetails || loaderFailure.message;
        failure.accountCreationFailure = true;
        throw failure;
      }

      if (notReady) {
        const failure = new Error("This page's identity tools did not start. Reload the page and try again. If this keeps happening, contact the site operator.");
        failure.technicalDetails = "The browser identity helper and its lazy loader were unavailable when the reaction was selected.";
        throw failure;
      }

      throw new Error("Identity setup is unavailable. Reload the page and try again.");
    }

    markActionTiming(timing, "forum_identity_start");
    const readinessState = typeof helper.storedVoteIdentityReadinessState === "function"
      ? helper.storedVoteIdentityReadinessState()
      : "";
    const registered = typeof helper.isRegisteredIdentity === "function" && helper.isRegisteredIdentity();
    if (readinessState !== "ready") {
      setFeedback(feedbackNode, registered ? "Preparing identity..." : "Creating your account…", "ok");
    }
    try {
      await readiness().call(helper, root, feedbackNode, {
        verifyPublishedIdentity: readinessState === "failed",
        timing: timing,
      });
    } catch (error) {
      if (typeof helper.accountCreationFailure === "function") throw helper.accountCreationFailure(error);
      throw error;
    }
    markActionTiming(timing, "forum_identity_ready");
  }

  // A refused reaction: the server's plain sentence for the status line, and its stable code
  // and original words for Details (CONTRIBUTING.md "Error messages and diagnostics").
  function refusalError(text, step) {
    const error = new Error(parseResponseValue(text, "error") || "Unable to apply tag.");
    error.refusalCode = parseResponseValue(text, "error_code");
    error.technicalDetails = [
      `step: ${step}`,
      parseResponseValue(text, "error_code") ? `error_code: ${parseResponseValue(text, "error_code")}` : "",
      parseResponseValue(text, "error_detail") ? `server_error: ${parseResponseValue(text, "error_detail")}` : "",
    ].filter(Boolean).join("\n");
    return error;
  }

  function feedbackFromError(error, fallbackMessage) {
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

  function postReactionMessage(appliedLabel, wroteRecord, appliedMessage) {
    const label = String(appliedLabel || "Applied").trim() || "Applied";
    const lowerLabel = label.toLowerCase();
    if (wroteRecord) {
      return appliedMessageText(appliedMessage, label);
    }
    return `Already ${lowerLabel}.`;
  }

  // A button may set data-applied-message (e.g. Forte's "Like added") to word
  // the status line differently from the applied button label.
  function appliedMessageText(appliedMessage, appliedLabel) {
    const message = String(appliedMessage || "").trim();
    return `${message || appliedLabel}.`;
  }

  function bindThreadReactions(root) {
    if (boundThreadRoots.has(root)) {
      return;
    }
    boundThreadRoots.add(root);
    const threadId = root.getAttribute("data-thread-id") || "";
    const scoreNode = root.querySelector('[data-role="thread-score"]');
    const feedbackTarget = reactionFeedbackTarget(root, "thread-reaction-feedback");
    const feedbackNode = feedbackTarget.node;

    root.addEventListener("click", async (event) => {
      const button = event.target instanceof Element
        ? event.target.closest('[data-action="apply-thread-tag"]')
        : null;
      if (!button || !(button instanceof HTMLButtonElement)) {
        return;
      }

      event.preventDefault();
      if (button.disabled || threadId === "") {
        return;
      }

      const tag = button.getAttribute("data-tag") || "";
      const appliedLabel = button.getAttribute("data-applied-label") || "Applied";
      const operationKey = reactionOperationKey("thread", threadId, tag);
      const noticeText = outboxNoticeLabel();
      const timing = startActionTiming("apply_thread_tag");
      if (!beginPendingReaction(operationKey)) {
        completeActionTiming(timing, "ignored_pending");
        return;
      }

      clearQdbFeedback(feedbackNode, feedbackTarget.isSharedQdbStatus);

      const previousState = captureThreadReactionState(button, scoreNode);

      button.disabled = true;

      let outboxItem = null;
      let releaseInFlight = () => {};
      let quiet = { stop() {} };
      try {
        outboxItem = outboxAvailable() ? await enqueueReaction("thread", threadId, tag) : null;
        releaseInFlight = await holdInFlight(outboxItem);
        await ensureReactionIdentity(root, feedbackNode, timing);
        setOptimisticThreadReactionState(button, scoreNode, tag, appliedLabel, previousState);
        setFeedback(feedbackNode, "Saving tag...", "ok");
        markFirstFeedback(timing);
        markActionTiming(timing, "forum_fetch_start");
        quiet = quietAfterWait(feedbackNode, outboxItem);
        const result = await applyThreadTag(threadId, tag);
        quiet.stop();
        markActionTiming(timing, "forum_response_received");
        const text = result.text;
        timing.serverTiming = result.serverTiming;
        if (!text.includes("status=ok")) {
          throw refusalError(text, "apply thread tag");
        }
        if (outboxItem) await settleReaction(outboxItem, null);

        const scoreTotal = parseResponseValue(text, "score_total");
        const voteCount = parseResponseValue(text, "vote_count");
        const wroteRecord = parseResponseValue(text, "wrote_record") === "yes";
        const viewerIdentityId = reactionIdentityId(parseResponseValue(text, "viewer_identity_id")) || currentReactionIdentityId();

        setThreadScore(scoreNode, scoreTotal, voteCount);

        setConfirmedReactionButton(button, appliedLabel);
        if (wroteRecord && tag === "like" && parseResponseValue(text, "viewer_is_approved") === "yes") {
          appendSignalActor(root.querySelector('[data-role="post-signals"][data-signal-scope="thread"]'), "like", viewerSignalName());
        }
        const marker = reactionMarker("thread", threadId, tag);
        if (marker) {
          rememberReactionMarker(marker.kind, marker.id, marker.tag, viewerIdentityId);
          hydrateQdbVoteMarker(marker);
          hydrateReactionMarker(marker);
        }
        notifyReactionApplied();

        markActionTiming(timing, "forum_reconcile_complete");
        completeActionTiming(timing, "ok");
        if (feedbackTarget.isSharedQdbStatus) {
          // The applied button label already confirms the vote.
          clearQdbFeedback(feedbackNode, true);
          return;
        }

        const confirmationMessage = wroteRecord
          ? appliedMessageText(button.getAttribute("data-applied-message"), appliedLabel)
          : `Already ${appliedLabel.toLowerCase()}.`;
        setFeedback(feedbackNode, confirmationMessage, "ok");
      } catch (error) {
        quiet.stop();
        if (outboxItem) await settleReaction(outboxItem, error);
        const queued = Boolean(outboxItem && error && error.retryable);
        if (queued) {
          // Still saved and retried from the Outbox, so the button keeps showing it as applied.
          setConfirmedReactionButton(button, appliedLabel);
        } else {
          restoreThreadReactionState(button, scoreNode, previousState);
        }
        timing.errorKind = error instanceof Error && error.name ? error.name : "error";
        const feedback = feedbackFromError(error, "Unable to apply tag.");
        if (queued) {
          setFeedback(feedbackNode, pendingSendText, "pending", { technicalDetails: pendingSendDetails(feedback) });
        } else {
          setFeedback(feedbackNode, feedback.message, "error", { technicalDetails: feedback.technicalDetails });
        }
        if (queued) {
          addOutboxNotice(feedbackNode, outboxItem.id, noticeText, function (accepted, item) {
            if (!accepted) {
              restoreThreadReactionState(button, scoreNode, previousState);
              setFeedback(feedbackNode, outboxRefusal(item), "error", { technicalDetails: (item && item.outcome && item.outcome.details) || "" });
              return;
            }
            setFeedback(feedbackNode, appliedMessageText(button.getAttribute("data-applied-message"), appliedLabel), "ok");
            notifyReactionApplied();
          });
        }
        if (error && error.accountCreationFailure) {
          offerReactionRetry(feedbackNode, button);
        }
        completeActionTiming(timing, "error");
      } finally {
        quiet.stop();
        releaseInFlight();
        clearPendingReaction(operationKey);
      }
    });
  }

  // Show a reply's new state: "open" clears it. State buttons swap so an open reply
  // offers the states and a marked one offers open; the fold follows data-resolution.
  // Button words come from the page (tagset labels); this never rewrites them.
  function isStateButton(button) {
    return button.getAttribute("data-state-tag") === "1";
  }

  function applyPostResolution(root, tag) {
    const state = tag === "open" ? "" : tag;
    if (state === "") {
      root.removeAttribute("data-resolution");
    } else {
      root.setAttribute("data-resolution", state);
    }
    // Mirrors ForumRewrite\Support\PostStateView.
    const folds = state === "resolved" || state === "closed";
    const words = state === "claimed"
      ? (viewerSignalName() ? `claimed by ${viewerSignalName()}` : "claimed by you")
      : state;
    Array.from(root.querySelectorAll("[data-state-tag]")).forEach(function (stateButton) {
      const buttonTag = stateButton.getAttribute("data-tag");
      stateButton.hidden = state === "" ? buttonTag === "open" : (folds ? buttonTag !== "open" : buttonTag === state);
    });
    const fold = root.querySelector('[data-role="post-resolution"]');
    if (fold) {
      fold.open = !folds;
    }
    Array.from(root.querySelectorAll('[data-role="post-resolution-label"]')).forEach(function (label) {
      if (folds) {
        label.textContent = words;
      }
    });
    Array.from(root.querySelectorAll('[data-role="post-state-label"]')).forEach(function (label) {
      label.textContent = words;
      label.hidden = words === "";
    });
    if (typeof root.dispatchEvent === "function" && typeof CustomEvent === "function") {
      root.dispatchEvent(new CustomEvent("forum:post-resolution", { bubbles: true, detail: { state: state } }));
    }
  }

  // An approved mark changes the reply's state label, which is the feedback; the box stays for
  // unapproved members, whose mark changes nothing they can see.
  function stateMarkMessage(tag, approved) {
    return approved ? "" : "Saved. Only approved members' marks change a reply's state.";
  }

  function outboxRefusal(item) {
    return (item && item.outcome && item.outcome.message) || "Unable to apply tag.";
  }

  function bindPostReactions(root) {
    if (boundPostRoots.has(root)) {
      return;
    }
    boundPostRoots.add(root);
    const postId = root.getAttribute("data-post-id") || "";
    const feedbackTarget = reactionFeedbackTarget(root, "post-reaction-feedback");
    const feedbackNode = feedbackTarget.node;

    root.addEventListener("click", async (event) => {
      const button = event.target instanceof Element
        ? event.target.closest('[data-action="apply-post-tag"]')
        : null;
      if (!button || !(button instanceof HTMLButtonElement)) {
        return;
      }

      event.preventDefault();
      if (button.disabled || postId === "") {
        return;
      }

      const tag = button.getAttribute("data-tag") || "";
      const appliedLabel = button.getAttribute("data-applied-label") || "Applied";
      const operationKey = reactionOperationKey("post", postId, tag);
      const noticeText = outboxNoticeLabel();
      const timing = startActionTiming("apply_post_tag");
      if (!beginPendingReaction(operationKey)) {
        completeActionTiming(timing, "ignored_pending");
        return;
      }

      clearQdbFeedback(feedbackNode, feedbackTarget.isSharedQdbStatus);

      const previousState = capturePostReactionState(root, button);

      button.disabled = true;

      let outboxItem = null;
      let releaseInFlight = () => {};
      let quiet = { stop() {} };
      try {
        outboxItem = outboxAvailable() ? await enqueueReaction("post", postId, tag) : null;
        releaseInFlight = await holdInFlight(outboxItem);
        await ensureReactionIdentity(root, feedbackNode, timing);
        setOptimisticPostReactionState(button, appliedLabel);
        setFeedback(feedbackNode, "Saving tag...", "ok");
        markFirstFeedback(timing);
        markActionTiming(timing, "forum_fetch_start");
        quiet = quietAfterWait(feedbackNode, outboxItem);
        const result = await applyPostTag(postId, tag);
        quiet.stop();
        markActionTiming(timing, "forum_response_received");
        const text = result.text;
        timing.serverTiming = result.serverTiming;
        if (!text.includes("status=ok")) {
          throw refusalError(text, "apply post tag");
        }
        if (outboxItem) await settleReaction(outboxItem, null);

        const wroteRecord = parseResponseValue(text, "wrote_record") === "yes";
        const isHidden = parseResponseValue(text, "is_hidden") === "yes";
        const viewerIdentityId = reactionIdentityId(parseResponseValue(text, "viewer_identity_id")) || currentReactionIdentityId();

        if (isStateButton(button)) {
          // A state (resolved/closed/open) can change again, so the button is not kept as applied.
          restorePostReactionState(root, button, previousState);
          const approved = parseResponseValue(text, "viewer_is_approved") === "yes";
          if (approved) {
            applyPostResolution(root, tag);
          }
          setFeedback(feedbackNode, stateMarkMessage(tag, approved), "ok");
          notifyReactionApplied();
          markActionTiming(timing, "forum_reconcile_complete");
          completeActionTiming(timing, "ok");
          return;
        }

        setConfirmedReactionButton(button, appliedLabel);
        if (wroteRecord && (tag === "like" || tag === "flag") && parseResponseValue(text, "viewer_is_approved") === "yes") {
          appendSignalActor(root.querySelector('[data-role="post-signals"]'), tag, viewerSignalName());
        }
        const marker = reactionMarker("post", postId, tag);
        if (marker) {
          rememberReactionMarker(marker.kind, marker.id, marker.tag, viewerIdentityId);
          hydrateReactionMarker(marker);
        }
        notifyReactionApplied();

        if (isHidden) {
          root.hidden = true;
          markActionTiming(timing, "forum_reconcile_complete");
          completeActionTiming(timing, "ok");
          return;
        }

        setFeedback(feedbackNode, postReactionMessage(appliedLabel, wroteRecord, button.getAttribute("data-applied-message")), "ok");
        markActionTiming(timing, "forum_reconcile_complete");
        completeActionTiming(timing, "ok");
      } catch (error) {
        quiet.stop();
        if (outboxItem) await settleReaction(outboxItem, error);
        const queued = Boolean(outboxItem && error && error.retryable);
        if (queued && !isStateButton(button)) {
          // Still saved and retried from the Outbox, so the button keeps showing it as applied.
          setConfirmedReactionButton(button, appliedLabel);
        } else {
          restorePostReactionState(root, button, previousState);
        }
        timing.errorKind = error instanceof Error && error.name ? error.name : "error";
        const feedback = feedbackFromError(error, "Unable to apply tag.");
        if (queued) {
          setFeedback(feedbackNode, pendingSendText, "pending", { technicalDetails: pendingSendDetails(feedback) });
        } else {
          setFeedback(feedbackNode, feedback.message, "error", { technicalDetails: feedback.technicalDetails });
        }
        if (queued) {
          addOutboxNotice(feedbackNode, outboxItem.id, noticeText, function (accepted, item) {
            if (!accepted) {
              if (!isStateButton(button)) restorePostReactionState(root, button, previousState);
              setFeedback(feedbackNode, outboxRefusal(item), "error", { technicalDetails: (item && item.outcome && item.outcome.details) || "" });
              return;
            }
            const result = item && item.outcome && typeof item.outcome.viewerIsApproved === "boolean" ? item.outcome : null;
            if (!isStateButton(button)) {
              setFeedback(feedbackNode, postReactionMessage(appliedLabel, true, button.getAttribute("data-applied-message")), "ok");
            } else if (result) {
              if (result.viewerIsApproved) applyPostResolution(root, tag);
              setFeedback(feedbackNode, stateMarkMessage(tag, result.viewerIsApproved), "ok");
            } else {
              setFeedback(feedbackNode, "Sent from your Outbox. Reload to see the change.", "ok");
            }
            notifyReactionApplied();
          });
        }
        if (error && error.accountCreationFailure) {
          offerReactionRetry(feedbackNode, button);
        }
        completeActionTiming(timing, "error");
      } finally {
        quiet.stop();
        releaseInFlight();
        clearPendingReaction(operationKey);
      }
    });
  }

  function matchingRoots(root, selector) {
    const roots = typeof root.querySelectorAll === "function"
      ? Array.from(root.querySelectorAll(selector))
      : typeof root.querySelector === "function"
        ? [root.querySelector(selector)].filter(Boolean)
        : [];
    if (typeof root.matches === "function" && root.matches(selector)) {
      roots.unshift(root);
    }

    return roots;
  }

  function bindWithin(root) {
    const threadRoots = matchingRoots(root, "[data-thread-reactions-root]");
    threadRoots.forEach((root) => {
      bindThreadReactions(root);
    });

    const postRoots = matchingRoots(root, ".post-card[data-post-id]");
    postRoots.forEach((postRoot) => {
      bindPostReactions(postRoot);
    });
  }

  if (typeof window !== "undefined") {
    window.ForumThreadReactions = { bindWithin: bindWithin, hydrateRememberedReactions: hydrateRememberedReactions, reactionRecord: reactionRecord, submitSavedReaction: submitSavedReaction };
    if (typeof window.addEventListener === "function") window.addEventListener("online", () => { processOutbox().then(settleOutboxNotices); });
  }

  document.addEventListener("DOMContentLoaded", function () {
    hydrateRememberedReactions(document);
    bindWithin(document);
    // Reactions left in the Outbox by an earlier failed load are sent once this page is up.
    processOutbox().then((results) => {
      if (results.some((item) => item && item.state === "waiting_for_connection")) scheduleOutboxRetry();
    });
  });
})();
