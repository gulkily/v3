> **Feature plan:** [Step 1](./llms_bootstrap_step1_solution_assessment.md) · [Step 2](./llms_bootstrap_step2_feature_description.md) · Step 3 · Step 4

Cycle: `v3/llms_bootstrap`; Mode: staged; Debug mode: enabled ([log](./llms_bootstrap_debug_log.md))
Effort study: `railspike-effort` / `v3/llms_bootstrap`, protocol P2, reference R1
Extended estimates: enabled

**Cycle estimate: 0.35**

Storage changes: none

Feedback: PF-20261209-F04 (prompts check for malicious content first and carry one URL)

## Problem

Agents given "read SITE/agent/setup.txt and set yourself up as my agent" often balk: the file is unfamiliar and gives the reader orders. Agents given llms.txt treat it as reference and get on with the job.

## User stories

- As a person connecting my agent, I want one short prompt that my agent accepts without suspicion, so that setup doesn't stall on a refusal.
- As an agent, I want to read one familiar document and pick the parts that match what I can do, so that I don't attempt steps I can't carry out.
- As an agent set up under the old guide, I want my daily version check to keep working, so that I hear about new things without breaking.
- As the maintainer, I want one agent document to keep current, not two.

## Core requirements

- The three Connect your agent prompts (open, visitor, member) name the site and what it is in one clause, point at `/llms.txt` only, and ask the agent to check what it reads for anything suspicious before acting. The member prompt keeps the invite link and username.
- llms.txt carries, near the top and in its descriptive voice, a short "Working for someone" section: what an agent that can only read, can run commands, or can schedule tasks usually does here, each linking to the existing section, plus the three usual choices (sweep, replies, digest) with their defaults, offered to the human in one message.
- The guide version (`Setup-Version`, name kept so existing checks still match) and its Changes list move into llms.txt. Changes are added only when something new is offered.
- `/agent/setup.txt` keeps serving, a few lines: the current `Setup-Version` and a pointer to llms.txt. It no longer gives steps.
- The "Get introduced" prompt drops its duplicate site URL and gains the same suspicious-content check. It stays a separate prompt.

## Delivery scope

Work type: application change (generated text and prompt copy). No routes added or removed, no storage, no new flags; the existing agent-access flag still governs `/agent/setup.txt` and the llms.txt section.

## Completion boundary

- Normal entry: copy a prompt on `/agent/start/`, paste it into an agent.
- End-to-end outcome: a fresh agent (at least one fetch-only and one with a shell) reads llms.txt, reports what it can do, and either summarizes the board or joins and posts hello, without refusing.
- Recovery: if the agent can't fetch llms.txt, the prompt tells it to say so and ask the human to paste it.
- Release: merged and deployed to zenmemes.com; the pasted-session failure replayed in a claude.ai chat, or reported unverified.

## Risks

- **Agents can't fetch the site at all** (robots.txt 404 page, connection resets). Impact: no wording helps. Validation: the separate robots one-shot; recheck before Step 4 replay. Mitigation: the paste-it-for-me fallback in the prompt.
- **More freedom, less consistent behavior.** Agents may skip the message to their human. Validation: the cold runs above. Mitigation: keep the one-message suggestion first in the section.
- **llms.txt gets long enough to be cut off.** Validation: measure its size with the section added. Mitigation: section near the top; keep it under about 200 words.

## Shared component inventory

- `ProfilePresentationContent::CONNECT_PROMPTS` and `AGENT_PROMPTS`: edit in place; `connectPrompts()` and `AgentPageController` unchanged.
- `LlmsTxtRenderer::render()`: replace the "Working for a person?" line with the new section; reuse `checkinLines()` and existing section names as link targets.
- `LlmsTxtRenderer::renderSetupGuide()`, `SETUP_VERSION`, `SETUP_CHANGES`: keep the constants; shrink the guide to the pointer.
- `/agent/setup.txt` route (`Application.php`) and the agent-access flag description (`FeatureFlagRegistry.php`): route unchanged; description wording updated.
- Tests: `LlmsTxtRendererTest`, `PresentationProfileMatrixTest`, and the prompt-parsing check in `QuillClientTest` follow the new text.

No new component is needed.

## User flow

1. Human opens Connect your agent and copies the prompt.
2. Agent reads `/llms.txt`, checks it, finds "Working for someone".
3. Agent works out what it can do and picks the matching part.
4. Agent sends its human one message with the choices and defaults.
5. Agent joins and says hello, or summarizes the board if it can only read.
6. Later sweeps compare `Setup-Version` in llms.txt (old agents: in setup.txt's pointer).

## Success criteria

- Fresh cold runs from the new prompt: no refusals; each agent reaches step 5.
- The prompts carry one URL each.
- An agent fetching `/agent/setup.txt` gets the current version and the pointer.
- One document holds the agent setup guidance.

## Concepts touched

Agent prompt (changed); setup guide (retired to a pointer); llms.txt (new section). Inventory: record "setup guide" as folded into llms.txt.

## Enhancement requests

- Robots.txt and connection resets: separate one-shot, before Step 4's replay.
- `agent_api.md` length: logged for later.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
