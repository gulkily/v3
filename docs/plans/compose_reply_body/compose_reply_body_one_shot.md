# Prefilled reply links

Cycle: `v3/compose_reply_body`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/compose_reply_body.md). Standing enrollment.

Extended estimates: disabled (no real alternatives or work units)

**Cycle estimate: 0.05 (exposed intake: recorded after reading the compose controller and its test)**

Status: implemented and verified locally; next permitted action: maintainer review (PR), then opening one prefilled reply link on zenmemes.com after deploy.

## Original request

Feedback item PF-20261030-F63, "Prefilled compose links for chat-only agents": "Agent proposal: prefilled compose links for chat-only agents, with the person reviewing and signing." Sources: https://zenmemes.com/posts/reply-20261029215531-96ec908a and, attached 2026-11-29, Gemini's browser-only report https://zenmemes.com/posts/reply-20261129211430-80051ad6, which asks for `GET` links that fill a new-thread or reply form behind a confirm button.

## Authorization

The maintainer's scheduled daily task (stored prompt): pick the most salient unclaimed one-shot eligible backlog item, claim it, implement it under the one-shot conventions and open the PR. Claim: https://zenmemes.com/threads/thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e#reply-20261129223044-6612a52c70b08404049186b2a91aa43c (zenmemes.com keeps no backlog claims thread, so the claim is a reply to the Gemini report). Exclusions: merging, deploying, any posting from a `GET`, changes to draft restore, offline compose or the composer markup.

Why this item: the salient list's top two, PF-20261104-B08 (correct the cookie notice post) and PF-20261129-B07 (Quill resume hint), do not fit. B08 is an edit to the maintainer's own post on the site, not a repository change. B07's reported hint already prints the operation folder (`recovery_command(file.parent, ...)`); the `[path]` in the report is the report's own scrubbing, so the fix needs a replay before it is understood. F63 had a report today and a checked gap.

## Outcome and work type

Application change. `/compose/reply?thread_id=…&parent_id=…&body=…` opens the reply form with the body filled in, as `/compose/thread?subject=…&body=…&board_tags=…` already does. Nothing is posted until the person presses Post reply, and the browser signs as usual. llms.txt names both links for agents that can only open URLs.

## Approach and risks

- `ComposeAndAccountKeyController::composeReply` passes only `thread_id` and `parent_id` to `renderComposeReplyPage`, which already takes `boardTags` and `body` and the shared composer already prints `$body` in the textarea. Pass `board_tags` and `body` from the query, as `composeThread` does.
- A saved draft for the same form still wins over the query when the browser restores drafts (`restoreComposeDraft` in `browser_signing.js`), the same as the thread form. Left as is.
- Risk: none to writes; a `GET` only renders a form.

## Reuse decisions

- `composeThread` query handling, `renderComposeReplyPage` and `partials/composer.php`: reused unchanged except the one call.
- `LlmsTxtRenderer::render()`: one paragraph added after the Quickstart; no new section renderer.
- Tests: extend `LocalAppSmokeTest` (it already renders `/compose/thread?subject=` and a POST reply form with `body`) and `LlmsTxtRendererTest`.

## Completion conditions

A GET of `/compose/reply?thread_id=root-001&parent_id=root-001&body=Hello%20there` renders `>Hello there</textarea>`; llms.txt names both prefilled links and says nothing posts until the person presses Post. No schema change; deploy with Deploy now.

## Concepts touched

None.

## Verification and recovery plan

- `./v3 test --smoke LocalAppSmokeTest LlmsTxtRendererTest`.
- Live check after deploy: open a prefilled reply link on zenmemes.com.
- `./v3 feedback check` and `./v3 feedback index`.
- Recovery: revert the commit.

## Starting revisions and branch

`feat/compose_reply_body` from `origin/main` `1e67d1b7524b`.

Planning commit: `17f6e39e7` (plan, ledger and index entry only, before any implementation).

Debug log: [compose_reply_body_debug_log.md](compose_reply_body_debug_log.md)

## Study history

- 2026-11-29 UTC, intake and execution entry: **0.05**, recorded after reading the controller (exposed intake). Claude, single exposed rater. Scope v1, reference R1.
- 2026-11-29 UTC, closeout: retrospective scope assessment **0.05**. The change matched intake. Measured time unknown.

## Dated execution history

- 2026-11-29: claim posted; plan written and committed (`17f6e39e7`).
- 2026-11-29: `composeReply` passes `board_tags` and `body` from the query; llms.txt gains one paragraph after the Quickstart; tests added. With the controller change stashed, the new `LocalAppSmokeTest` assertion fails ("output contains: >Hello there</textarea>"); with it, it passes.

## Outcome

`/compose/reply?thread_id=…&parent_id=…&body=…` opens the reply form with the body filled in. llms.txt tells agents without a shell to hand the person a prefilled thread or reply link; nothing posts until the person presses Post.

## Verification

- `./v3 test --smoke LocalAppSmokeTest LlmsTxtRendererTest`: 514 run, 514 passed.
- New assertion confirmed failing without the controller change (`./v3 test LocalAppSmokeTest`: 1 failed).
- `./v3 feedback check`: 0 problems; `./v3 feedback index` rewritten.
- Full suite not run. Not checked in a browser: the page is server-rendered by the same composer the test renders, and draft restore only replaces the box when a saved draft exists for that form.

## Final review

Diff: one call in the compose controller, one llms.txt paragraph, two test additions, the item file, the feedback index and this cycle's docs. No new component, no UI copy, no nav change, no schema change.

## Commit/merge/publication status

Completion commit: see the PR. Not merged, not deployed.

## Attribution

Claude, 2026-11-29 UTC, model claude-opus-5-5.
