# Restored reply checks the server first — one-shot

Cycle: `v3/reply_restore_confirm`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](reply_restore_confirm_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/reply_restore_confirm`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/reply_restore_confirm.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.05**

Status: implemented; PR open. Next: merge and deploy, on the maintainer's word; then check on zenmemes.com.

## Request and authorization

The maintainer, 2027-01-01 02:55 ET, with a screenshot of zenmemes.com: "please look into how this happened when i clicked send and then closed the window and then reopened it". The screenshot shows his posted reply "cool idea here" and, under it, a second card with the same text, "Not confirmed. Check and retry." and a Retry button. After the diagnosis, 02:59 ET: "railspike the fix please". Authorizes a one-shot to a PR. Merging and deploying wait for his word.

Follows [reply_continuation](../reply_continuation/reply_continuation_step4_implementation_summary.md) and [reply_retry_details](../reply_retry_details/reply_retry_details_one_shot.md).

Feedback item: none matches.

## Diagnosis

`public/assets/reply_continuation.js` saves a reply in the browser as `pending`, saves it again with its prepared post ID, then asks the server to finalize it. The window closed after the server accepted the post and before the page recorded the answer. On reopening:

- The restore loop draws every saved reply for the thread and never asks the server.
- The duplicate check looks only at `item.result.postId`. This reply has no `result`, only `item.delivery.prepared.postId`, so its card is drawn under the real post.
- A `pending` reply with no error shows "Not confirmed. Check and retry."

Retry was already safe: it asks the server first and sends nothing when the post exists.

## Outcome and work type

Application change, reply recovery only. When a page opens with a saved reply that was prepared and not recorded as accepted:

1. If the page already shows the post with the prepared ID, the reply is recorded as accepted and no card is drawn.
2. Otherwise the card is drawn with "Checking…" and the page reads `/api/get_post` once. If the post exists, the card becomes the posted reply. If it does not, or the read fails or takes over 10 seconds, the card shows what it shows today, with Retry.

The page still never sends a reply by itself. A reply saved before it was prepared has nothing to check and is unchanged.

Storage changes: none.

Feature flag: none. This corrects existing recovery and adds no feature.

Excluded: the wording of "Not confirmed. Check and retry.", removing accepted replies from browser storage, new-thread and Forte compose.

## Reuse decisions

- `api.confirm` in `public/assets/browser_signing.js`, the read Retry already makes. Extended with a 10-second limit that names the step.
- `transmit` and `deliver` in `reply_continuation.js`, with their per-reply browser lock, take a check-only mode. No second recovery path.
- "Checking…" is the status the message conversation already uses (`private_message_conversation.js`).

## Risks

- A check that marks a reply accepted by mistake would hide an unsent reply. `api.confirm` compares post ID, thread ID and body with the server record; a mismatch keeps the card.
- Two tabs may check the same reply. The existing lock and the reload under it cover this.
- A pre-built (high-traffic) thread page may not show the post yet. The server read covers it; the card then becomes the posted reply through the existing render path.
- A failed check must not turn a `pending` reply into a `failed` one with a network error it did not have. Check-only mode leaves the saved reply as it was.

## Concepts touched

Reply continuation: changed (restore now reconciles). `docs/concepts/` has no entry that names it, so none was edited.

## Completion conditions

Send a reply, lose the server's answer, reopen the thread: one post, no second card, no Retry needed, no second finalize request. With the post missing from the page HTML, the card shows "Checking…" and settles by itself. With the server unreachable, the card and Retry remain.

## Verification plan

`tests/browser/reply_continuation.mjs` in Chrome, with the lost-response case changed to expect no Retry and new cases for the server read and the failed read. Smoke set. Full suite not run. The maintainer's exact condition (window closed mid-request on his device) is replayed as a lost finalize answer plus reload, not on his device.

Starting revision: `b6157c8` (`main`); branch `fix/reply-restore-confirm`.
Planning commit: `6eb3fd2`.

## Study history

2027-01-01T08:05Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.05**.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*

- Closeout: retrospective scope assessment **0.08**; the three stale browser tests were not in the intake. Maintainer judgment pending.

## Execution history

2027-01-01, all on branch `fix/reply-restore-confirm`:

- `reply_continuation.js`, `render`: a saved reply that is not accepted and whose prepared post ID is on the page is recorded as accepted and gets no card. Its stored image, if any, is cleared as on a normal accept.
- `reply_continuation.js`, `transmit` and `deliver`: a check-only mode. It reads the server and returns without sending when the post is absent. A failed check leaves the saved reply untouched. The card says "Checking…" and hides Retry while it runs.
- `reply_continuation.js`, restore loop: each restored reply that has a prepared ID and is not accepted runs the check once.
- `browser_signing.js`, `confirm`: a 10-second limit, "Checking this reply took too long. Retry."
- `tests/browser/reply_continuation.mjs`: the two lost-answer cases now expect no card and no Retry after reload. New cases: window closed while the server answers (the reported case), a page that does not show the post yet, and an unreachable server.
- Discovery: when a page closes mid-request, its script sometimes still runs and saves the reply as `failed` with "Failed to fetch"; sometimes it does not and the reply stays `pending`. Both restore the same way now. The maintainer saw the `pending` form.
- Corrections to tests that already failed on `b6157c8`, fixed here under the project rule:
  - `reply_continuation.mjs`, `reply_viewport_flow.mjs`, `reply_compose_focus.mjs`: `[data-reply-state="failed"] button` matched both Copy (added by reply_retry_details) and Retry. They now select the card's own button.
  - `reply_compose_focus.mjs`: expected one `summary` in the composer; it has three since Options and the location help arrived. It now checks that no other disclosure is present.
  - `reply_viewport_flow.mjs`: focused the Reply link inside the closed post menu. It opens the menu first.

Enhancement requests: none.

## Verification

- Chrome: `reply_continuation.mjs`, `reply_full_card.mjs`, `reply_compose_focus.mjs`, `reply_viewport_flow.mjs` pass. The closed-window case ends with one post, no card, no "Not confirmed", zero repeat finalize requests.
- `./v3 test --smoke`: 543 run, 543 passed.
- Reported condition: replayed as a lost finalize answer plus reload in headless Chrome. Not replayed on the maintainer's device or on zenmemes.com.
- Not checked: Firefox, WebKit, a physical phone, a real pre-built (high-traffic) page, two tabs checking the same restored reply. Full suite not run.

## Outcome

Delivered as planned. Left as they were: the "Not confirmed. Check and retry." wording, the raw "Failed to fetch" a closing page can save, accepted replies staying in browser storage.

## Final review

Diff read: five files under `public/assets/` and `tests/browser/` plus this cycle's records. One recovery path, no duplicate of Retry's logic. No storage, schema or flag change.

Commits: planning `6eb3fd2`; completion pending (reported in the PR). Not merged, not deployed.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
