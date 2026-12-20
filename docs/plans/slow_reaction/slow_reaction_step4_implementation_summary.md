> **Feature plan:** [Step 1](./slow_reaction_step1_solution_assessment.md) · [Step 2](./slow_reaction_step2_feature_description.md) · [Step 3](./slow_reaction_step3_development_plan.md) · [Step 4](./slow_reaction_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./slow_reaction_debug_log.md))

# Step 4: Implementation Summary — calm slow reactions

Planning commits verified on `feat/slow-reaction`: Step 1 `46cd14bc0`, Step 2 `ab6523ffa`, Step 3 `5f8bc7a99`.

## Stage 1 - Quiet pending note

- Status: complete
- Changes:
  - `public/assets/thread_reactions.js`: a reaction that lands in the Outbox after a failed send now shows "Sending…" with status kind `pending`; the reason (slow, unreachable, busy) and "Saved in your Outbox…" moved into Details. The Outbox notice that outlives later messages is the same short "Sending…". Refusals keep the red `error` kind and their message.
  - `content-interactions.css`, `site.css`: `pending` kind in `--ink-soft` for thread/post and qdb card feedback. `theme-qdb.css`: pending notes truncate on one line like routine status.
  - `tests/ReactionOutboxTest.php`, `tests/ReactionSendOrderTest.php`: assert the short text and `pending` kind for timeout, unreachable and busy; assert a refusal stays `error`. Renamed `testTimedOutLikeSaysTheServerWasSlow` to `testTimedOutLikeShowsAQuietPendingNote`.
- Verification:
  - passed: `./v3 test --smoke ReactionOutboxTest ReactionSendOrderTest FailureDetailsTest` (539 run, 539 passed). Full suite not run.
  - pending: visual check in a browser (Stage 3).
- Notes: wording "Sending…" as planned.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*

## Stage 2 - The tap never waits

- Status: complete
- Changes:
  - `public/assets/thread_reactions.js`: with no answer after 2 s, a reaction that is in the Outbox shows "Sending…" (`pending`) while its request keeps going; the request's abort limit is now 60 s (was 20 s), after which the Outbox takes over as before. A late success shows the usual confirmation and removes the Outbox item once. While its own request runs, the page holds a Web Lock named `forum-outbox-in-flight:<item id>`.
  - `public/assets/outbox_sender.js`: an Outbox pass skips a "sending" item whose in-flight lock is held (this page or another tab), so it is not taken for an interrupted send and sent twice. Without Web Locks the existing 120 s stale window still covers the 60 s request.
  - `tests/ReactionOutboxTest.php`: `testSlowAnswerTurnsQuietAfterTwoSecondsAndClearsWhenItLands`, `testOutboxPassLeavesALikeWhoseRequestIsStillRunning`, with a stepping harness (`clickLikeSlowly`). `tests/ReactionSendOrderTest.php`: harness follows the 60 s abort timer.
- Verification:
  - passed: `./v3 test --smoke ReactionOutboxTest ReactionSendOrderTest` (537 run, 537 passed). Full suite not run.
  - passed: the in-flight test fails against the previous `outbox_sender.js` (the pass resent the running like and never finished), and passes with the change.
- Notes:
  - Found while testing: Node 22 has a read-only global `navigator`, so `global.navigator = …` in these harnesses is silently ignored; the new harness uses `Object.defineProperty`. The older harnesses only need `onLine` and are unaffected.
  - Pages without the Outbox get no quiet timer and keep waiting for the real outcome, as planned.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
