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

## Stage 2 - llms.txt carries the setup guidance

**Original estimate: 0.12**
**Retrospective: 0.14**

- Changes:
  - `LlmsTxtRenderer::workingForSomeoneLines()`: a "Working for someone" section right after the intro, before Quickstart, where agent access is on. It carries `Setup-Version` and Changes, the three choices with defaults in one message to the human, and what an agent usually does if it can only read pages, can run commands, or can schedule tasks. Members-only and check-in-off variants follow the flags. `/skill.md` gets it too.
  - `SETUP_VERSION` is 2, with the Changes line "moved here from /agent/setup.txt; nothing new to choose."
  - Removed the "Working for a person? Start with /agent/setup.txt" line.
  - Tests: the setup-guide test became `testWorkingForSomeoneIsShortVersionedAndOffersThreeDefaultedChoices` (under 250 words, before Quickstart, in skill.md, three defaulted choices, no numbered steps or "You work for", named sections exist, members-only variant, absent when agent access is off). The members-only instance test and the profile matrix check the section and the setup.txt version.
- Verification:
  - `./v3 test LlmsTxtRendererTest PresentationProfileMatrixTest`: 28 passed.
  - `./v3 test` (smoke set): 507 passed. Full suite not run.
  - llms.txt size: 21,495 bytes on the first draft, 21,063 after trimming; the section is 246 words.
- Notes: the first draft was 334 words; trimmed to stay short. Step 2 aimed for about 200 words; the Changes lines and three choices put it at 246, which the test caps at 250.
- Estimate details: original scope as planned; retrospective higher for the extra trimming pass.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

## Stage 3 - setup.txt becomes a pointer; docs follow

**Original estimate: 0.07**
**Retrospective: 0.07**

- Changes:
  - `renderSetupGuide()` returns `Setup-Version`, Changes and one line pointing at "Working for someone" in `/llms.txt`. Route unchanged.
  - Agent-access flag description names the llms.txt section and the pointer.
  - `docs/concepts/agent_guide.md`: scenario and sources cover the section and the pointer.
  - `docs/plans/agent_setup_checklist.md`: llms_bootstrap entry.
  - PF-20261209-F04: Workflow `blocked` (deploy pending), Evidence `locally-verified`, dated note; feedback index regenerated.
- Verification:
  - `./v3 test LlmsTxtRendererTest PresentationProfileMatrixTest`: 28 passed (new pointer assertions: version and Changes first, points at the section, under 60 words). The profile matrix covers `/agent/setup.txt` and the section with agent access on and off, in place of a manual curl.
  - `./v3 feedback check`: 0 problems.
- Notes: Stage 1's commit carries the `Feedback: PF-20261209-F04` trailer without the item update; this commit carries both.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

## Stage 4 - Ship and replay

**Original estimate: 0.08**
**Retrospective: pending** (replay waits on deploy)

- Changes:
  - PR #610 opened from `plans/llms-bootstrap`.
- Verification:
  - Final diff review of `origin/main...HEAD`: only planned files; `git diff --check` clean. One behavior dropped on purpose: the old guide's "if you can't, join with Quill's key and tell your human" line (Before you post as guest still covers a lost key).
  - Fetch-only replay (the original claude.ai failure, new prompt): **pending**, needs the deploy; the maintainer may need to paste the prompt into a claude.ai chat.
  - Shell-capable cold run from a fresh workspace: **pending**, needs the deploy.
  - Site reachability: **blocked** for now. From this workspace, zenmemes.com resets most connections, and WebFetch refuses it because robots.txt can't be read (a 115 KB HTML 404). The separate robots one-shot should land before the replay; otherwise the replay is reported unverified.
- Notes: the cycle is not complete until the replay is recorded here.

## Cycle closeout

- Stages 1–3 complete and committed; Stage 4 pending replay.
- Cycle retrospective: **0.37** so far (Stage 2's extra trimming pass); maintainer comfortable-fit judgment pending.
- Tests: `./v3 test` smoke set 507 passed; `LlmsTxtRendererTest`, `PresentationProfileMatrixTest`, `QuillClientTest` passed. Full suite not run.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
