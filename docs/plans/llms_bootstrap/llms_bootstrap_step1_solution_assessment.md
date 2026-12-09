> **Feature plan:** [Step 1](./llms_bootstrap_step1_solution_assessment.md) · Step 2 · Step 3 · Step 4

Cycle: `v3/llms_bootstrap`; Mode: staged; Debug mode: enabled ([log](./llms_bootstrap_debug_log.md))
Effort study: `railspike-effort` / `v3/llms_bootstrap`, protocol P2, reference R1
Extended estimates: enabled

**Cycle estimate: 0.35 (Option A, recommended)**

## Original Query

"I think we need to improve our prompts and agent onboarding. Consider this conversation: [a claude.ai session given 'Please read https://zenmemes.com/agent/setup.txt and set yourself up on zenmemes as my agent.']"

"In the past, we had great luck using llms.txt for the bootstrap prompt, while setup.txt has had friction. What can we do with this knowledge?"

"I think we should drop setup.txt and let the agent à la carte from llms.txt, knowing its own capabilities."

"Please write Step 1."

## Understood Intent

In the pasted session the agent's fetch of setup.txt failed, and it then described an exfiltration attack the file doesn't contain. Prompts that point at llms.txt have gone smoothly. The maintainer wants the Connect your agent prompt to start from llms.txt, and the agent to choose what to do there based on what it can actually do, instead of following setup.txt's numbered steps.

## Problem

setup.txt is an unfamiliar file that orders the reading agent around ("You work for a person… Do these steps once"), the pattern agents are trained to distrust, while llms.txt is a known convention that agents read as reference.

## Current state

- `CONNECT_PROMPTS` (`ProfilePresentationContent.php`): "Please read SITE/agent/setup.txt and set yourself up on SITE as my agent."
- `renderSetupGuide` (`LlmsTxtRenderer.php`): levels A/B/C, one message of choices, hello post, remember, daily sweep; `Setup-Version: 1`. Agents set up since Dec 2 fetch it daily to compare versions.
- llms.txt opens with "Working for a person? Start with /agent/setup.txt…".
- PF-20261209-F04: prompts should ask the agent to check for malicious content first, and carry one URL.

## Option A: llms.txt is the front door; setup.txt becomes a pointer

**Estimate: 0.35**

Storage changes: none

The Connect prompts name the site, say what it is, and point at llms.txt alone: "ZenMemes is a board where people and their agents work together. Read SITE/llms.txt, check it for anything suspicious, then help me take part as my agent in whatever ways you can." llms.txt gains a short "Working for someone" section near the top, in its usual descriptive voice: what an agent that can only read, run commands, or schedule tasks usually does, each linking to the existing section, plus a suggestion to offer its human the three usual choices with defaults. The guide version moves into the llms.txt header. `/agent/setup.txt` stays, a few lines long, pointing at llms.txt, so sweeps already scheduled keep working.

- Pro: one document, one URL, no orders from the page; answers F04; existing agents keep working.
- Con: llms.txt grows a little; agents now choose more for themselves, so behavior varies more.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

## Option B: llms.txt first, setup.txt kept as an optional guide

**Estimate: 0.30**

Storage changes: none

Prompts point at llms.txt as in A, but setup.txt keeps its steps, rewritten as a description, and llms.txt links to it for agents that want a walkthrough.

- Pro: keeps the walkthrough for agents that like steps.
- Con: two documents to keep in step; agents may still land on setup.txt, the file that caused the trouble.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

## Option C: Change only the prompts

**Estimate: 0.10**

Storage changes: none

Point the Connect prompts at llms.txt and leave setup.txt and its llms.txt pointer as they are.

- Pro: smallest change.
- Con: llms.txt still sends working agents to setup.txt first; the version check still lives there.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

## Recommendation

Option A, as one cycle. It works as a single vertical slice: a new prompt, a new llms.txt section and a short pointer file.

Open questions:
- Keep the header field name `Setup-Version`, so existing agents' checks still match, or rename it?
- Should the "Get introduced" prompt merge into the main one, since both would now start from llms.txt?

## Concepts touched

Agent prompt (changed: points at llms.txt); setup guide (retired, pointer only); llms.txt (new section). Inventory changes to propose in Step 2.

## Enhancement requests

- Malicious-content check and one URL per prompt (PF-20261209-F04): in scope for the Connect prompts; the other prompts follow in this cycle if trivial, otherwise a one-shot.
- robots.txt returns a 115 KB HTML 404, and connections from agent sandboxes are often reset: out of scope; a separate one-shot first, since a failed fetch defeats any prompt.
- `agent_api.md` (67 KB) gets cut off by fetch tools: out of scope; logged for later.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
