> **Feature plan:** [Step 1](./slow_reaction_step1_solution_assessment.md) · [Step 2](./slow_reaction_step2_feature_description.md) · [Step 3](./slow_reaction_step3_development_plan.md) · [Step 4](./slow_reaction_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./slow_reaction_debug_log.md))

Status: Approved Step 3, 2026-12-20. Built on Approved Step 2, commit ab6523ffa.

# Step 3: Development Plan — calm slow reactions

Storage changes: none

_2026-12-20: Storage changes line added after approval (missed when written); no change to the plan._

## Concepts touched

Reaction, Outbox item, status line, failure details. No inventory changes planned; Stage 2 checks whether "Outbox item" needs a line on in-page ownership.

## Completion Contract

- Entry: tapping like or another reaction button on a thread, post card or qdb vote card.
- Outcome: with a slow or stalled server, the button shows applied right away, a muted "Sending…" appears within about two seconds, and it clears once the server or the Outbox records the reaction. No red.
- Recovery: a refusal still turns the button back and shows red with Details; Tools → Outbox lists anything still waiting.
- Deployment: deployed to zenmemes.com with Deploy now; checked on Ilya's iPhone.
- Release: PR merged, deployed, iPhone check passed.

## Key Risks

- **High risk:** double sending. Today an Outbox pass treats any item in "sending" as cut off when it holds the delivery lock, so a pass started on the same page (another retry, coming back online) could resend a reaction whose first request is still running. Keeping that request alive longer widens the window. Validation: a test with a slow first request and an Outbox pass started meanwhile. Mitigation: Stage 2 marks the in-flight item as owned by the sending page so the pass skips it. The server already answers "Already liked" for a repeat like from the same identity, which limits the damage for likes but not for every state mark.
- A request kept running holds the one-at-a-time send chain, so a second tap waits behind it. Mitigation: the second tap gets the same quiet "Sending…" after two seconds, and the background request has a limit (about 60 seconds) before the Outbox takes over.
- Pages without the Outbox keep today's behaviour (wait, then report the real outcome), since nothing can resend for them.

## Stage 1 — Quiet pending note

- Goal: a reaction saved to the Outbox after a failed send shows a short muted "Sending…", not the red message.
- Dependencies: none.
- Expected changes: a "pending" kind for the reaction status line in muted colour (thread/post feedback and the qdb card feedback, including the qdb theme); the two catch blocks in `thread_reactions.js` use it with short wording; the Outbox notice text shortened to match; Details stays available behind the note. When the Outbox sends it, the note clears or shows the usual short confirmation. Red stays for refusals.
- Verification approach: update `ReactionOutboxTest` and `ReactionSendOrderTest` (they assert the old wording) to check the pending kind and short text for timeout, unreachable and busy cases; check a refusal still uses red; smoke set.
- Risks or open questions: wording "Sending…" vs "Will send shortly" (default "Sending…" unless you prefer otherwise).
- Canonical components/API contracts touched: `setFeedback`, `outboxNoticeLabel`, `addOutboxNotice` in `public/assets/thread_reactions.js`; `ForumFailureDetails` reused as is; status line rules in `content-interactions.css`, `site.css`, `theme-qdb.css`, using existing muted colour variables.

## Stage 2 — The tap never waits

- Goal: after about two seconds with no answer, switch to the Stage 1 pending note while the request keeps going.
- Dependencies: Stage 1.
- Expected changes: a short "quiet after" timer beside the existing send; the abort limit raised from 20 seconds to about 60; a late success clears the note and settles the Outbox item once; a late failure hands over to the Outbox without changing what the reader sees. The in-flight Outbox item is marked as owned by the sending page (released on answer, give-up or page close) and the Outbox pass skips owned items. No change for pages without the Outbox.
- Verification approach: tests with a fetch that answers after 3 and after 70 seconds (fake timers): pending shown by about 2 s, no red, one item settled, no resend; a test that starts an Outbox pass while the first request is in flight and checks it is not sent twice; second-tap ordering test still passes.
- Risks or open questions:
  - Impact: double sending (see Key Risks).
  - Early warning / validation: the concurrent-pass test, written first.
  - Mitigation: page ownership of the in-flight item.
- Canonical components/API contracts touched: `sendReactionNow` / `submitReaction` and the reaction click handlers in `thread_reactions.js`; `processQueuedOutbox` eligibility in `public/assets/outbox_sender.js`; Outbox item states unchanged.

## Stage 3 — Replay the reported case and ship

- Goal: show that the screenshot's case no longer happens, on the phone where it happened.
- Dependencies: Stages 1–2.
- Expected changes: none beyond fixes the replay finds; Step 4 summary; PR.
- Verification approach: local server in a phone-sized browser with the reaction endpoints held 25 seconds by the test browser: heart fills, "Sending…" within about three seconds, clears, one record. Then a forced refusal shows red. After merge and deploy, a like on Ilya's iPhone on zenmemes.com behaves normally; the slow case on the iPhone is replayed if a way to slow prod safely is available, otherwise recorded as pending with the local evidence.
- Risks or open questions: prod can't be slowed on demand; the iPhone slow-case check may stay pending.
- Canonical components/API contracts touched: none new.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
