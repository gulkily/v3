// Connect your agent (/agent/start/) on a members-only site: an approved
// member's one click makes one single-use invite (7 days) through the shared
// issuer in invite_issuance.js, then fills it and the member's username into
// the prompt and shows it. Nothing is created until the click.
(function () {
  "use strict";

  const inviteDays = 7;

  function username() {
    try {
      const name = (window.localStorage.getItem("forum_pki_username") || "").trim();
      return name && name.toLowerCase() !== "guest" ? name : "";
    } catch (error) {
      return "";
    }
  }

  document.addEventListener("DOMContentLoaded", function () {
    const root = document.querySelector("[data-agent-invite]");
    const issuer = window.ForumInvitationIssuer;
    if (!root || !issuer) return;
    const button = root.querySelector("[data-action=make-agent-invite]");
    const status = root.querySelector("[data-role=agent-invite-status]");
    const details = root.querySelector("[data-role=agent-invite-details]");
    const detailsText = root.querySelector("[data-role=agent-invite-details-text]");
    const copyDetails = root.querySelector("[data-action=copy-agent-invite-details]");
    const promptBox = root.querySelector("[data-role=agent-invite-prompt]");
    const source = promptBox.querySelector("[data-copy-prompt-source]");
    const template = source.textContent;
    const label = button.textContent;
    let pending = null;
    let working = false;

    const say = function (message) {
      status.hidden = !message;
      status.textContent = message;
    };
    const showDetails = function (error, startedAt) {
      detailsText.textContent = [
        "Step: " + (error && error.step || "invite prepare"),
        "Error: " + (error && (error.name + ": " + error.message) || String(error)),
        "Waited: " + Math.round((Date.now() - startedAt) / 1000) + " s",
        "Online: " + (navigator.onLine ? "yes" : "no"),
        "Signed in as: " + (username() || "unknown"),
        "Browser: " + navigator.userAgent,
      ].join("\n");
      details.open = false;
      details.hidden = false;
    };

    copyDetails.addEventListener("click", function () {
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(detailsText.textContent).catch(function () {});
    });

    button.addEventListener("click", async function () {
      if (working) return;
      working = true;
      button.disabled = true;
      details.hidden = true;
      say(pending ? "Checking invitation…" : "Creating invitation…");
      const startedAt = Date.now();
      try {
        const issued = await issuer.issue(root, status, { pending: pending, days: inviteDays });
        pending = null;
        const human = username() || "myname";
        source.textContent = template.split("{invite}").join(issued.link).split("{human}").join(human);
        promptBox.hidden = false;
        button.hidden = true;
        say("Invite ready. It works once and expires in " + inviteDays + " days.");
      } catch (error) {
        if (error && error.pending) pending = error.pending;
        say(issuer.failure(error));
        showDetails(error, startedAt);
      } finally {
        working = false;
        button.disabled = false;
        button.textContent = pending ? "Check invitation" : label;
      }
    });
  });
})();
