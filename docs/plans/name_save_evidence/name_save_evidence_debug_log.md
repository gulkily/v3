# name_save_evidence debug log

## 2026-12-16T07:30Z — One-shot closeout
Attribution: Claude · Model: claude-opus-5-5

**Necessary/useful instructions**
- registration_speed's Step 2 requirement "timings in the result": the `Server-Timing` header is what located the 5 s. Retain.
- AGENTS.md "follow-up changes after a PR": new branch from fresh `origin/main`, new PR. Retain.

**Redundant/unnecessary instructions**
- None noted.

**Inapplicable instructions**
- Schema checkpoints (no storage change), UI copy, navigation icons.

**Uncertain assessments**
- The equality tests showed evidence doesn't change on a rename for the cases tested; `buildIndexedEvidence()` was read to confirm no username enters it. A future change that puts a name into indexed evidence would need the call back; the new rewrite-count assertion would then fail and point here.
