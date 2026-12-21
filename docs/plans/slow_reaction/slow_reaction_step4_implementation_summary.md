> **Feature plan:** [Step 1](./slow_reaction_step1_solution_assessment.md) · [Step 2](./slow_reaction_step2_feature_description.md) · [Step 3](./slow_reaction_step3_development_plan.md) · [Step 4](./slow_reaction_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./slow_reaction_debug_log.md))

# Step 4: Implementation Summary — calm slow reactions

Storage changes: none

Feedback: PF-20261111-B07

Effort study: `v3/slow_reaction` ([ledger](../effort_ledger/slow_reaction.md)). Joined at Step 4 closeout: the cycle was not enrolled at Steps 1–3 because AGENTS.md was not read in full at the start, so those snapshots are missing, not reconstructed. Retrospective **0.35** (single Claude rater, fully exposed to the finished work, R1 yardstick); no projected total exists to compare. Maintainer judgment pending.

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

## Stage 3 - Replay the reported case and ship

- Status: local replay complete; iPhone check pending (after merge and deploy)
- Changes:
  - `tests/browser/slow_reaction.mjs`: real page scripts and IndexedDB Outbox at 390 px wide, with only `/api/apply_post_tag` faked. Holds the like 25 s, then answers; also a refusal case. `SLOW_REACTION_SHOTS=<dir>` saves screenshots.
- Verification:
  - passed: `CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/slow_reaction.mjs` — heart filled within 1 s; "Sending…" (pending, not the error colour) within 3 s; still "Sending…" at 21 s, where the old code showed the red message; "Liked." when the answer lands at 25 s; one request; Outbox empty. Refusal shows red "Post is closed." and the heart goes back.
  - passed: `./v3 test --smoke ReactionOutboxTest ReactionSendOrderTest` (Stage 2). Full suite not run.
  - pending: on Ilya's iPhone after deploy, an ordinary like behaves as before. The slow case can't be produced on zenmemes.com on demand, so the iPhone slow-case replay stays pending; the local replay above is the evidence for it.
  - inapplicable: schema, migrations, server code (none changed).
- Notes: deploy and the iPhone check follow the merge.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
