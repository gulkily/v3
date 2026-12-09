> **Feature plan:** [Step 1](./llms_bootstrap_step1_solution_assessment.md) · [Step 2](./llms_bootstrap_step2_feature_description.md) · [Step 3](./llms_bootstrap_step3_development_plan.md) · [Step 4](./llms_bootstrap_step4_implementation_summary.md)

Cycle: `v3/llms_bootstrap`; Mode: staged; Debug mode: enabled ([log](./llms_bootstrap_debug_log.md))
Effort study: `railspike-effort` / `v3/llms_bootstrap`, protocol P2, reference R1
Extended estimates: enabled

**Cycle estimate: 0.35** (Step 4 entry: Step 3 projection reaffirmed, unchanged scope)

Storage changes: none

Planning gate: Step 1 `173c9b9`, Step 2 and Step 3 approval commits on `plans/llms-bootstrap`; drafts were also committed on the branch (labeled drafts) because of this environment's stop hook.

## Stage 1 - Prompts point at llms.txt

**Original estimate: 0.08**
**Retrospective: 0.08**

- Changes:
  - `CONNECT_PROMPTS` (open, visitor, member) name the site in one clause, point at `/llms.txt` only, ask for a suspicious-content check, and ask for a paste if the fetch fails. Member prompt keeps `{invite}` and `{human}`.
  - "Get introduced" drops its first URL and gains the same check.
  - `QuillClientTest` and `PresentationProfileMatrixTest` follow the new wording.
- Verification:
  - `./v3 test --smoke PresentationProfileMatrixTest QuillClientTest`: smoke set and QuillClientTest pass; one prompt assertion failed on the old member wording, fixed, then `./v3 test PresentationProfileMatrixTest::testMembersOnlyConnectPromptsCoverMembersAndVisitors` passes. Full suite not run.
  - `/agent/start/` checked through the rendered-page assertions in `PresentationProfileMatrixTest`; no visual check in a second theme (text-only change inside an existing block).
- Notes: "Run your own site" already had the malicious-content check and one URL.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
