> **Feature plan:** [Step 1](./navigation_abort_errors_step1_solution_assessment.md) · [Step 2](./navigation_abort_errors_step2_feature_description.md) · [Step 3](./navigation_abort_errors_step3_development_plan.md) · [Step 4](./navigation_abort_errors_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/navigation_abort_errors; ledger [`docs/plans/effort_ledger/navigation_abort_errors.md`](../effort_ledger/navigation_abort_errors.md); standing P2 enrollment
Extended estimates: enabled
Approved Step 2: `6305ba2`
Status: Step 3 written 2026-12-14; approved 2026-12-14 ("approved step 3")

**Cycle estimate: 0.65**

# Step 3: Development Plan — background request helper, adopted by Messages

Storage changes: none

## Completion Contract

- Entry: Messages list or conversation from the navbar, in desktop Firefox on zenmemes.com.
- Outcome: a click away while a request is in flight shows no error; real failures show today's words, Retry and Details.
- Recovery: a page marked leaving that stays clears the mark, and the next check runs normally.
- Deployment: Ilya deploys with Deploy now; no storage, flag or config change.
- Release: PR merged, deployed, Ilya's Firefox replay of list → conversation → list passes, follow-up checklist and handoff prompt delivered.

## Key Risks

- **High risk:** a real failure hidden because the page was wrongly marked leaving (script-handled link, download, Ctrl-click, `target`). Early validation: Stage 1 unit cases for each. Mitigation: only plain, uncancelled, same-tab clicks and submits mark leaving; the mark expires after 3 s without `pagehide`.
- Existing checks expect the first lost seen mark or unread check to show an error at once (`private_message_seen_recovery.mjs`, `private_message_unread_ui.mjs`). The quiet retry changes that. Early validation: run them after Stage 3. Mitigation: those checks fail twice to reach the error; the explicit Retry still resends the exact receipt.
- Chromium doesn't cancel at navigation start. Mitigation: the browser check aborts held requests when the click happens; Ilya's Firefox replay is the release check.

## Concepts touched

*Background request* (new entry `docs/concepts/background_request.md`, Stage 1); [failure details](../../concepts/failure_details.md) (source list mentions the helper, Stage 1); [caught-up mark](../../concepts/caught_up_mark.md) (unchanged).

## Stage 1 — The helper

**Estimate: 0.20**

- Goal: one script, loaded on every page, that makes requests and knows when the page is leaving.
- Dependencies: none.
- Expected changes: new `public/assets/background_request.js` exposing `window.ForumRequest` with `fetch(url, options, { kind: 'background' | 'action' })`, `leaving()` and `quiet(error)`. Background requests with no answer (`ForumFailureDetails.network`) retry once after a short pause; actions never retry. A failure while leaving gets `error.quiet = true`. Leaving starts on a capture-phase `click` (plain left click, same-tab link, not prevented, not `download`) or `submit`, and ends on `pageshow`, focus return, or 3 s without `pagehide`. `TemplateRenderer` loads it right after `failure_details.js` at both places. Concept entry, and one line in failure details' sources.
- Verification approach: `tests/BackgroundRequestTest.php` in the `FailureDetailsTest` style: retry once for background, none for action, quiet while leaving, not leaving after Ctrl-click, prevented click, download link or expiry.
- Estimate details: driver: leaving rules; uncertainty: low.
- Risks or open questions: wrong leaving mark (Key Risks).
- Canonical components/API contracts touched: `failure_details.js` (`network`, reused), `TemplateRenderer::FAILURE_DETAILS_SCRIPT_PATH` placement.

## Stage 2 — Messages on the helper

**Estimate: 0.15**

- Goal: every Messages request goes through the helper.
- Dependencies: Stage 1.
- Expected changes: `ForumPrivateMessageAvailability.request(url, options, kind)` calls `ForumRequest.fetch`; messaging-disabled handling unchanged. Callers pass `kind`: background for unread, seen, list, history, previews, recipient keys and history sync; action for Send. Each Messages `catch` returns early for `ForumRequest.quiet(error)`, in `private_message_unread.js`, `_seen.js`, `_list.js`, `_conversation.js`, `_reader.js`, `_compose.js`.
- Verification approach: `private_message_availability.cjs`, `private_message_list.cjs`, `private_message_compose.cjs` pass; a compose case asserts one Send request when the network fails.
- Estimate details: driver: six callers; uncertainty: low.
- Risks or open questions: Send retried by mistake. Mitigation: action is the default when `kind` is missing.
- Canonical components/API contracts touched: `ForumPrivateMessageAvailability.request` (extended, same return).

## Stage 3 — Unread nav and existing checks

**Estimate: 0.10**

- Goal: `inbox_unread.js` uses the helper; existing checks pass with the quiet retry.
- Dependencies: Stage 2.
- Expected changes: `inbox_unread.js` calls `ForumRequest.fetch` as background and skips quiet failures. Update `private_message_seen_recovery.mjs`, `private_message_unread_ui.mjs`, `inbox_unread.mjs` to fail twice where they expect an error.
- Verification approach: those three plus `private_message_unread_api.mjs`, `nav_unread_outline.mjs`.
- Estimate details: driver: test expectations; uncertainty: how many checks assume first-failure errors.
- Risks or open questions: retry hides a server bug the checks used to catch. Mitigation: checks assert the retry happened.
- Canonical components/API contracts touched: `inbox_unread.js`.

## Stage 4 — Leaving-page browser check (replay)

**Estimate: 0.10**

- Goal: replay Ilya's two clicks as Firefox behaves.
- Dependencies: Stage 3.
- Expected changes: new `tests/browser/private_message_leaving.mjs`: hold `/unread` on the list, click a conversation, abort the held request at the click, assert no error text before the next page; same for `/read` on the conversation going back, and for the list load and Unread nav. A control case aborts twice without a click and expects today's error.
- Verification approach: the new check plus `private_message_live_navigation.mjs`.
- Estimate details: driver: timing the abort; uncertainty: low.
- Risks or open questions: Chromium-only evidence (Key Risks); release waits on Ilya's Firefox replay.
- Canonical components/API contracts touched: none new.

## Stage 5 — Follow-up checklist, handoff, PR

**Estimate: 0.05**

- Goal: prepare the next cycle.
- Dependencies: Stage 4.
- Expected changes: `docs/plans/background_request_checklist.md` lists every other `fetch` caller in `public/assets/` grouped by kind (background checks, user actions, offline/service-worker, leave alone), with the next cycle's name `background_request_sitewide`. Final diff review; PR with the checkout snippet; handoff prompt for the next cycle.
- Verification approach: the checklist count matches `grep -l "fetch("` minus Messages; smoke tests.
- Estimate details: driver: sorting 40-odd scripts; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: none.

## Effort snapshot

Study `railspike-effort`, cycle `v3/navigation_abort_errors`, checkpoint Step 3 handoff, 2026-12-14 UTC, rater Claude (single, exposed). Scope v1 from `6305ba2`; reference R1. **0.65**, up from 0.60: updating existing checks for the quiet retry is new understanding, not new scope. Stage estimates judged separately, not summed.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
