> **Feature plan:** [Step 1](./toy_discuss_step1_solution_assessment.md) · [Step 2](./toy_discuss_step2_feature_description.md) · [Step 3](./toy_discuss_step3_development_plan.md) · [Step 4](./toy_discuss_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `v3/toy_discuss` (standing P2 enrollment) · [ledger](../effort_ledger/toy_discuss.md)
Extended estimates: enabled

Status: Step 4 in progress on `feat/toy-discuss`. Step 3 approved 2026-12-28, commit `56bd29a67`.

Feedback item: PF-20261226-F02

**Cycle estimate: 0.55**

# Step 4: Implementation Summary: write about a toy, into its thread

Storage changes: none.

Entry projection, 2026-12-28 UTC: 0.55 reaffirmed from Step 3. Stage scopes and estimates are the approved plan's.

## Stage 1 - Can a toy's page post without leaving?

**Original estimate: 0.08**

- Changes: none kept. A trial reply form on the toy page, with the form's last step changed to ask the page first.
- Verification: Chromium and WebKit, automatic guest keys on and off. A guest's first post, a second one right after, a post written offline, a first-ever post written offline, and a post the server didn't answer and that was sent again. Each was in the repository exactly once, and the toy never restarted.
- Notes:
  - Decision: the reply form stays as it is, and announces a finished post. A page that takes the announcement keeps its reader.
  - A guest's post does wait in the Outbox, so Step 2's recovery wording was too cautious.
  - WebKit with automatic guest keys off stopped on a fault in the trial script, not the page; that combination is covered again in Stage 4.
- Estimate details: original scope unchanged; no revisions.

**Retrospective: 0.07**

## Stage 2 - A thread for each toy, and Discuss

**Original estimate: 0.12**

- Changes:
  - `ToyThread` finds the thread an operator tagged `#toy-<name>`, through `SiteChosenThread`, with no fallback.
  - The Toys page shows "Discuss (12)", or for an operator "Start its thread", which opens New post with the title and tag filled in.
- Verification: `ToyThreadTest` (nobody's tag, someone else's, an operator's in an opening post, a newer one; both states of the page), with `ToysPageTest`, `ReportThreadTest` and the smoke set: 544 passed. A retracted thread is covered by `SiteChosenThread`'s own rule, not by a new test.
- Notes: the same page still goes to everyone; the operator's link is hidden before paint, as Update is.
- Estimate details: original scope unchanged; no revisions.

**Retrospective: 0.08**
