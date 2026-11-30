# Basic-first: signal page direction

Cycle: `v3/basic_first_signal_direction`. Mode: one-shot. [Plans](../README.md) · [Basic-first checklist](../basic_first_checklist.md)
Debug mode: enabled by the repository marker. [Debug log](basic_first_signal_direction_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/basic_first_signal_direction.md)

**Cycle estimate: unavailable. No verified R1 estimate was captured at intake.**

Status: planned; next permitted action: update the checklist.

Original request: Ilya by voice, 2026-11-30, asked about the waiting IE6 plan (`basic_first_gate` Step 1, which recommended IE conditional comments): "I think when you first visit the site, you should get the plain theme that has only the very basics... it announces and presents itself as a signal test page to make sure you can access the site and then you immediately upgrade to an enhanced version... it makes an intelligent choice based on what it thinks the client is, and makes it easy to change that choice... easy for a non-technical user to select." Then: "yes, to the epic... if you look at how Pollyanna handles all this stuff, there's very little, if any, browser specific hackery. We want to avoid that as much as possible."
Authorization: that request, 2026-11-30: record the direction in the existing basic-first epic. Documentation only, through an open PR. Excluded: approving or changing any item's Step 1, implementation, merging.
Outcome and work type: documentation only. The checklist records the new direction, answers open question 2, adds the signal page as a new item and reframes item 6. Allowed paths: `docs/plans/basic_first_checklist.md`, this folder, the plans index and the ledger.

Approach and risks: record Ilya's words as decisions and a replan, keeping every existing item (no renumbering, nothing deleted). Risk: the uncommitted `basic_first_gate` Step 1 draft in another session recommends conditional comments; the checklist now says to avoid browser-specific hacks, so that draft needs revising before approval. Flag it in Resume here.
Reuse decisions: the existing checklist and its template; no new artifact type.
Completion conditions: the checklist shows the direction, the new item 8 and the answered question, and links back here.
Concepts touched: none.
Verification and recovery plan: link checks; runtime checks inapplicable.
Starting revision and branch: `3b241093816442fb200c5da8454d557f26353ea1`, `docs/basic_first_signal_page`.
Planning commit: pending.

*— Claude · 2026-11-30 UTC*
