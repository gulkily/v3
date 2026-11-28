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
      throw new Error(result && result.error ? result.error : "Unable to approve user.");
    }

    return result;
  }

  function bindPendingApprovals(root) {
    const body = root.querySelector('[data-role="pending-approvals-body"]');
    const feedback = root.querySelector('[data-role="pending-approvals-feedback"]');
    const emptyState = root.querySelector('[data-role="pending-approvals-empty"]');

    root.addEventListener("click", async (event) => {
      const button = event.target instanceof Element
        ? event.target.closest('[data-action="approve-user"]')
        : null;
      if (!button) {
        return;
      }

      event.preventDefault();
      const profileSlug = button.getAttribute("data-profile-slug") || "";
      if (!profileSlug) {
        return;
      }

      button.setAttribute("disabled", "disabled");
      setFeedback(feedback, "Preparing and signing approval...", "ok");

      try {
        await approveUser(profileSlug, { confirm: false });

        // The row stays where it was, marked Approved, so everyone approved
        // on this visit stays in view and the next row doesn't shift under the finger.
        const row = button.closest("tr");
        if (row) {
          row.setAttribute("data-approved", "");
        }
        const chip = document.createElement("span");
        chip.className = "chip chip--approved";
        chip.textContent = "Approved";
        button.replaceWith(chip);

        // Users › Waiting (N) counts the rows still waiting.
        const waiting = body ? body.querySelectorAll("tr:not([data-approved])").length : 0;
        const waitingTab = document.querySelector('nav.board-filter[aria-label="Users"] a[aria-current="page"][href="/users/pending"]');
        if (waitingTab && body) {
          waitingTab.textContent = `Waiting (${waiting})`;
        }
        if (body && waiting === 0 && emptyState) {
          emptyState.hidden = false;
        }

        if (feedback) {
          feedback.hidden = true;
        }
      } catch (error) {
        setFeedback(
          feedback,
          error instanceof Error ? error.message : "Unable to approve user.",
          "error"
        );
        button.removeAttribute("disabled");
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
          feedback.textContent = error instanceof Error ? error.message : "Unable to approve user.";
          feedback.hidden = false;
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
