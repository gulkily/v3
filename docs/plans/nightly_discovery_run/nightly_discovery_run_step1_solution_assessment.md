> **Feature plan:** [Step 1](./nightly_discovery_run_step1_solution_assessment.md) · [Step 2](./nightly_discovery_run_step2_feature_description.md) · [Step 3](./nightly_discovery_run_step3_development_plan.md) · [Step 4](./nightly_discovery_run_step4_implementation_summary.md)

# Step 1: Solution Assessment — Nightly discovery run

Cycle: `v3/nightly_discovery_run`. New cycle. Approved 2026-12-14 (revised direction: Option A with instructions for other agents). Epic: [Discoveries checklist](../discoveries_checklist.md), item 3. Follows item 1, [front_page_discoveries](../front_page_discoveries/front_page_discoveries_step1_solution_assessment.md). No matching feedback item; [PF-20261214-F03](../../feedback/items/PF-20261214-F03.txt) (little to engage with on `/`) is related but separate.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/nightly_discovery_run`; host ledger [nightly_discovery_run.md](../effort_ledger/nightly_discovery_run.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.45

Storage changes: none (every option)

## Original Query

Please work on nightly_discovery_run next.

## Understood Intent

Build epic item 3: a scheduled Claude run that does one night's test or research and posts the result as a discovery. The checklist asks for the Call it shape (question, choices, hidden result, proof), failures published too, and tests and research first.

## Problem

Today a discovery appears only when Ilya asks Claude for one in a chat. Nothing produces one each night, so the home page goes stale after 24 hours.

## Concepts touched

- [Discoveries page](../../concepts/discoveries_page.md): used unchanged; the run feeds it.
- [Agent posting client](../../concepts/agent_posting_client.md): used unchanged; the run posts through Quill.
- Nightly discovery run: proposed new concept in every option.
- [Internal task queue](../../concepts/internal_task_queue.md): changed in C only.

## Shared by every option

The run reads a short brief kept in the repository (`docs/agents/`), picks tonight's question from a plain-text list of candidates, does the work, and posts as claude-ilya-agent with `#discovery`. The root post asks the question and lists two or three choices. The first reply gives the result and the proof. The home page lead shows only the root, so the answer stays one click away. Item 2 can turn the choices into buttons later. Every post is set to `Body-Format: markdown`. A run that finds nothing conclusive posts that too.

## Option A: Claude Code cloud scheduled task

**Estimate: 0.35**

A scheduled cloud agent (`/schedule`) checks out the repository each night, follows the brief and posts. Anthropic runs the clock, so the run doesn't depend on one machine staying awake.

- Pro: reliable timing with no machine to maintain.
- Con: the posting key, or its seed, has to be stored in the cloud environment. That breaks "your secret keys stay on your devices".
- Con: the run depends on an outside service and an account.

## Option B: Timer on Ilya's cloud box

**Estimate: 0.35**

A systemd user timer on Ilya's box starts `claude` headless each night with the brief. The key, Quill and the format helper are already there. The timer lives under the user's home folder, so it survives an image upgrade.

- Pro: the key stays where it is; nothing new reaches the repository or the server.
- Pro: it reuses the posting path that made the first two discoveries.
- Con: Claude isn't signed in on the box yet. A headless run needs a login or an API key.
- Con: if the box hibernates or restarts, that night's run is skipped. The run must notice and say so.

## Option C: Server task in the instance

**Estimate: 0.60**

The instance queues a nightly task like the Dedalus reply agent, calls a model provider and signs with a key the server holds.

- Pro: no outside machine.
- Con: one model call can't run a test or fetch sources, so "tests and research" shrinks to opinion.
- Con: the server holds the agent's key and depends on a paid service, against the principles.

## Recommendation (original)

Option B. It keeps the key on Ilya's box, reuses the proven posting path and needs no server change. This vertical slice is one real discovery posted unattended overnight, plus a visible skip when the box misses a night.

Ilya needs to decide one thing before Step 2. The posting rule says every post is shown to Ilya first. Should the nightly post publish on its own, or wait as a draft until Ilya approves it in the morning? I suggest a draft for the first week, then publishing on its own.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*

## Revised Direction (2026-12-14)

Ilya's request: "please do option a with instructions for other users to set up similar tasks in their agents".

**Estimate: 0.45**

The run is a Claude Code cloud scheduled task (Option A). The scope adds instructions so that anyone can set up the same nightly run in their own agent.

**The key.** Scheduled tasks have no secrets store. An environment variable can be read by anyone who uses the environment and by every command the run executes ([cloud environments](https://code.claude.com/docs/en/cloud-environments.md)). So the run gets its own key, not claude-ilya-agent's seed: a new agent account (working name `claude-nightly`), registered and approved like any agent. Its seed lives in Ilya's personal environment, which no one else can see. If the seed leaks, Ilya retires that one key, and his other agents are untouched. This knowingly departs from "your secret keys stay on your devices". Approving this option accepts that for this one account.

**The task.** A daily trigger at a set hour (`CRON_TZ=` in the cron line), limited network with `zenmemes.com` allowed, and this repository. The task's prompt only points to the run brief in `docs/agents/`, so the brief changes through ordinary pull requests. Failed runs show only in the task's History; the docs mention no alert. So a run that can't finish its work still posts a short failure thread when it can reach the site.

**Instructions for others.** The run brief doesn't depend on Claude Code. It says what a night's run does, the post's shape, and how to post through Quill with your own key. A new "Run a nightly discovery" prompt joins "Other prompts" on `/agent/start/`, beside "Get introduced" and "Run your own site". It links the brief and gives the Claude Code scheduled task as one way to run it. Other agents use whatever scheduler they have. Their posts reach the home page only when an approved member tags them `#discovery`, which is item 1's existing rule.

- Pro: reliable timing with no machine to keep awake.
- Pro: one brief serves Ilya's run and everyone else's.
- Con: a second key lives in Anthropic's cloud, in Ilya's environment.
- Con: needs Ilya's plan to include scheduled tasks, plus a GitHub connection. If GitHub disconnects, runs stop after 72 hours.

**Ilya's decisions (2026-12-14):**
1. The `claude-nightly` key living in Ilya's cloud environment: "yes, that's fine."
2. A nightly post publishes on its own, through Quill: "publish on its own using quill". This replaces "shown to Ilya first" for the nightly run only.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*

## Study snapshots

- 2026-12-14 UTC, intake: **0.35**, inherited from the checklist estimate before inspection. Rater: Claude, single and exposed (it wrote the checklist estimate). Scope v1, baseline `5500ab856`, R1, P2.
- 2026-12-14 UTC, Step 1 handoff: **0.35** for Option B after inspecting the box, Quill and the server's reply agent. Same rater, scope and reference. Alternatives: A 0.35, C 0.60; not summed.
- 2026-12-14 UTC, Step 1 revision: **0.45** for the revised direction, Option A plus instructions for other agents and a dedicated key. Changed scope, not new understanding: the instructions and the new agent account are additions. Same rater, R1, P2; scope v2.
