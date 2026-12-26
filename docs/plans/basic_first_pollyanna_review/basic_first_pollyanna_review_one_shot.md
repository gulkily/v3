# Basic-first: Pollyanna review

Cycle: `v3/basic_first_pollyanna_review`; Mode: one-shot. [Plans](../README.md) · [Basic-first checklist](../basic_first_checklist.md)
Debug mode: enabled by the repository marker. [Debug log](basic_first_pollyanna_review_debug_log.md)
Effort study: `railspike-effort`, standing P2, R1. [Cycle ledger](../effort_ledger/basic_first_pollyanna_review.md)
Extended estimates: enabled. No alternatives or work units.

**Cycle estimate: 0.10**

Storage changes: none

Status: written; next permitted action: maintainer review of the PR.

Original request: "can you please review pollyanna for any more ideas" (2026-12-24), about the basic-first epic.
Authorization: Claude reported the findings and asked: "Want me to add these to the basic-first checklist under their items and open a PR?" The maintainer answered "yes, please" (2026-12-26). Excluded: approving or starting any item, application changes, merging.
Outcome and work type: documentation only. Each checklist item lists the Pollyanna ideas and IE6 hazards that apply to it. Allowed paths: `docs/plans/basic_first_checklist.md`, this folder, the plans index and the ledger.

Approach and risks: add short notes under the existing items; renumber and delete nothing. Risk: a note could read as a decision. Each addition is labeled a finding or a suggestion, and choices go to Open questions.
Reuse decisions: the existing checklist; no new artifact type.
Completion conditions: a session that starts any item finds its notes in the checklist, with source paths.
Concepts touched: none.
Verification and recovery plan: check links, cited paths and changed files. Runtime checks are inapplicable. Recovery: revert the commits.
Starting revision and branch: `ae8ade8`, `docs/basic_first_pollyanna_review`. Pollyanna read at `7a5666d`.
Planning commit: `4ae1e9a15e443613761d54ec66b2aa2d98241540`.

## Dated history

- 2026-12-26: Notes added under items 1, 2 and 4–8. Item 3 had no finding. Open question 4 added, about liking. No item was renumbered, removed or re-estimated.
- 2026-12-26: Two item 1 hazards (the `onload` switch and the ungated stylesheets) came from the same session's look at `templates/layout.php`, before the Pollyanna reading.
- 2026-12-26: Left out: Mosaic and Netscape workarounds, which the checklist keeps under "Later, not planned".

## Verification and closeout

- Relative links in the changed files resolve. Cited v3 paths exist at `ae8ade8`, and cited Pollyanna paths at `7a5666d`.
- Only the allowed documentation paths changed. Runtime checks inapplicable; no tests run.
- Limitation: every IE6 statement comes from reading code or general knowledge. None was tested in IE6.
- Study closeout: 0.10 stands. Not measured labor.

Commit and publication: completion commit reference pending in this record. Maintainer acceptance and merge pending.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
