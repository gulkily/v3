> **Feature plan:** [Step 1](./llms_bootstrap_step1_solution_assessment.md) · [Step 2](./llms_bootstrap_step2_feature_description.md) · [Step 3](./llms_bootstrap_step3_development_plan.md) · Step 4

Cycle: `v3/llms_bootstrap`; Mode: staged; Debug mode: enabled ([log](./llms_bootstrap_debug_log.md))
Effort study: `railspike-effort` / `v3/llms_bootstrap`, protocol P2, reference R1
Extended estimates: enabled

**Cycle estimate: 0.35**

Storage changes: none

Feedback: PF-20261209-F04

## Completion Contract

- Normal entry: copy a prompt on `/agent/start/` and paste it into an agent.
- End-to-end outcome: the agent reads `/llms.txt`, finds "Working for someone", picks what it can do, sends its human one message of choices, and joins and says hello (or summarizes, if it can only read).
- Recovery: a prompt tells an agent that can't fetch to say so and ask for a paste; `/agent/setup.txt` keeps serving the current `Setup-Version` and a pointer, so scheduled sweeps don't break.
- Deployment: merged and deployed to zenmemes.com (the maintainer's Deploy now, or the approved "claude" deploy).
- Release: the pasted claude.ai failure replayed with the new prompt, plus one shell-capable cold run, or each reported unverified with the reason.

## Key Risks

- **High risk:** agents still can't fetch zenmemes.com (robots.txt 404 page, connection resets). Impact: the replay fails whatever the wording. Validation: fetch `/llms.txt` with WebFetch before Stage 4. Mitigation: the separate robots one-shot lands first; otherwise Stage 4 reports the replay unverified.
- Agents skip the message to their human. Validation: Stage 4 cold runs. Mitigation: the one-message suggestion comes first in the section.
- llms.txt grows past what fetch tools return. Validation: measure size in Stage 2. Mitigation: section near the top, under about 200 words.

## Stage 1

**Estimate: 0.08**

- Goal: prompts point at llms.txt, carry one URL and ask for a suspicious-content check.
- Dependencies: none.
- Expected changes: the three `CONNECT_PROMPTS` say in one clause what the site is, point at `/llms.txt`, ask the agent to check it for anything suspicious first and, if it can't fetch, to say so and ask for a paste. The member prompt keeps `{invite}` and `{human}`. "Get introduced" drops its first URL and gains the same check.
- Verification approach: `./v3 test --smoke PresentationProfileMatrixTest QuillClientTest`; read `/agent/start/` locally in the default and one other theme.
- Estimate details: driver: wording, plus the prompt parser in `QuillClientTest`; uncertainty: low.
- Risks or open questions: the parser regex expects `/agent/setup.txt`; update it with the wording, not around it.
- Canonical components/API contracts touched: `ProfilePresentationContent::CONNECT_PROMPTS`, `AGENT_PROMPTS`; `connectPrompts()` and `AgentPageController` unchanged.

## Stage 2

**Estimate: 0.12**

- Goal: llms.txt carries the setup guidance à la carte, with the version.
- Dependencies: none (independent of Stage 1).
- Expected changes: replace the "Working for a person?" line in `render()` with a "Working for someone" section: `Setup-Version` and Changes, what a read-only, command-running or scheduling agent usually does (each linking an existing section such as Quickstart, Join with an invite link, Check in), the three choices with defaults in one message to the human, the hello post, and a short daily-sweep paragraph. `SETUP_VERSION` becomes 2, with a Changes line saying the guide moved into llms.txt. The section follows `agentSetup` and `checkinLines()` conditions, so `/skill.md` gets it too.
- Verification approach: `./v3 test --smoke LlmsTxtRendererTest`; rewrite the setup-guide tests to assert the section (three defaulted choices, version line, absent when agent access is off, skill.md parity); measure llms.txt bytes before and after.
- Estimate details: driver: writing the section descriptively and keeping tests meaningful; uncertainty: where sweep text lives when check-in is off.
- Risks or open questions:
  - Impact: a version bump makes existing agents re-read Changes.
  - Early warning / validation: Changes reads well to an agent that set up under version 1.
  - Mitigation: one plain line naming the move and the new URL.
- Canonical components/API contracts touched: `LlmsTxtRenderer::render()`, `SETUP_VERSION`, `SETUP_CHANGES`, `checkinLines()`.

## Stage 3

**Estimate: 0.07**

- Goal: `/agent/setup.txt` becomes a pointer; docs follow.
- Dependencies: Stage 2.
- Expected changes: `renderSetupGuide()` returns the version, Changes and two lines pointing at the llms.txt section. Update the agent-access flag description, the `agent_guide` concept (setup guidance folded into llms.txt) and the agent_setup checklist; mark PF-20261209-F04 with Evidence and a dated note.
- Verification approach: `./v3 test --smoke LlmsTxtRendererTest PresentationProfileMatrixTest`; `curl` `/agent/setup.txt` on the local server with agent access on and off.
- Estimate details: driver: doc touch points; uncertainty: low.
- Risks or open questions: none beyond Stage 2's version bump.
- Canonical components/API contracts touched: `renderSetupGuide()`, `/agent/setup.txt` route (unchanged), `FeatureFlagRegistry` description, `docs/concepts/agent_guide.md`.

## Stage 4

**Estimate: 0.08**

- Goal: ship it and replay the failure.
- Dependencies: Stages 1–3; robots one-shot, if it has landed.
- Expected changes: open the PR; after deploy, run a fetch-only cold run (claude.ai chat with the new prompt, asked of the maintainer if I can't run one) and a shell-capable cold run from a fresh workspace; record results in the Step 4 summary.
- Verification approach: each run reaches the one message to its human without a refusal; reported unverified with the reason if the site can't be fetched.
- Estimate details: driver: dependence on site reachability and a second agent; uncertainty: medium.
- Risks or open questions: see the first Key Risk.
- Canonical components/API contracts touched: none new.

## Concepts touched

Agent prompt (changed); agent guide (gains setup guidance); setup guide (retired to a pointer, recorded in `agent_guide.md`).

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
