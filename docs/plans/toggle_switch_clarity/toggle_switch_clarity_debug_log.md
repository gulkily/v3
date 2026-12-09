# Toggle switch clarity debug log

## 2026-12-09T02:41Z One-shot completion

Debug enabled by the project marker (`.railspike_debug_on`); one-shot cycle implemented and verified locally, PR and thread reply pending.

### Necessary/useful instructions

- `docs/railspike/docs/workflow/one_shot.md`, Execution and evidence: requiring the browser test to compute contrast in every theme and palette instead of trusting that "ink on page" reads well caught nothing here (all 40 cases pass at 3:1), but it is the check that would have caught a faint theme, so retain it.
- `docs/agents/thread_to_pr.md`, step 5: "Replay the reported condition when it is a bug" made the LCD/amber composer switch the acceptance case, not the feature-flag page where the worse defect (the hidden on fill) was found. Retain; it kept the fix tied to the requester's crops.
- `docs/agents/thread_to_pr.md`, step 6: the item's `Workflow: blocked` and `Evidence: locally-verified` values are defined here, so the feedback item needed no guessing. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- `docs/railspike/docs/workflow/one_shot.md`, Study and debug state: the staged-cycle debug-link cadence (one link per Step 1–4 handoff) does not apply; the record carries the single debug link.
- `docs/agents/thread_to_pr.md`, step 7's `--report-thread`: not used unless a write fails.

### Uncertain assessments

- The procedure's PR template says to open the PR as a draft when something material is unverified. Nothing here is material beyond the full suite, which the procedure itself excludes from the required checks, so the PR opens ready for review; if the maintainer prefers drafts for any agent PR, that preference is not recorded anywhere I found.
