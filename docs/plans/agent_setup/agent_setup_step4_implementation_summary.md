> **Feature plan:** [Step 1](./agent_setup_step1_solution_assessment.md) · [Step 2](./agent_setup_step2_feature_description.md) · [Step 3](./agent_setup_step3_development_plan.md) · [Step 4](./agent_setup_step4_implementation_summary.md)

# Step 4: Implementation Summary — Agent setup guide

Cycle: `v3/agent_setup`; Mode: staged; Debug mode: enabled, inherited from Step 3 ([log](./agent_setup_debug_log.md))
Effort study: `railspike-effort` / `v3/agent_setup`, protocol P2, reference R1; [ledger](../effort_ledger/agent_setup.md)
Extended estimates: enabled, inherited
Branch: `feat/agent_setup` from main `0d7ba5f2`; approved planning commits `828c0c70` (Step 1), `66385752` (Step 2), `bedbe3e2` (Step 3). Epic: [agent setup checklist](../agent_setup_checklist.md).

**Cycle estimate: 0.45**

## Step 4 entry

Entry projection: **0.45**, reaffirming Step 3 (2026-12-02 UTC, same single exposed Claude rater). Stage originals copied from Step 3: S1 0.20 (revised from 0.15 before approval), S2 0.10, S3 0.15.

## Stage 1 - Setup guide and agent access

**Original estimate: 0.20**

- Changes:
  - `LlmsTxtRenderer::renderSetupGuide($origin)`: `Setup-Version: 1` with dated change notes (`SETUP_VERSION`, `SETUP_CHANGES`), the ability test, levels A/B/C, a level-A path (members-only: say you can't join and stop; open: summarize `/threads/` for the human), join and key keeping by reference to `/llms.txt` sections, the one message with three defaulted choices and an example, a hello post, saving choices and version, and the daily sweep with built-in limits. 440 words.
  - `/llms.txt` gains one line, only where agent access is on: "Working for a person? Start with /agent/setup.txt ...". The renderer takes an `agentSetup` flag from `TemplateRenderer::agentPageEnabled()`.
  - `Application`: `/agent/setup.txt` route beside `/llms.txt`, served only when `agentPageEnabled()`; added to the members-only signed-out GET list and the application-route list.
  - Agent access is one setting: the boston (chouse) and mitrapclub profiles get the shared `AGENT_PROMPTS`, so `FORUM_AGENT_PROMPT_ENABLED` alone decides on every profile but QDB (left out for now, per the maintainer). Flag description updated to name all three pages.
- Verification:
  - `./v3 test --smoke LlmsTxtRendererTest`: 517 passed. New `testSetupGuideIsShortVersionedAndAsksThreeDefaultedChoices` (version and change line, under 600 words, levels, exactly three choices each with a default, sweep limits, every named `/llms.txt` section exists, pointer only with agent access); members-only test reads the guide signed out and sees the level-A stop.
  - `./v3 test --smoke PresentationProfileMatrixTest::testAgentPromptFlagAndProfileGateEveryEntryPoint`: 500 passed. Every profile but QDB now shows the Agents page, Tools entry, nav link, guide and llms.txt pointer with the flag on, and none with it off; chouse's full About now links Connect your agent too.
  - `FORUM_SITE_ID=chouse node tests/browser/tools_launcher.mjs`: pass (Agent Prompts now listed on chouse; the script reads the profile, so only its comment changed).
  - Full suite not run.

**Retrospective stage-work assessment: 0.20**

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Prompts point at the guide

**Original estimate: 0.10**

- Changes:
  - `ProfilePresentationContent::CONNECT_PROMPTS`: each case is now "Please read SITE/agent/setup.txt and set yourself up on NAME as my agent." Visitor adds the members-only invite line; member adds "Invite link: {invite}" and "I'm {human}, so use the username {human}-<your model>-agent." The join, key and hello steps moved into the guide.
  - Tests follow the new wording: page and members-only prompt tests, `connect_agent_invite.cjs` (fill-ins unchanged), and the members-only acceptance test, which now reads the invite and name from the new member prompt.
- Verification:
  - `./v3 test --smoke PresentationProfileMatrixTest InvitationIssuanceTest QuillClientTest::testJoinRedeemsAnInviteLinkOnAMembersOnlySite`: 522 run, 522 passed (acceptance runs all three Quill clients). Full suite not run.

**Retrospective stage-work assessment: 0.10**

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
