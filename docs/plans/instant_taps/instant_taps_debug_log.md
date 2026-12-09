# instant_taps debug log

## 2026-12-09 UTC — Step 1

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

- `step1_solution_assessment.md`, Original Query rule ("do not summarize or omit anything"): kept Ilya's frustration in his own words, which shows the bar the cycle has to clear. Retain.
- Host `AGENTS.md`, `Storage changes:` line: made each option say that copies live in Cache Storage, not the read model. Retain.
- `epic_checklist.md`, "Links both ways": the Step 1 header links the new epic and the epic links Step 1. Retain.

### Redundant/unnecessary instructions

- None noted.

### Inapplicable instructions

- `step1_solution_assessment.md`, "/new or /clear" reminder: the chat surface has no such command. Same note as `agent_dm_keys`.

### Uncertain assessments

- `epic_checklist.md` says writing a checklist is its own documentation one-shot. Here it was written with Step 1 because Ilya approved the plan that included both in one message. Suggest stating whether an epic checklist may ride along with its first cycle's Step 1.

## 2026-12-09 UTC — Approval commit

- `RAILSPIKE.md`, Approval commit gate: the draft was still in this session's clone, so it committed as written plus the approval record. Ilya's "log a future task for c" went to `todo.txt` and the epic checklist; no instruction says where a declined option logged for later belongs. Suggest naming the host's backlog inbox in the Step 1 instructions.

## 2026-12-09 UTC — Step 2

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

- `step2_feature_description.md`, Known user or environment: useful; it tied the outcome to Ilya's recording and named the evidence (a new recording plus tap times). Retain.
- `RAILSPIKE.md`, Approval commit gate: Step 1 is committed (41279a9) but not pushed; this session cannot push to gulkily/v3. Proceeded to Step 2 on the local commit and recorded it in the status line.

## 2026-12-09 UTC — Step 3

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

- `step3_development_plan_do.md`, Known user replay rule: useful; Stage 1 turns the recording's failures into failing tests, and Stage 8 replays them on Ilya's iPhone. Retain.
- Finding while planning: `navCopyTarget` returns nothing when the worker sees the phone offline, so kept copies were never used offline. Added Stage 3.
- Uncertain: Stage 6 replaces Step 2's risk mitigation (a second list in the page) with a swap from the kept copy. The requirement is unchanged, so no renewed Step 2 approval was requested; the change is named in Key Risks.

## 2026-12-09 UTC — Step 4

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

- `step3_development_plan_do.md`, Known user replay rule, carried into Step 4 Stage 1: writing the failing check first exposed that kept copies were never used offline (the old check simulated offline by killing the server). Retain.
- Ilya's preference, fix tests already failing on the base commit: surfaced and fixed `offline_compose.mjs` and `board_compose_focus.mjs`. Retain.
- `step4_implementation_do.md`, Stage Boundary Protocol: one commit per stage kept the Stage 4 side effect (side pane) easy to trace to its stage. Retain.

### Redundant/unnecessary instructions

- None noted.

### Inapplicable instructions

- `step4_implementation_after.md`, PR handoff: no push access in this session, so no PR. Suggest the handoff name a fallback (a git bundle or patch file) when pushing is blocked.

### Uncertain assessments

- `./v3 test --smoke <Name>` with one name reported only the smoke count in Stages 2–3; it is unclear whether the named test ran. Recorded as a correction in the Step 4 summary rather than rewriting those stage records.
