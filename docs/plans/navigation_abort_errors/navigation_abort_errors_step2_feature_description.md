> **Feature plan:** [Step 1](./navigation_abort_errors_step1_solution_assessment.md) · [Step 2](./navigation_abort_errors_step2_feature_description.md) · [Step 3](./navigation_abort_errors_step3_development_plan.md) · [Step 4](./navigation_abort_errors_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/navigation_abort_errors; ledger [`docs/plans/effort_ledger/navigation_abort_errors.md`](../effort_ledger/navigation_abort_errors.md); standing P2 enrollment
Extended estimates: enabled
Approved Step 1: `ef3d0cd` (Option B with C's wrapper prepared)
Status: Step 2 written 2026-12-14; approved 2026-12-14 ("approved step 2")

**Cycle estimate: 0.60**

# Step 2: Feature Description — errors flashed while leaving a Messages page

Storage changes: none

## Problem

In Firefox, clicking a link while a Messages page is still waiting on a background request shows a false error ("Couldn't check for new messages", "Couldn't mark this conversation as seen") until the next page arrives. Each script handles request failures on its own, so the fix would otherwise be copied into every page.

## User stories

- As a member moving between Messages pages, I want no error for a request my own click cut off, so that the site doesn't look broken.
- As a member on a flaky connection, I want a background check to try again once by itself before telling me it failed.
- As a member whose request really failed, I still want the error, its Retry and its Details.
- As a member who pressed Send, I want my message never sent twice by a hidden retry.
- As the next contributor, I want one way to make background requests so that the rest of the site can move onto it.

## Core requirements

1. One shared request helper, loaded on every page, knows when the page is leaving: a same-tab link click or form submit starts it; a click that opens a new tab or window, a cancelled load, or the page coming back (`pageshow`) ends it. No `beforeunload` listener (it would stop Firefox's back/forward cache).
2. A failure that happens while the page is leaving is marked quiet, and callers show nothing for it.
3. Requests are labelled background or user action. A background request that gets no answer retries once, quietly, before failing. A user action is never retried.
4. Every Messages request moves onto the helper through the existing `ForumPrivateMessageAvailability.request`, so the messaging-disabled handling stays where it is. The unread count, seen mark, list load, history load and previews show nothing for quiet failures. The Unread nav count (`inbox_unread.js`) moves too, since it is the same kind of check on the same pages.
5. Real failures look as they do now: same words, same Retry, same Details.

## Delivery scope

- Work type: application change.
- In scope: the helper, its tests and concept entry; Messages scripts and `inbox_unread.js` adopting it.
- Out of scope: the other 40-odd scripts that call `fetch` (Tools, Open Beside, reply continuation, deploy prompt and so on). They are listed, grouped, in a follow-up checklist, and the cycle closes with a handoff prompt for the cycle that moves them.

## Completion boundary

- Entry: any Messages page (list or conversation), reached from the navbar or a row.
- Outcome: clicking away mid-request shows no error; real failures still show.
- Recovery: a real failure keeps today's Retry. If the page was marked leaving but stays (the load was cancelled), the next background check runs normally, so a missed error comes back on its own.
- Release: merged, deployed to zenmemes.com, and checked by Ilya in Firefox.

## Known user and environment

Ilya, in desktop Firefox on zenmemes.com, from the Messages nav link. Failure to handle: the false error during the load of the next page. Unaided action: none needed; the next page replaces the old one. He verifies by repeating his two clicks (list to conversation and back) with no error showing. Evidence: a browser check that cancels requests at navigation start as Firefox does, plus his replay in Firefox. A Chromium-only pass does not satisfy this, since Chromium doesn't cancel early.

## Risks

- **Marking a page leaving when it isn't** (a link handled by a script, a download link, a Ctrl-click). Impact: a real error hidden. Validate in the browser checks with those three links. Mitigation: start leaving only for plain same-tab clicks no script cancelled; end it when nothing has unloaded after a few seconds.
- **The retry repeats a write.** Impact: a duplicate. Mitigation: only background requests retry; the seen mark is safe to repeat; Send is a user action.
- **Reproducing Firefox in tests.** Only Chromium is installed. Mitigation: the browser check aborts in-flight requests on navigation start itself; Ilya's Firefox replay is the release check. Ilya's console capture (`NS_BINDING_ABORTED`) would confirm the cause early.

## Shared component inventory

- `public/assets/failure_details.js` (`network`, `message`, `networkDetails`): reuse for spotting "no answer" failures; the helper doesn't reword anything itself.
- `public/assets/private_message_availability.js` (`request`): keep as the Messages entry point; it calls the helper underneath.
- `pagehide` handlers in the Messages scripts and `inbox_unread.js`: keep; they still drop late results after the page is gone.
- `TemplateRenderer.php` (`FAILURE_DETAILS_SCRIPT_PATH`, loaded on every page): load the helper the same way.
- `tests/FailureDetailsTest.php`: pattern for the helper's unit test. `tests/browser/private_message_seen_recovery.mjs`, `private_message_unread_ui.mjs`, `inbox_unread.mjs`: extend with the leaving journey.
- New: the helper. Nothing in the repo tracks a page that is leaving or retries background requests.

## Concepts touched

*Background request* (new: proposed concept entry `docs/concepts/background_request.md`); [failure details](../../concepts/failure_details.md) (used, source list notes the helper); [caught-up mark](../../concepts/caught_up_mark.md) (used unchanged).

## User flow

1. Ilya opens Messages. The unread check starts.
2. Before it answers, he clicks a conversation. Firefox cancels the check; the list shows no error while the conversation loads.
3. In the conversation, the seen mark starts. He clicks back to Messages before it answers. No error shows.
4. Later the server is down. The unread check retries once, then shows "Couldn't check for new messages. Retry" as today.

## Success criteria

- In the browser check, aborting requests at navigation start leaves no error text on Messages pages, for the unread count, seen mark, list load, history load and Unread nav.
- A real failure (server error, or no answer twice) shows today's message and Retry.
- Send is requested once even when the network fails.
- Existing Messages browser checks pass.
- Ilya's Firefox replay of his two clicks shows no error.
- The follow-up checklist lists every other `fetch` caller, and the handoff prompt is delivered.

## Effort snapshot

Study `railspike-effort`, cycle `v3/navigation_abort_errors`, checkpoint Step 2 handoff, 2026-12-14 UTC, rater Claude (single, exposed to Step 1). Scope v1 from `ef3d0cd`; reference R1. **0.60**, reaffirmed: adding `inbox_unread.js` and the user-action label is understanding of the approved direction, not new scope.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
