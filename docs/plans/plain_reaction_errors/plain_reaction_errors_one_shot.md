# Plain reaction errors

Cycle: `v3/plain_reaction_errors`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follow-up to [slow_reaction](../slow_reaction/slow_reaction_step1_solution_assessment.md) (PR #713, not yet merged); independent of it.

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./plain_reaction_errors_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/plain_reaction_errors.md)

Extended estimates: disabled

**Cycle estimate: 0.30 (intake, after reading `TagApiController` and the reaction error path in `thread_reactions.js`)**

Status: planned; next permitted action: implement.

Storage changes: none

## Original request

2026-12-20, chat. After learning which real refusals a reaction can get ("Only an operator signing in this browser can approve or reject quotes.", "Signed reaction must match the requested author, target, and tag exactly.", "thread_id must refer to a root thread."), and that they are worded for developers: "yes, that is a good idea. let's do the same 'friendly message with details expansion' pattern we have for other errors, please?"

Feedback items: none match (searched `docs/feedback/items/` for the refusal wordings, "raw error" and developer wording; PF-20261130-B01 is about the `./v3` CLI, not reactions).

## Authorization

One-shot carried to an open PR, per the request above. Excluded: the slow/"Sending…" behaviour (PR #713), reaction refusal causes themselves, other endpoints' errors.

## Outcome and work type

Application change. A refused like, flag, state mark or qdb vote shows one plain sentence with a next step, in red, and a closed **Details** disclosure with Copy (the shared `ForumFailureDetails` pattern) holding the step, a stable error code and the server's original words. The reaction APIs (`/api/apply_thread_tag`, `/api/apply_post_tag`, `/api/apply_signed_reaction`) return the same two layers: `error=<plain message>`, `error_code=<code>`, `error_detail=<original text>`.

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

`./v3 test --smoke ReactionRefusalTest ReactionOutboxTest ReactionSendOrderTest FailureDetailsTest` plus `node tests/browser/post_reaction_feedback.mjs`; a phone-width screenshot of a refused like. Full suite not run. Recovery: revert the PR (no storage or data change).

Starting revision and branch: `origin/main` `f7421e1bd`; branch `fix/plain-reaction-errors`.

Planning commit: pending.

## Dated execution history

- 2026-12-20: record written.
