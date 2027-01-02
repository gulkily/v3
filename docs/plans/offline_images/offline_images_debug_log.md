# Railspike debug log — offline_images

## 2027-01-02 UTC — Step 1

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `AGENTS.md`, Implementation standards ("inspect existing implementations"): found that `ThumbnailStore.php` already makes WebP copies named by hash, so Option A is one new size, not a new pipeline. Retain.
- `AGENTS.md`, Read-model schema changes (`Storage changes:` line per option): separated the read model (no change in any option) from the saved archive (changed in Option D only). Retain.
- `AGENTS.md`, feedback search: found PF-20261111-F14 and PF-20261202-F03. Retain.
- `step1_solution_assessment.md`, Understood Intent: needed; the query is nine words.

### Redundant/unnecessary instructions

- `RAILSPIKE.md`, Experimental Effort Estimation: long for one snapshot line and one ledger file. Same finding as earlier logs. Consolidate.

### Inapplicable instructions

- `step1_solution_assessment.md`, Next (the /new or /clear reminder): no discussion came before this Step 1.

### Missing instructions

- Step 1 has no place for measurements. This assessment turns on byte sizes, so it adds a "What exists now" table measured on production. A short "Evidence" slot in the Step 1 structure would cover it.

### Uncertain assessments

- The image count (69) comes from the archive before PR #817, which holds 201 threads. After #817 the archive holds every public thread, so the count will be higher. The 1024 image limit bounds it.

## 2027-01-02 UTC — Step 1 revision 1

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

- `step1_solution_assessment.md`, Review and revision ("combine compatible parts"; "A request for changes does not approve the step"): applied. The maintainer combined A and B with three limits of his own; recorded as Option E, not approved.
- Uncertain: Step 1 says "no implementation details", but Option E's value is in how the pack grows. The revision describes the pack's behavior (add to the end, ask for the part after, new name on rebuild) and leaves the format to Step 3.

## 2027-01-02 UTC — Step 2

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

- `RAILSPIKE.md`, Approval commit gate: applied. Step 1 was approved after four revisions; the approval commit (`59bd19e`) also moved the cycle into `docs/plans/offline_images/`. Retain.
- `step2_feature_description.md`, Known user or environment: useful. The request names no user, but the release check is the maintainer's iPhone, and a desktop pass does not cover Safari's storage clearing. Retain.
- `step2_feature_description.md`, "Avoid implementation details": in tension with the Shared component inventory, which asks for source paths. Paths are given; formats are left to Step 3.
- Uncertain: Step 1 questions 3, 4, 5 and 8 were not answered before approval. Step 2 uses their recommendations and says so in its own section, so the maintainer can change them before Approved Step 2.

## 2027-01-02 UTC — Step 3

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

- `step3_development_plan_do.md`, "Canonical components/API contracts touched" per stage: forced a look at `service_worker.js` and `offline_reader.js`, which showed that the worker does not read the archive and that the reader has no row thumbnails. Both changed the plan. Retain.
- `step3_development_plan_before.md`, "changed requirements need renewed approval": applied. Three design changes from Step 2 are listed at the top of the plan for approval, not hidden in stages.
- `step3_development_plan_after.md`, item 6 ("Keep the Step 3 draft ... uncommitted"): not followed. This project commits each step to main on write with Status: awaiting approval (maintainer's decision, 2026-12-13, cycle open_cycles). Conflict between Railspike and the host rule; the host rule was used.
- `step3_development_plan_do.md`, eight-stage limit: the plan has exactly eight stages. Stage 8 holds three small things (status line, documents, iPhone replay) to stay in the limit. Split candidate if any of them grows.

## 2027-01-02 UTC — Step 3 revision 1 and Step 4

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step3_development_plan_before.md`, "changed requirements need renewed approval": the "Changes from Step 2, for approval" list made the maintainer see the pack-name design before any code. He called it "complicated problem-prone" and replaced it with numbered packs. Without the list, the weaker design would have been built. Retain.
- `step4_implementation_do.md`, Stage Boundary Protocol (one commit per stage with its summary): kept eight stages reviewable. Retain.
- `AGENTS.md`, Tests ("smoke set plus the tests for what you changed") with the maintainer's rule that a baseline failure is fixed in the work: found and fixed three stale tests (`ImageContentTest`, two in `NextPagePrefetchTest`). Retain.
- `implementation_standards.md`, final diff review: found that Offline images must follow Image attachments. The registry's `requiresEnabledFlag` gave that, and `FeatureFlagsBehaviorTest` then moved the flag to its parent's group. Retain.
- `step2_feature_description.md`, Known user or environment: kept the iPhone check as the release condition through to closeout, so the handoff opens with it as pending. Retain.

### Redundant/unnecessary instructions

- `step4_implementation_do.md`, retrospective stage-work assessment for every stage: eight small numbers that mostly repeat the originals. One cycle retrospective with reasons carried the information. Consolidate.

### Missing instructions

- Step 3 has no prompt to check that the plan's names for where a feature shows (here "Board rows") match what the offline surface draws. The offline Board draws cards only; found in Stage 7. A Step 3 check "open each named surface before planning it" would have caught it.
- Nothing says where to record the maintainer's design when it replaces the agent's during a step review. It was recorded as "Revision 1" in the Step 3 plan, with his words quoted.

### Uncertain assessments

- Whether Step 1's four revisions should have been one discussion before any document. Each revision was small, but the design that shipped (numbered packs) came only in the Step 3 review. Asking "what does a simple version of this look like to you?" before Step 1 may have reached it sooner.
