> **Feature plan:** [Step 1](./slow_reaction_step1_solution_assessment.md) · [Step 2](./slow_reaction_step2_feature_description.md) · [Step 3](./slow_reaction_step3_development_plan.md) · [Step 4](./slow_reaction_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./slow_reaction_debug_log.md))

Status: Approved Step 1 (Option B), 2026-12-20

Feedback: PF-20261111-B07 (the red message part; the server's slowness stays open)

Effort study: `v3/slow_reaction` ([ledger](../effort_ledger/slow_reaction.md)); joined late at Step 4, no Step 1–3 snapshots

_2026-12-20: `Storage changes`, `Feedback` and `Effort study` lines added after approval; they were missed when this step was written. No change to the options or the approved choice._

# Step 1: Solution Assessment — calm slow reactions

## Original Query

This message is unacceptable, it looks so bad. Let's work on what to do if this happens. I'm feeling nauseated just looking at it.

(Screenshot: a post's like button, the More button, then in red: "The server took too long to answer. Saved in your Outbox; it will be sent automatically. details")

## Understood Intent

A like (or any reaction) waited on a slow server. Nothing was lost: the Outbox has it and will resend it, and the heart already shows as liked. But the page says so as a long red error, after up to 20 seconds of "Saving tag…". The goal is that a slow server costs the reader nothing they can see beyond a small, calm sign that a send is still pending.

## Problem

A queued, safe reaction is shown as a failure: red, wordy, and only after a 20-second wait.

## Concepts touched

Reaction, Outbox item, status line, failure details.

## Option A — Calm wording only

Storage changes: none

When the reaction is saved to the Outbox, show it as pending instead of an error: muted colour, a few words ("Sending…"), Details still one tap away. Red is kept for a refusal the Outbox can't fix. Once the Outbox sends it, the note goes away.

- Smallest change; matches how an offline reply already says "Saved on this device" in calm colours
- The 20-second wait on "Saving tag…" stays

## Option B — Calm wording, and the tap never waits (recommended)

Storage changes: none

Option A, plus the tap stops waiting on the server. After a short wait (about two seconds) with no answer, the page switches to the same quiet pending state while the request keeps going in the background, instead of giving up at 20 seconds. If the server answers late, the note just clears. This follows the device-first stance: a tap is answered from the device.

- Removes both the red message and the long wait
- The heart and count never flicker back
- Slightly more to get right: a late answer and an Outbox resend must not both count

## Option C — One shared "waiting to send" sign

Storage changes: none

Option B, but posts show no per-post words at all: a tiny mark on the heart, and one indicator in the header (beside the offline airplane) counting everything in the Outbox, opening Tools → Outbox. Replies, pledges and claims could use it too.

- Cleanest page; one place to look
- Bigger: touches the header and several actions, so better as its own later cycle

## Recommendation

Option B. It fixes what you saw in one small, releasable slice (reactions only) and leaves Option C as a follow-up cycle if the per-post note still feels like too much. Why the server took over 20 seconds to record a like is a separate question; it goes to the backlog rather than into this cycle.

## Enhancement Requests

- Server took more than 20 seconds to record a like: investigate separately (backlog).

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
