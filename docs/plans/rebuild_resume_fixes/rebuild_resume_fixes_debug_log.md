Cycle: v3/rebuild_resume_fixes
Debug mode: enabled (project marker)

## 2026-12-06 UTC — One-shot closeout

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: implementation_standards.md, "Replay each reported failure … as acceptance evidence".
Observation: Running each new test with the fix stashed confirmed it reproduces the reviewer's failure, and exposed that the full-disk test can't tell the byte check apart from the old `false` check.
Suggestion: Retain; consider naming "fails without the fix" as the expected evidence for review-finding fixes.

Source: one_shot.md, planning commit gate.
Observation: Cheap and kept the authorization quote with the plan before any code moved.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: one_shot.md, split product/development repositories.
Observation: Single repository.
Suggestion: None.

### Uncertain assessments

Source: AGENTS.md "Follow-up changes after a PR" versus RAILSPIKE.md "Follow-up Cycles Before Merge".
Observation: AGENTS.md says follow-ups start from `origin/main` because the maintainer reviews by merging; here the PR was still open and Ilya asked for the same branch, so branch reuse applied. The two rules don't mention each other.
Suggestion: Say in AGENTS.md that an unmerged PR's branch may be reused when asked.
