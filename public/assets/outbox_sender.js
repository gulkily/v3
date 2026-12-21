(function () {
  "use strict";

  function responseValue(text, name) {
    var match = String(text || "").match(new RegExp("^" + name + "=(.*)$", "m"));
    return match ? match[1].trim() : "";
  }

  function isOffline(error) {
    var message = String(error && error.message ? error.message : error || "").toLowerCase();
    return Boolean(error && error.retryable)
      || (typeof navigator !== "undefined" && navigator.onLine === false)
      || message.indexOf("failed to fetch") !== -1
      || message.indexOf("networkerror") !== -1
      || message.indexOf("load failed") !== -1
      || message.indexOf("network connection was lost") !== -1;
  }

  // A reaction refusal carries the server's stable code; decide by it, not by its wording.
  var refusalStates = { signature: "needs_attention", operator_only: "needs_attention", wrong_target: "conflicted", not_a_quote: "conflicted" };

  function failureState(error) {
    if (error && error.refusalCode) return refusalStates[error.refusalCode] || "rejected";
    var message = String(error && error.message ? error.message : error || "Unable to send this Outbox item.");
    var lower = message.toLowerCase();
    if (isOffline(error)) return "waiting_for_connection";
    if (lower.indexOf("not found") !== -1 || lower.indexOf("target") !== -1 || lower.indexOf("parent") !== -1) return "conflicted";
    if (lower.indexOf("identity") !== -1 || lower.indexOf("browser key") !== -1 || lower.indexOf("signature") !== -1) return "needs_attention";
    return "rejected";
  }

  function outcome(message, extra) {
    return Object.assign({ message: message }, extra || {});
  }

  function samePreparedDelivery(item) {
    return item.delivery && item.delivery.fields && item.delivery.prepared
      ? item.delivery
      : null;
  }

  function prepareDelivery(item) {
    if (!window.ForumBrowserSigning || typeof window.ForumBrowserSigning.prepareOutboxPost !== "function") {
      return Promise.reject(new Error("Signing tools are unavailable. Reload while online and try again."));
    }
    return window.ForumBrowserSigning.prepareOutboxPost(item.action, item.payload).then(function (result) {
      if (!result || !result.ok) throw new Error(result && result.error ? result.error : "Unable to prepare this Outbox post.");
      return { fields: result.fields, prepared: result.prepared };
    });
  }

  function finalizeDelivery(delivery) {
    if (!window.ForumBrowserSigning || typeof window.ForumBrowserSigning.finalizeOutboxPost !== "function") {
      return Promise.reject(new Error("Signing tools are unavailable. Reload while online and try again."));
    }
    return window.ForumBrowserSigning.finalizeOutboxPost(delivery.fields, delivery.prepared).then(function (result) {
      if (!result || !result.ok) throw new Error(result && result.error ? result.error : "Unable to finish this signed post.");
      return result;
    });
  }

  function confirmPreparedDelivery(delivery) {
    var postId = delivery && delivery.prepared && delivery.prepared.postId;
    if (!postId || typeof fetch !== "function") return Promise.resolve(false);
    return fetch("/api/get_post?post_id=" + encodeURIComponent(postId), { credentials: "same-origin" })
      .then(function (response) { return response.ok; })
      .catch(function () { return false; });
  }

  // A reaction signed while offline needs its signing key registered before the server can check it.
  // A first action carries its public key, so it registers the key that signed it even if this
  // browser's key has changed since; otherwise the current key is the signer.
  function registerSigningKey(intent) {
    var identity = window.__forumBrowserIdentity;
    var currentId = identity && typeof identity.currentAuthorIdentityId === "function" ? identity.currentAuthorIdentityId() : "";
    if (intent.publicKey && intent.authorIdentityId !== currentId) {
      return fetch("/api/link_identity", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: new URLSearchParams({ public_key: intent.publicKey }).toString()
      }).then(function (response) {
        return response.text();
      }).then(function (text) {
        var error = responseValue(text, "error");
        if (responseValue(text, "status") !== "ok" && error !== "Identity already exists for this fingerprint.") {
          throw new Error(error || "Unable to register the key that signed this reaction.");
        }
      });
    }
    var signing = window.ForumBrowserSigning;
    return signing && typeof signing.ensureActionIdentity === "function"
      ? signing.ensureActionIdentity(null, null)
      : Promise.resolve();
  }

  function sendReaction(item) {
    if (item.intent && item.intent.canonicalRecord && item.intent.detachedSignature) {
      return registerSigningKey(item.intent).then(function () {
        return fetch("/api/apply_signed_reaction", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: new URLSearchParams({
            canonical_record: item.intent.canonicalRecord,
            detached_signature: item.intent.detachedSignature
          }).toString()
        });
      }).then(function (response) {
        return response.text();
      }).then(function (text) {
        if (responseValue(text, "status") !== "ok") throw new Error(responseValue(text, "error") || "Unable to apply this signed reaction.");
        return {
          threadId: responseValue(text, "thread_id"),
          postId: responseValue(text, "post_id"),
          commitSha: responseValue(text, "commit_sha"),
          actionAt: responseValue(text, "action_at"),
          integrationAt: responseValue(text, "integration_at")
        };
      });
    }
    var payload = item.payload || {};
    var reactions = window.ForumThreadReactions;
    if (reactions && typeof reactions.submitSavedReaction === "function") {
      if (payload.kind === "thread_tag" && payload.threadId && payload.tag) return reactions.submitSavedReaction("thread", payload.threadId, payload.tag);
      if (payload.kind === "post_tag" && payload.postId && payload.tag) return reactions.submitSavedReaction("post", payload.postId, payload.tag);
    }
    if (payload.kind === "post_tag" && payload.postId && payload.tag) {
      // Only pages with reaction buttons can sign this; leave it waiting for the next one.
      var later = new Error("Waiting to be sent from a page with reactions.");
      later.retryable = true;
      return Promise.reject(later);
    }
    if (!window.ForumBrowserSigning || typeof window.ForumBrowserSigning.ensureActionIdentity !== "function") {
      return Promise.reject(new Error("Signing tools are unavailable. Reload while online and try again."));
    }
    if (payload.kind !== "thread_tag" || !payload.threadId || !payload.tag) {
      return Promise.reject(new Error("This reaction is incomplete and cannot be sent."));
    }
    return window.ForumBrowserSigning.ensureActionIdentity(null, null).then(function () {
      return fetch("/api/apply_thread_tag", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: new URLSearchParams({ thread_id: payload.threadId, tag: payload.tag }).toString()
      });
    }).then(function (response) {
      return response.text();
    }).then(function (text) {
      if (responseValue(text, "status") !== "ok") throw new Error(responseValue(text, "error") || "Unable to apply this reaction.");
        return { threadId: responseValue(text, "thread_id"), commitSha: responseValue(text, "commit_sha") };
    });
  }

  function transitionAndSave(item, state, result) {
    var next = window.forumOutbox.transition(item, state, result);
    return window.forumOutboxStorage.save(next).then(function () { return next; });
  }

  function send(item) {
    if (!item || ["queued", "waiting_for_connection"].indexOf(item.state) === -1) {
      return Promise.reject(new Error("Queue this Outbox item before sending it."));
    }
    var sendingItem = null;
    return transitionAndSave(item, "sending").then(function (sending) {
      sendingItem = sending;
      if (sending.action === "reaction") {
        return sendReaction(sending).then(function (result) {
          var integrated = Object.assign({}, sending, { integrationAt: result.integrationAt || sending.integrationAt || new Date().toISOString() });
          var accepted = window.forumOutbox.transition(integrated, "accepted", outcome("Reaction accepted by the server.", result));
          // A reaction button's item has done its job once the server confirms it.
          if (!sending.intent) return window.forumOutboxStorage.remove(sending.id).then(function () { return accepted; });
          return window.forumOutboxStorage.save(accepted).then(function () { return accepted; });
        });
      }

      var delivery = samePreparedDelivery(sending);
      return (delivery ? Promise.resolve(delivery) : prepareDelivery(sending).then(function (prepared) {
        var retained = Object.assign({}, sending, { delivery: prepared });
        return window.forumOutboxStorage.save(retained).then(function () {
          sendingItem = retained;
          return prepared;
        });
      })).then(function (prepared) {
        return finalizeDelivery(prepared).then(function (result) {
          return transitionAndSave(Object.assign({}, sending, { delivery: prepared }), "accepted", outcome("Post accepted by the server.", {
            postId: result.postId || prepared.prepared.postId,
            threadId: result.threadId || prepared.prepared.threadId,
            commitSha: result.commitSha || ""
          }));
        }).catch(function (error) {
          if (String(error && error.message ? error.message : error).toLowerCase().indexOf("prepared post not found") === -1) throw error;
          return confirmPreparedDelivery(prepared).then(function (confirmed) {
            if (!confirmed) throw error;
            return transitionAndSave(Object.assign({}, sending, { delivery: prepared }), "accepted", outcome("Post was accepted by the server; delivery was confirmed after an interrupted response.", {
              postId: prepared.prepared.postId,
              threadId: prepared.prepared.threadId
            }));
          });
        });
      });
    }).catch(function (error) {
      if (!sendingItem) throw error;
      var failure = window.forumOutbox.transition(
        sendingItem,
        failureState(error),
        outcome(String(error && error.message ? error.message : error || "Unable to send this Outbox item."),
          error && error.technicalDetails ? { details: error.technicalDetails } : null)
      );
      return window.forumOutboxStorage.save(failure).then(function () { return failure; });
    });
  }

  var processingPromise = null;
  var staleSendingMs = 120000;

  // Ids of Outbox items whose request a page is still running (thread_reactions.js holds a
  // "forum-outbox-in-flight:<id>" lock for that time). Keep the name in step with it.
  function inFlightIds(locks) {
    if (!locks || typeof navigator.locks.query !== "function") return Promise.resolve({});
    return navigator.locks.query().then(function (state) {
      var ids = {};
      ((state && state.held) || []).concat((state && state.pending) || []).forEach(function (lock) {
        var name = String(lock && lock.name || "");
        if (name.indexOf("forum-outbox-in-flight:") === 0) ids[name.slice("forum-outbox-in-flight:".length)] = true;
      });
      return ids;
    }, function () { return {}; });
  }

  function processQueuedOutbox() {
    if (typeof navigator !== "undefined" && navigator.onLine === false) return Promise.resolve([]);
    if (processingPromise) return processingPromise;
    var locks = typeof navigator !== "undefined" && navigator.locks && typeof navigator.locks.request === "function";
    var process = function () {
      return Promise.all([window.forumOutboxStorage.list(), inFlightIds(locks)]).then(function (found) {
        var items = found[0];
        var inFlight = found[1];
        // Holding the delivery lock means no other tab is sending, so a "sending" item was cut off
        // (the page closed or navigated) and can be retried now, unless a page still holds its
        // in-flight lock (its own request is still running). Without locks, wait out the stale window.
        var staleBefore = locks ? Infinity : Date.now() - staleSendingMs;
        var eligible = items.filter(function (item) {
          return item.state === "queued" || item.state === "waiting_for_connection"
            || (item.state === "sending" && !inFlight[item.id] && Date.parse(item.updatedAt) < staleBefore);
        });
        return eligible.reduce(function (chain, item) {
          return chain.then(function (results) {
            // A page closed mid-send leaves its item in "sending"; requeue it so it is not stranded.
            var ready = item.state === "sending"
              ? transitionAndSave(item, "queued", outcome("Requeued after an interrupted send."))
              : Promise.resolve(item);
            return ready.then(send).then(function (result) {
              results.push(result);
              return results;
            });
          });
        }, Promise.resolve([]));
      });
    };
    processingPromise = (locks
      ? navigator.locks.request("forum-outbox-delivery", { ifAvailable: true }, function (lock) { return lock ? process() : []; })
      : process()
    ).finally(function () { processingPromise = null; });
    return processingPromise;
  }

  // A manual Send takes the same lock as automatic delivery, then rereads the item,
  // so an item another tab already sent is not sent again.
  function sendWithLock(item) {
    var locks = typeof navigator !== "undefined" && navigator.locks && typeof navigator.locks.request === "function";
    if (!locks || !item || !item.id) return send(item);
    return navigator.locks.request("forum-outbox-delivery", function () {
      return window.forumOutboxStorage.load(item.id).then(function (current) {
        var latest = current || item;
        return latest.state === "queued" || latest.state === "waiting_for_connection" ? send(latest) : latest;
      });
    });
  }

  window.forumOutboxSender = { send: sendWithLock, failureState: failureState, processQueuedOutbox: processQueuedOutbox };
})();
