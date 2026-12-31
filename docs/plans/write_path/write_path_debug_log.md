# Railspike debug log — write_path

## 2026-12-30 UTC — Step 1

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `AGENTS.md`, Read-model schema changes ("Storage changes: line near the top of every Step 1 option"): made it explicit that the spool and the rebuild log are private files, not read-model storage. Retain.
- `AGENTS.md`, Railspike ("search `docs/feedback/items/` for a matching item"): found four open items this work answers. Retain.
- `RAILSPIKE.md`, Step 1 ("combine compatible options"): the maintainer's answers arrived before Step 1, so the options became orderings of agreed parts. Retain.

### Redundant/unnecessary instructions

- `RAILSPIKE.md`, Visible estimates: one estimate per option does not fit an epic, where the option's first cycle and its later items both need numbers. Clarify how an epic-level Step 1 shows them.

### Inapplicable instructions

- UI mockup guidance: item 1 has one status line and one button; no mockup made.

### Uncertain assessments

- Whether an epic-level Step 1 should keep the cycle name for its first item, or the first item should get its own name at Step 2.

## 2026-12-30 UTC — Step 1, Revision

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

Revision of the Step 1 entry above; it stays as written.

### Necessary/useful instructions

- `RAILSPIKE.md`, Score semantics ("Scores above 1.0 prompt a split discussion, not an automatic cycle count"): allowed a 3.00 cycle as a recorded experiment; the stop rule in Option A is that discussion written down. Retain.
- `RAILSPIKE.md`, Plan review ("Revision requests do not approve progression"): kept the status at awaiting approval. Retain.

### Redundant/unnecessary instructions

No supported findings.

## 2026-12-30 UTC — Step 2

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step2_feature_description.md`, Known user or environment: forced the DreamHost FastCGI and cron conditions into the plan as evidence to collect on production, not on the local server. Retain.
- `step2_feature_description.md`, Shared component inventory: showed that the journal, Staged, catch-up, worker and after-response parts all exist; only the host check is new. Retain.
- `RAILSPIKE.md`, approval commit gate: the Step 1 approval, folder move and index went in one commit before Step 2 was drafted. Retain.

### Redundant/unnecessary instructions

- `step2_feature_description.md` length target (about 600 words): not reachable for a five-stage cycle with the required fields. Clarify for cycles above 1.0.

### Uncertain assessments

- Step 1's open questions were statements in the approved text and were treated as approved. If the maintainer meant to answer them separately, Step 2's "Carried from Step 1" is the place to correct them.

## 2026-12-30 UTC — Step 3

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step3_development_plan_do.md`, "Canonical components/API contracts touched" per stage: the per-stage inspection found `ReadModel/RebuildLog` and the existing 202 `staged` answer, both missed in Steps 1 and 2. Retain.
- `AGENTS.md`, Current retraction coordination: turned "never rebuild inside a write" into a rule with one named exception. Retain.
- `step3_development_plan_do.md`, known user or environment: each PR's acceptance is on zenmemes.com. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- "Stages should be about <=1 hour or <=50 lines" and "about eight stages or a day of effort": not met by design in this experiment; recorded in the effort snapshot instead of splitting.

### Uncertain assessments

- Steps 1 and 2 said a new rebuild log was needed. The approved documents were left as approved and the correction is in Step 3; whether approved text should be amended in place is unclear.
