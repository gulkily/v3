(function () {
  function setFeedback(node, message, kind) {
    if (!node) {
      return;
    }

    node.textContent = message;
    node.className = `card feedback feedback-${kind}`;
    node.hidden = false;
  }

  async function approveUser(profileSlug, options = {}) {
    const signing = window.ForumBrowserSigning || null;
    if (!signing || typeof signing.submitSignedApproval !== "function") {
      throw new Error("Browser signing is unavailable. Refresh this page and try again.");
    }

    const result = await signing.submitSignedApproval(profileSlug, options);
    if (!result || !result.ok) {
      const error = new Error(result && result.error ? result.error : "Unable to approve user.");
      error.technicalDetails = result && (result.technicalDetails || result.rawError) ? String(result.technicalDetails || result.rawError) : "";
      throw error;
    }

    return result;
  }

  // Details for a failed approval, in the shape of CONTRIBUTING.md "Error messages and diagnostics":
  // public facts only (step, error, timing, conditions), never keys or cookies.
  function failureDetails(fields) {
    const text = Object.keys(fields)
      .filter((key) => fields[key] !== null && fields[key] !== undefined && fields[key] !== "")
      .map((key) => `${key}: ${String(fields[key]).replace(/\s*\n\s*/g, " / ")}`)
      .join("\n");
    const details = document.createElement("details");
    details.className = "pending-approvals-details";
    const summary = document.createElement("summary");
    summary.textContent = "Details";
    const pre = document.createElement("pre");
    pre.textContent = text;
    const copy = document.createElement("button");
    copy.type = "button";
    copy.textContent = "Copy";
    copy.addEventListener("click", () => {
      (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject(new Error("Clipboard unavailable"))).then(() => {
        copy.textContent = "Copied";
        window.setTimeout(() => { copy.textContent = "Copy"; }, 1500);
      }, () => { copy.textContent = "Select the text to copy"; });
    });
    details.append(summary, pre, copy);
    return details;
  }

  function bindPendingApprovals(root) {
    const body = root.querySelector('[data-role="pending-approvals-body"]');
    const feedback = root.querySelector('[data-role="pending-approvals-feedback"]');

    function updateWaitingCount() {
      // Users › Waiting (N): every waiting key, less those approved on this page.
      const total = Number.parseInt(root.getAttribute("data-pending-total") || "", 10);
      const approved = body ? body.querySelectorAll("tr[data-username][data-approved]").length : 0;
      const waiting = Number.isFinite(total)
        ? Math.max(0, total - approved)
        : (body ? body.querySelectorAll("tr[data-username]:not([data-approved])").length : 0);
      const waitingTab = document.querySelector('nav.board-filter[aria-label="Users"] a[aria-current="page"][href="/users/pending"]');
      if (waitingTab && body) {
        waitingTab.textContent = `Waiting (${waiting})`;
      }
      // "No one is waiting." is decided when the page renders. Revealing it here,
      // above the table, would push the approved rows down mid-task.
    }

    function clearRowError(row) {
      const next = row ? row.nextElementSibling : null;
      if (next && next.hasAttribute("data-pending-approval-error")) {
        next.remove();
      }
    }

    // A failure is shown in a row of its own right under the row that failed, so nothing above it moves.
    function showRowError(row, message, details) {
      clearRowError(row);
      const errorRow = document.createElement("tr");
      errorRow.setAttribute("data-pending-approval-error", "");
      errorRow.className = "pending-approvals-error-row";
      const cell = document.createElement("td");
      cell.colSpan = row.children.length || 3;
      const text = document.createElement("p");
      text.className = "pending-approvals-error";
      text.setAttribute("role", "alert");
      text.textContent = message;
      cell.append(text, details);
      errorRow.append(cell);
      row.after(errorRow);
    }

    // Each approval for a username changes that username's approved-key count, which is part of the
    // signed approval, so approvals for the same username run one after another; different names overlap.
    const queues = new Map();
    function queueFor(username, run) {
      const key = String(username || "").toLowerCase();
      if (!key) {
        return { queued: false, done: run() };
      }
      const previous = queues.get(key);
      const done = (previous ? previous.then(() => undefined, () => undefined) : Promise.resolve()).then(run);
      const tail = done.then(() => undefined, () => undefined);
      queues.set(key, tail);
      tail.then(() => {
        if (queues.get(key) === tail) {
          queues.delete(key);
        }
      });
      return { queued: Boolean(previous), done };
    }

    root.addEventListener("click", async (event) => {
      const button = event.target instanceof Element
        ? event.target.closest('[data-action="approve-user"]')
        : null;
      if (!button || button.disabled) {
        return;
      }

      event.preventDefault();
      const profileSlug = button.getAttribute("data-profile-slug") || "";
      if (!profileSlug) {
        return;
      }

      if (!window.ForumBrowserSigning || typeof window.ForumBrowserSigning.submitSignedApproval !== "function") {
        // Page-wide: nothing on this page can sign. The only case that still uses the card above the table.
        setFeedback(feedback, "Browser signing is unavailable. Refresh this page and try again.", "error");
        return;
      }

      const row = button.closest("tr");
      clearRowError(row);

      // Progress stays in the button: same box, pressed and busy, so no row moves.
      const box = button.getBoundingClientRect();
      button.style.width = `${box.width}px`;
      button.style.height = `${box.height}px`;
      button.disabled = true;
      button.setAttribute("aria-busy", "true");

      const started = Date.now();
      let step = "approval: start";
      const { queued, done } = queueFor(row ? row.getAttribute("data-username") : "", () => {
        button.textContent = "Signing…";
        return approveUser(profileSlug, {
          confirm: false,
          onStep(name) { step = name; },
        });
      });
      if (queued) {
        step = "approval: queued behind another approval for this username";
        button.textContent = "Queued…";
      }
      try {
        await done;

        // The row stays where it was, marked Approved, so everyone approved
        // on this visit stays in view and the next row doesn't shift under the finger.
        if (row) {
          row.setAttribute("data-approved", "");
        }
        const chip = document.createElement("span");
        chip.className = "chip chip--approved pending-approvals-approved";
        chip.textContent = "Approved";
        chip.style.minWidth = `${box.width}px`;
        chip.style.minHeight = `${box.height}px`;
        button.replaceWith(chip);
        updateWaitingCount();
      } catch (error) {
        const timedOut = error && error.name === "TimeoutError";
        const message = timedOut
          ? "Approval took too long. It may still go through: reload the page to check before trying again."
          : window.ForumFailureDetails.message(error, "Unable to approve user. Try again.");
        const details = failureDetails({
          step: (error && error.step) || step,
          error: error instanceof Error ? `${error.name}: ${error.message}` : String(error),
          technical: error && error.technicalDetails && error.technicalDetails !== error.message ? error.technicalDetails : "",
          waited_ms: Date.now() - started,
          target: profileSlug,
          page: location.pathname,
          online: navigator.onLine,
          browser: navigator.userAgent,
          at: new Date().toISOString(),
        });
        button.disabled = false;
        button.removeAttribute("aria-busy");
        button.textContent = "Approve";
        button.style.width = "";
        button.style.height = "";
        if (row) {
          showRowError(row, message, details);
        } else {
          setFeedback(feedback, message, "error");
        }
      }
    });
  }

  function bindProfileApproval(form) {
    const feedback = document.querySelector('[data-role="signed-approval-feedback"]');
    const button = form.querySelector('button[type="submit"]');
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (button && button.disabled) {
        return;
      }

      const profileSlug = form.getAttribute("data-profile-slug") || "";
      if (!profileSlug) {
        return;
      }

      if (button) {
        button.disabled = true;
      }
      if (feedback) {
        feedback.textContent = "Preparing and signing approval...";
        feedback.hidden = false;
      }

      try {
        const result = await approveUser(profileSlug, { confirm: false });
        const postId = encodeURIComponent(String(result.postId || ""));
        const commitSha = encodeURIComponent(String(result.commitSha || ""));
        const profileBase = form.getAttribute("data-approval-return") === "tools" ? "/tools/user-access/profiles/" : "/profiles/";
        window.location.assign(`${profileBase}${encodeURIComponent(profileSlug)}?approval=success&post_id=${postId}&commit=${commitSha}`);
      } catch (error) {
        if (feedback) {
          feedback.textContent = window.ForumFailureDetails.message(error, "Unable to approve user.");
          feedback.hidden = false;
          window.ForumFailureDetails.networkDetails(feedback, error, { step: "approve " + profileSlug });
        }
        if (button) {
          button.disabled = false;
        }
      }
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    const root = document.querySelector("[data-pending-approvals-root]");
    if (root) {
      bindPendingApprovals(root);
    }

    const profileForm = document.querySelector("[data-signed-approval-form]");
    if (profileForm) {
      bindProfileApproval(profileForm);
    }
  });
})();
