# Plain reaction errors

Cycle: `v3/plain_reaction_errors`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follow-up to [slow_reaction](../slow_reaction/slow_reaction_step1_solution_assessment.md) (PR #713, not yet merged); independent of it.

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./plain_reaction_errors_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/plain_reaction_errors.md)

Extended estimates: disabled

**Cycle estimate: 0.30 (intake, after reading `TagApiController` and the reaction error path in `thread_reactions.js`)**

Status: implemented and verified locally; PR open; next permitted action: maintainer review.

Storage changes: none

## Original request

2026-12-20, chat. After learning which real refusals a reaction can get ("Only an operator signing in this browser can approve or reject quotes.", "Signed reaction must match the requested author, target, and tag exactly.", "thread_id must refer to a root thread."), and that they are worded for developers: "yes, that is a good idea. let's do the same 'friendly message with details expansion' pattern we have for other errors, please?"

Feedback items: none match (searched `docs/feedback/items/` for the refusal wordings, "raw error" and developer wording; PF-20261130-B01 is about the `./v3` CLI, not reactions).

## Authorization

One-shot carried to an open PR, per the request above. Excluded: the slow/"Sending…" behaviour (PR #713), reaction refusal causes themselves, other endpoints' errors.

## Outcome and work type

Application change. A refused like, flag, state mark or qdb vote shows a plain message of a few words, in red, and a closed **Details** disclosure with Copy (the shared `ForumFailureDetails` pattern) holding the step, a stable error code and the server's original words. The reaction APIs (`/api/apply_thread_tag`, `/api/apply_post_tag`, `/api/apply_signed_reaction`) return the same two layers: `error=<plain message>`, `error_code=<code>`, `error_detail=<original text>`.

Allowed paths: `src/ForumRewrite/Http/TagApiController.php`, a new small `src/ForumRewrite/Http/ReactionRefusal.php`, `public/assets/thread_reactions.js`, `tests/` (new `ReactionRefusalTest`, reaction tests as needed), `llms.txt`/API docs only if they describe the error line, this folder, the plans index, the ledger.

## Approach and risks

- Server: `ReactionRefusal::explain()` maps the known refusal texts to a code and a plain message (operator only; not a quote; signature didn't check out; wrong target; retracted). Unknown texts keep their own words with code `refused`, so nothing is hidden or genericized.
- Browser: the status line shows `error=`; the Details holds `step`, `error_code`, `server_error`. The reaction line's own "details" link is replaced by `ForumFailureDetails.show()` (already loaded on every page), so reactions match the rest of the site.
- Risk: agents or clients that match on the old `error=` text break. Mitigation: search `public/quill.py`, `outbox_sender.js` and docs for matches on these strings before changing; `error_detail=` keeps the old words.
- Risk: the `<details>` box disturbs the compact post action row or qdb card. Mitigation: phone and desktop screenshots in Gloss; `tests/browser/post_reaction_feedback.mjs` still passes.

## Reuse decisions

`public/assets/failure_details.js` (`ForumFailureDetails.show/clear`) for the disclosure and Copy; existing `setFeedback` and `feedbackFromError` in `thread_reactions.js`; existing `key=value` text responses in `TagApiController`. New: `ReactionRefusal` (no existing mapper for write-path refusals).

## Completion conditions

A refused reaction on a post card shows a plain red sentence and a closed Details with Copy holding the code and original words; the API returns `error`, `error_code`, `error_detail`. Release: PR with the checkout snippet.

Concepts touched: none.

## Verification and recovery plan

`./v3 test --smoke ReactionRefusalTest ReactionOutboxTest ReactionSendOrderTest FailureDetailsTest` plus `node tests/browser/post_reaction_feedback.mjs` and the new `node tests/browser/reaction_refusal.mjs` (phone width, closed Details, Copy, cleared on the next tap). Full suite not run. Recovery: revert the PR (no storage or data change).

Starting revision and branch: `origin/main` `f7421e1bd`; branch `fix/plain-reaction-errors`.

Planning commit: `c5a7f190d`.

## Dated execution history

- 2026-12-20: record written; planning commit `c5a7f190d`.
- 2026-12-20: `ReactionRefusal` (new) maps the reaction refusals to a code and a plain sentence; unknown ones keep their words with code `refused`. `TagApiController`'s three catches return `error`, `error_code`, `error_detail`. Checked first that nothing matches on the old wording (Quill, `outbox_sender.js`, docs, tests that call the writer directly are unaffected).
- 2026-12-20: `thread_reactions.js`: a refusal carries `step`, `error_code`, `server_error` into Details; the line's own "details" link is replaced by `ForumFailureDetails.show()`, which a watcher clears when the line is hidden or rewritten. The Outbox keeps a refused resend's details on its outcome, and `outbox_sender.js` classifies a reaction refusal by its code (signature and operator_only: needs attention; wrong_target and not_a_quote: conflicted) instead of by its wording, which this change rewrote.
- 2026-12-20: addition found while verifying: the shared Details had no styling, so its text ran off a phone screen when opened (affects every use of `ForumFailureDetails`). Added a small rule in `site.css` so it wraps and takes the full row under post actions.
- 2026-12-20: on review Ilya asked for the message cut to 3–5 words. All refusal messages shortened (e.g. "Operator key needed.", "Not a quote.", "Signature failed. Please reload."); the longer explanation is the original text already in Details. `ReactionRefusalTest` now checks each is 2–5 words.
- Limitation: Tools → Outbox still shows only an item's message, not the stored details.

## Outcome

Delivered as planned, plus the Details wrapping rule. Storage changes: none.

## Verification

- passed: `./v3 test --smoke ReactionRefusalTest ReactionOutboxTest ReactionSendOrderTest FailureDetailsTest OfflineOutboxSendTest` (548 run, 548 passed). Full suite not run.
- passed: `CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/reaction_refusal.mjs` and `node tests/browser/post_reaction_feedback.mjs`.
- pending: a refusal on zenmemes.com after deploy (hard to trigger on purpose; the operator-only case is the easiest, from a non-operator key on qdb).
- inapplicable: schema and migrations (none changed).

## Study history

2026-12-20 — Intake **0.30**; closeout **0.35** (the Outbox classification and the shared Details wrapping were additions found while working). Single exposed Claude rater.
