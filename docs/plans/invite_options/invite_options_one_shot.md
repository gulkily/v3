# Invite form Options: one-shot record

Cycle: `v3/invite_options`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/invite_options`; host ledger [invite_options.md](../effort_ledger/invite_options.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

Storage changes: none.

**Cycle estimate: 0.12**

Status: plan committed; next permitted action: implement and verify.

Original request (the maintainer, 2026-12-07 UTC, chat): asked to make an existing zenmemes.com invite good for 15 people; told the limit is signed into the invite at issuance, he answered: "I need the invite form to have like an options thing, just like the compose form. An options thing can have the invite limit."

Authorization: that instruction, for a one-shot through to an open PR. Scope: the Generate invite page (`templates/pages/invites.php`, `public/assets/invite_issuance.js`), the shared Options disclosure summary (`public/assets/compose_disclosure.js`), the page's stylesheet list and the compose Options row styles. Excluded: changing an already issued invite (impossible by design: `Max-Redemptions` is signed at issuance), the API (already accepts `max_redemptions` 1–1000), validity days, moving the destination toggle, merge and deploy.

Outcome and work type: application UI. The invite form gets an Options disclosure styled and behaving like the composer's, with a People row (number, 1–1000) defaulting to the site's `inviteMaxRedemptions`. Generate invite issues the link for that many people; the intro sentence and QR caption follow the chosen count.

Approach and risks:
- The browser already sends `max_redemptions` when it is over 1 (`issueInvitationSteps`); only the source of the number changes, from the page's data attribute to the form field.
- Invalid input (empty, 0, over 1000, fractions) is refused in the page with a short message before signing; the server refuses it again.
- A pending (uncertain) invite keeps its token and is only re-checked, so a changed count can't fork it.
- First paint stays final: the server renders the site default and matching text; text changes only when the issuer edits the count.

Reuse decisions: reuse the composer's Options markup and classes (`compose-disclosure compose-options`, `compose-options-list`, `compose-options-row`, `compose-options-name`, `data-compose-disclosure` with `data-role="compose-disclosure-summary"`) from `templates/partials/composer.php`, the summary updater in `public/assets/compose_disclosure.js` (already loaded on every page by `templates/layout.php`; add an `invite` kind), and the styles in `public/assets/compose.css` (added to the invites page stylesheet list in `src/ForumRewrite/View/TemplateRenderer.php`). One new rule there styles a number input in an Options row the way the select is styled. No new component.

Completion conditions: on /invites/ the Options disclosure shows People with the site default; setting it to 15 and generating sends `max_redemptions=15`, and the QR caption reads "up to 15 people"; setting 1 sends no `max_redemptions`; an invalid count shows a message and sends nothing. Recovery: revert the commit; issued invites are unaffected.

Concepts touched: [invitation lifecycle](../../concepts/invitation_lifecycle.md) (used; compatibility note updated to say the issuer can change the count per link).

Verification and recovery plan: `./v3 test --smoke InvitationIssuanceTest` (runs `tests/browser/invitation_issuance.cjs`), plus a browser look at the page in a couple of themes at phone width. Full suite not run.

Starting revisions and branch: `feat/invite-options` from `origin/main` `9053503`.

Planning commit: pending.

Study history:
- 2026-12-07 UTC, intake and execution entry: **0.12**. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-07: plan written.

*— Claude · 2026-12-07 UTC*
