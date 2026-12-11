(function () {
  "use strict";

  function clear(node) {
    while (node && node.firstChild) node.removeChild(node.firstChild);
  }

  function displayState(state) {
    return String(state || "unknown").replace(/_/g, " ");
  }

  function stateExplanation(state) {
    var explanations = {
      draft: "Saved only on this device; queue it when it is ready.",
      waiting_for_connection: "No connection was available. Retry when online.",
      sending: "Contacting the server; do not close this page until the result appears.",
      rejected: "The server did not accept this action. Review the result before retrying.",
      conflicted: "The target changed or is unavailable. Review before retrying.",
      needs_attention: "Local signing or identity setup needs your attention before retrying."
    };
    return explanations[state] || "";
  }

  function targetLink(item) {
    var target = item && item.target && typeof item.target === "object" ? item.target : {};
    var id = String(target.id || "");
    if (!id) return null;
    if (target.kind === "thread") {
      return { href: "/threads/" + encodeURIComponent(id) };
    }
    if (target.kind === "post") {
      return { href: "/posts/" + encodeURIComponent(id) };
    }
    return null;
  }

  function targetTitle(item, summary) {
    var text = String(summary || "Local action");
    if (item && item.action === "reaction" && text.startsWith("Like ") && text.length > 5) {
      return { prefix: "Like ", text: text.slice(5) };
    }
    return { prefix: "", text: text };
  }

  function clearPrompt(count) {
    return "Discard " + count + " Outbox item" + (count === 1 ? "" : "s") + "?";
  }

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-outbox]");
    if (!root || !window.forumOutbox || !window.forumOutboxStorage) return;
    var status = root.querySelector('[data-role="outbox-status"]');
    var itemsRoot = root.querySelector('[data-role="outbox-items"]');
    var clearRow = root.querySelector('[data-role="outbox-clear-row"]');
    var clearButton = root.querySelector('[data-role="outbox-clear"]');
    var discardable = 0;

    function setStatus(message, kind) {
      status.textContent = message;
      status.dataset.kind = kind || "";
      status.hidden = !message;
    }

    function render(items) {
      clear(itemsRoot);
      if (window.ForumFailureDetails) window.ForumFailureDetails.clear(status);
      discardable = items.filter(window.forumOutbox.canDiscard).length;
      if (clearRow) clearRow.hidden = discardable === 0;
      if (!items.length) {
        setStatus("No local drafts or queued actions on this device.", "empty");
        return;
      }
      setStatus("", "ready");
      items.forEach(function (item) {
        var summary = window.forumOutbox.safeSummary(item);
        var card = document.createElement("details");
        card.className = "card outbox-item";
        var heading = document.createElement("summary");
        heading.textContent = summary.action + " — " + displayState(summary.state);
        if (summary.summary) heading.textContent += " · " + summary.summary;
        var detailRoot = document.createElement("div");
        detailRoot.className = "outbox-item-detail";
        var detail = document.createElement("p");
        detail.className = "meta";
        var target = targetLink(item);
        if (target) {
          var linkTitle = targetTitle(item, summary.summary);
          detail.textContent = linkTitle.prefix;
          var titleAnchor = document.createElement("a");
          titleAnchor.href = target.href;
          titleAnchor.textContent = linkTitle.text;
          detail.appendChild(titleAnchor);
        }
        var created = document.createElement("p");
        created.className = "meta";
        created.textContent = "Created " + summary.createdAt;
        var updated = document.createElement("p");
        updated.className = "meta";
        updated.textContent = "Last updated " + summary.updatedAt;
        var actionTime = document.createElement("p");
        actionTime.className = "meta";
        actionTime.textContent = "Action time (signed) " + item.actionAt;
        var integrationTime = document.createElement("p");
        integrationTime.className = "meta";
        integrationTime.textContent = "Integration time " + item.integrationAt;
        var explanation = document.createElement("p");
        explanation.className = "meta";
        explanation.textContent = stateExplanation(summary.state);
        card.appendChild(heading);
        if (target) detailRoot.appendChild(detail);
        detailRoot.appendChild(created);
        if (summary.updatedAt !== summary.createdAt) detailRoot.appendChild(updated);
        if (item.actionAt) detailRoot.appendChild(actionTime);
        if (item.integrationAt) detailRoot.appendChild(integrationTime);
        if (explanation.textContent) detailRoot.appendChild(explanation);
        if (summary.outcome && summary.outcome.message) {
          var outcome = document.createElement("p");
          outcome.className = "meta";
          outcome.textContent = summary.outcome.message;
          detailRoot.appendChild(outcome);
          if (summary.state === "accepted" && summary.outcome.postId) {
            var published = document.createElement("p");
            var link = document.createElement("a");
            link.href = summary.action === "thread"
              ? "/threads/" + encodeURIComponent(summary.outcome.threadId || summary.outcome.postId)
              : "/posts/" + encodeURIComponent(summary.outcome.postId);
            link.textContent = summary.action === "thread" ? "View published thread" : "View published post";
            published.appendChild(link);
            detailRoot.appendChild(published);
          }
        }
        var actions = document.createElement("p");
        actions.className = "compose-form-actions";
        function addAction(label, handler) {
          var button = document.createElement("button");
          button.type = "button";
          button.textContent = label;
          button.addEventListener("click", function () {
            button.disabled = true;
            handler().then(reload).catch(function (error) {
              button.disabled = false;
              setStatus(error && error.message ? error.message : "Unable to update this Outbox item.", "error");
            });
          });
          actions.appendChild(button);
        }
        function saveTransition(nextState) {
          return window.forumOutboxStorage.save(window.forumOutbox.transition(item, nextState));
        }
        if (item.state === "draft") {
          addAction("Queue", function () { return saveTransition("queued"); });
        }
        if (item.state === "rejected" || item.state === "conflicted" || item.state === "needs_attention") {
          addAction("Retry", function () {
            var retryState = item.state === "rejected" || item.state === "conflicted" ? "draft" : "queued";
            return window.forumOutboxStorage.save(window.forumOutbox.transition(item, retryState)).then(function (retryItem) {
              return retryItem.state === "queued"
                ? window.forumOutboxSender.send(retryItem)
                : window.forumOutboxStorage.save(window.forumOutbox.transition(retryItem, "queued")).then(function (queued) {
                  return window.forumOutboxSender.send(queued);
                });
            });
          });
        }
        if (item.state === "queued" || item.state === "waiting_for_connection") {
          addAction(item.state === "waiting_for_connection" ? "Retry send" : "Send", function () {
            if (!window.forumOutboxSender) return Promise.reject(new Error("Outbox sending is unavailable. Reload while online and try again."));
            return window.forumOutboxSender.send(item);
          });
        }
        if (item.state !== "sending" && item.state !== "accepted" && item.state !== "cancelled") {
          addAction("Discard", function () { return window.forumOutboxStorage.remove(item.id); });
        }
        if (item.state === "accepted" || item.state === "cancelled") {
          addAction("Remove", function () { return window.forumOutboxStorage.remove(item.id); });
        }
        if (actions.firstChild) detailRoot.appendChild(actions);
        card.appendChild(detailRoot);
        itemsRoot.appendChild(card);
      });
    }

    function reload() {
      return window.forumOutboxStorage.list().then(render);
    }

    function processQueued() {
      if (!window.forumOutboxSender || typeof window.forumOutboxSender.processQueuedOutbox !== "function") return;
      window.forumOutboxSender.processQueuedOutbox().then(function (items) {
        if (items.length) reload();
      }).catch(function () {
        reload();
      });
    }

    if (clearButton) {
      clearButton.addEventListener("click", function () {
        if (!discardable || !window.confirm(clearPrompt(discardable))) return;
        clearButton.disabled = true;
        window.forumOutboxStorage.discardAll().then(reload).then(function () {
          clearButton.disabled = false;
        }).catch(function (error) {
          clearButton.disabled = false;
          setStatus(error && error.message ? error.message : "The Outbox was not cleared. Reload this page and try again.", "error");
          if (window.ForumFailureDetails) window.ForumFailureDetails.show(status, error, { step: "outbox clear all", items: discardable });
        });
      });
    }

    window.addEventListener("online", processQueued);
    processQueued();
    reload().catch(function (error) {
      setStatus(error && error.message ? error.message : "Outbox storage is unavailable on this device.", "error");
    });
  });
})();
