> **Feature plan:** [Step 1](./slow_reaction_step1_solution_assessment.md) · [Step 2](./slow_reaction_step2_feature_description.md) · [Step 3](./slow_reaction_step3_development_plan.md) · [Step 4](./slow_reaction_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./slow_reaction_debug_log.md))

Status: Approved Step 2, 2026-12-20. Built on Approved Step 1 (Option B), commit 46cd14bc0.

# Step 2: Feature Description — calm slow reactions

## Problem

When the server is slow to record a like or other reaction, the reader waits up to 20 seconds on "Saving tag…" and then gets a long red error, even though the Outbox kept the reaction and will send it again.

## User stories

- As a reader, I want a like to look done the moment I tap it, so that a slow server doesn't make me wait.
- As a reader, I want a pending send to look calm and short, so that the page doesn't tell me something went wrong when nothing did.
- As a reader who wants to know more, I want Details still one tap away, so that I can see what the server did.
- As an operator, I want red kept for real refusals, so that red still means "look at this".

## Core requirements

- After about two seconds with no answer, a reaction that is safely in the Outbox shows a quiet pending note ("Sending…") in muted colour, never red. The button stays applied and the count doesn't change back.
- The request keeps going in the background instead of being cut off at 20 seconds. A late answer clears the note; it never shows an error.
- If the request does fail and the Outbox takes over, the note stays the same quiet "Sending…". When the Outbox sends it, the note clears (or briefly shows the usual confirmation).
- A reaction is recorded once: a late answer and an Outbox resend never both count.
- Red stays for refusals the Outbox can't fix, and for pages where the Outbox isn't available.

## Delivery scope

- Work type: application change. Reactions only (thread and post reactions, including qdb vote cards that share the same code); replies, pledges and claims are out of scope.

## Completion boundary

- Entry: tapping like (or another reaction button) on a thread or post card.
- End to end: with a slow or stalled server, the reader sees the applied button and "Sending…" within about two seconds, then the note clears once the server or the Outbox records it.
- Recovery: a refusal still shows red with Details; Tools → Outbox still lists anything waiting.
- Release: merged and deployed to zenmemes.com.

## Known user or environment

Ilya, on zenmemes.com, iPhone. The mismatch: a slow like showed the red message in the screenshot. Next action unaided: none needed; the note clears by itself, and Tools → Outbox shows anything still waiting. Evidence: the same tap against a deliberately slowed server shows the quiet note and no red, checked on a phone-sized browser and then on his iPhone after deploy.

## Risks

- Double recording if a late answer and an Outbox resend both land. Validate first in Step 3 by tracing how the Outbox item is settled today; mitigate by settling the item from whichever answer arrives first.
- Pages without the Outbox (storage unavailable) can't promise a resend. Mitigate by keeping today's behaviour there: wait, then report the real outcome.
- A request left running longer could hold the server's one-write-at-a-time chain and delay a second tap. Check how the send chain waits before choosing the background limit.

## Shared component inventory

- `public/assets/thread_reactions.js`: `setFeedback`, `addOutboxNotice` / `settleOutboxNotices`, `settleReaction`, `submitReactionNow` (the 20-second timeout), and the two catch blocks that build the red message. Extend, no new component.
- `public/assets/failure_details.js` (`ForumFailureDetails`): keeps supplying the Details text; reused as is.
- `public/assets/outbox_sender.js`, `outbox_store.js`: Outbox states and resend; reused, no new states.
- `public/assets/content-interactions.css` and the qdb card rules in `site.css` / `theme-qdb.css`: status line colours by `data-kind`; add a pending kind using existing muted colour variables.
- `public/assets/browser_signing.js`: the offline reply's calm "Saved on this device" wording is the tone to match.

## Concepts touched

Reaction, Outbox item, status line, failure details. No inventory changes.

## User flow

1. Reader taps the heart; it fills and the count goes up.
2. The server is slow; after about two seconds a muted "Sending…" appears beside it.
3. The server (or later the Outbox) records it; the note clears.
4. If the server refuses it, the heart goes back and a red message with Details explains why.

## Success criteria

- With the server held for 25 seconds, no red text appears and "Sending…" shows within about three seconds of the tap.
- The reaction is recorded exactly once in that case.
- A forced refusal still shows red with Details.
- Focused reaction and Outbox tests pass, including updated `ReactionOutboxTest` and `ReactionSendOrderTest`.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
