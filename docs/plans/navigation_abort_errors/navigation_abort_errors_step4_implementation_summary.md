> **Feature plan:** [Step 1](./navigation_abort_errors_step1_solution_assessment.md) · [Step 2](./navigation_abort_errors_step2_feature_description.md) · [Step 3](./navigation_abort_errors_step3_development_plan.md) · [Step 4](./navigation_abort_errors_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/navigation_abort_errors; ledger [`docs/plans/effort_ledger/navigation_abort_errors.md`](../effort_ledger/navigation_abort_errors.md); standing P2 enrollment
Extended estimates: enabled
Branch: `navigation-abort-errors`, from `da2e83b` (Approved Step 3)
Planning commits: Step 1 `ef3d0cd`, Step 2 `6305ba2`, Step 3 `da2e83b` (verified on `main`)
Status: Stages 1–3 done

**Cycle estimate: 0.65** (Step 4 entry: Step 3 projection reaffirmed, 2026-12-14, Claude, exposed)

# Step 4: Implementation Summary — background request helper, adopted by Messages

Storage changes: none

## Stage 1 - The helper

**Original estimate: 0.20**

- Changes:
  - New `public/assets/background_request.js`: `window.ForumRequest` with `fetch(url, options, { kind })`, `leaving()`, `quiet(error)`, `markIfLeaving(error)`. Background requests with no answer retry once after 400 ms; actions (the default) never retry; a caller's own abort never retries. `quiet` is true for a failure marked while leaving and for any failure while still leaving, which covers a response body cut off mid-read.
  - Leaving starts on a bubble-phase window `click` (plain left click on an `http(s)` link, not prevented, no `download`, same-tab target, not a same-page hash) or an unprevented same-tab `submit`; ends on `pageshow`, focus returning, or 3 s.
  - `TemplateRenderer`: `BACKGROUND_REQUEST_SCRIPT_PATH`, loaded right after `failure_details.js` in both layouts.
  - Concept entry `docs/concepts/background_request.md`; failure details' boundary links it.
- Verification:
  - `./v3 test BackgroundRequestTest FailureDetailsTest`: 8 passed (retry rules, quiet while leaving, nine click cases plus submit, expiry and `pageshow`, load order in both layouts).
- Notes:
  - Bubble phase rather than capture (the plan said capture): a script that handles a link itself calls `preventDefault` before the event reaches `window`, so the check sees it.
- Estimate details: original scope as planned; uncertainty low; no revision.

**Retrospective stage work: 0.20** — as planned.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - Messages on the helper

**Original estimate: 0.15**

- Changes:
  - `ForumPrivateMessageAvailability.request(url, options, kind)` calls `ForumRequest.fetch` (plain `fetch` if the helper is missing); messaging-disabled handling unchanged. Reads (GET) default to background, writes to action.
  - Seen mark passes `'background'` (repeating a seen mark is safe) and skips starting while leaving.
  - Quiet failures return early in: unread check (`private_message_unread.js`, which also skips starting while leaving), seen mark, list load and list previews (`private_message_list.js`), history load (`private_message_conversation.js`), history sync status (`private_message_history_sync.js`).
- Verification:
  - `./v3 test PrivateMessageComposerTest PrivateMessageListTest PrivateMessageFeatureFlagTest BackgroundRequestTest`: 16 passed, then `BackgroundRequestTest` with the new Send case: 5 passed.
  - New `testMessagesSendIsNeverRetriedAndReadsAre`: through the Messages entry point, Send (POST) is requested once on a network failure; the unread read and the seen mark twice.
- Notes:
  - Plan deviation: callers don't each pass a kind; the entry point derives it from the method and only the seen mark says so explicitly. Fewer edits, and a new write can't become retried by forgetting the argument.
  - Compose's catch is unchanged: Send already saves its pending state before the request, and a Send failure while leaving should keep its "Delivery is unconfirmed" recovery. `private_message_reader.js` and `private_messages.js` get retries through the entry point; their errors surface through the list and conversation catches above.
- Estimate details: original scope as planned, fewer caller edits; no revision.

**Retrospective stage work: 0.15** — as planned.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 3 - Unread nav and existing checks

**Original estimate: 0.10**

- Changes:
  - `inbox_unread.js`: the Unread nav count is a background request through `ForumRequest`, skips starting while leaving, and shows nothing for a quiet failure.
  - `private_message_seen_recovery.mjs`: loses the quiet retry too, asserts it happened (two requests, same receipt), then the explicit Retry as before.
  - Pre-existing failures found on `main` (`da2e83b`) and fixed:
    - `private_message_list_browser.mjs`: the history-sync 503 check reloaded but kept the shared pacing record in `localStorage`, so the client stayed `waiting`; it now clears `forum_history_pacing:*` before the reload.
    - `private_message_chat_recovery.mjs`, `private_message_list_browser.mjs`, `private_message_unavailable.mjs`: a signature by a key the sender hasn't approved now names the key (`private_message_reader.js`); the checks accept that wording.
- Verification:
  - `node tests/browser/private_message_list_browser.mjs` (Chromium 1243 via `CHROMIUM_PATH` default path): every check through `checkSeenRecovery` passes, including `checkUnreadApi`, `checkUnreadIndicators`, `checkSeenWindows`.
  - `node tests/browser/inbox_unread.mjs`, `node tests/browser/nav_unread_outline.mjs`: pass.
- Notes:
  - **Not fixed, pre-existing:** `checkUnavailable` and `checkUnavailableRecovery` fail on `main` too, by a varying count (2 groups on `main`, 3–4 here). Cause found: each unreadable message looks up history recovery, the client paces those at 14 per 10 s, and `findCandidate` waits for its turn only once, so some of 20 or 50 unreadable messages show "History synchronization could not be loaded" instead of joining the group. Letting the lookup wait up to 30 s fixed `checkUnavailable` but made the 50-message history load take over 30 s, so it was reverted: how history recovery should pace many unreadable messages is a product choice for its own cycle. Logged in the follow-up checklist. The checks after it in the same script (`checkUnavailableSeen`, `checkUnavailableBoundaries`, the feature-flag checks) did not run.
- Estimate details: revised understanding, not scope: the pre-existing failures took most of the stage.

**Retrospective stage work: 0.25** — over the 0.10 estimate because of the pre-existing failures.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
