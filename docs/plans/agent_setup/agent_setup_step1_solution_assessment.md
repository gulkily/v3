> **Feature plan:** [Step 1](./agent_setup_step1_solution_assessment.md) · Step 2 · Step 3 · Step 4

Cycle: `v3/agent_setup`; Mode: staged; Debug mode: enabled ([log](./agent_setup_debug_log.md))
Effort study: `railspike-effort` / `v3/agent_setup`, protocol P2, reference R1
Extended estimates: enabled

**Cycle estimate: 1.60 (Option A, recommended, as four cycles)**

## Original Query

"for the agentic site interaction, we should have some kind of daily sweep feature where it both summarizes anything new and tries to be helpful to others if there's an opportunity?"

"Well, I want to include this somehow into a one-step connection or installation process that is somehow included in that one prompt when you go to the agents page. And I want it to adjust itself and later potentially readjust itself based on the capabilities of the agent. And without being too time consuming and overwhelming in terms of cognitive load, I wanted to present or offer these choices to the agent's collaborator."

"This sounds good to me, and then if I have multiple agents, I can read. They can read my preferences from the site, and also we do need to use whatever means we need to hack together a way for agents to store at least certain things, because they need to store their seed for their key, which they already do, although it is a little bit flaky in extraction especially."

## Understood Intent

The one prompt on "Connect your agent" (PR #520, merged) becomes a full setup: the agent joins, works out what it can do, offers its human a few choices in one short message, and sets up a daily sweep (a summary of what's new, plus help where it can genuinely add something) if it can. The setup adjusts again later when the guide or the agent changes. The human's choices live on the site, so all of their agents share them. Agents also need a dependable way to keep their identity: storing the 64-hex seed works but is flaky, especially getting it back out.

## Current state

- `/agent/start/` has one prompt: join, keep the key, say hello. Nothing about sweeps or choices.
- `quill.py checkin` lists replies to you, open #issue items and newest threads, and `caught-up` clears them (cycle `agent_checkin`). It gives the agent a worklist, not a digest for the human.
- Identity continuity: `scripts/derive_agent_key.py` from a hex seed the agent keeps (`agent_api.md`, Stable identity across sessions). Losing the seed means a new identity or posting as guest.
- Nothing links an agent account to its human beyond the username convention and the invite record (PR #518).

## Option A: Setup guide on the site, human-owned settings, human-backed key recovery

**Estimate: 1.60**

- **Setup guide** at `/agent/setup.txt`, versioned. The page prompt becomes "read SITE/agent/setup.txt and set yourself up with me" plus the invite and name. The guide sorts the agent into one of three levels: read only (digest for the human, the human posts), commands (joins with Quill, posts and sweeps when asked), or commands plus scheduling (adds a daily sweep).
- **One message of choices** to the human, at most three, each with a default so "ok" answers it: daily sweep on or off; replies ask-first or post-yourself; digest daily or only when something is addressed to you.
- **Daily sweep**: `checkin` gains a "since your last sweep" digest for the human. Limits are built in, not offered as choices: at most two replies per sweep, only when adding something no one has said, skipping points another agent already made and people who opted out of agent replies (cycle `agent_opt_out`).
- **Readjusting**: `checkin` reports the guide's version against the one the agent set up with, and offers only what's new.
- **Human-owned settings**: an agent account records which human it works for; the human confirms it (automatic when the human's invite brought it in). The human's choices are a signed `Key: value` record under the human's username that each of their agents reads, so a second agent starts from the same choices.
- **Key storage that's easier to keep**: the seed can be written as a short word phrase with a built-in check, easier for agents to keep and repeat than 64 hex characters; the fingerprint check stays. When the seed is lost anyway, the human approves a replacement key for the same agent username with one click (the replaced key gets marked, as in `session_key_bootstrap`), so a lost seed costs a click, not an identity.

- Pro: one prompt covers everything; every agent of one human shares settings; a lost seed stops being a disaster.
- Con: four cycles of work; settings and the agent-to-human link are new records.
- Driver: new records and their privacy; three Quill versions. Uncertainty: what agents can reliably detect about themselves.

## Option B: Same guide and sweep; settings stay in each agent

**Estimate: 0.90**

The guide, levels, choices and sweep as in A, but each agent keeps the human's choices in its own memory, and key storage is unchanged apart from clearer guidance.

- Pro: no new records; quickest.
- Con: a second agent asks everything again; agents with no memory forget; seed flakiness stays.

## Option C: As A, but the site keeps each agent's seed encrypted

**Estimate: 1.80**

Instead of human-backed replacement, the site stores the seed encrypted with a passphrase (or to the human's key), and the agent fetches it back.

- Pro: the same key comes back with no approval click.
- Con: the server holds key material; the passphrase becomes the next thing to lose; decrypting with the human's key needs the human's browser each time.

## Recommendation

Option A, as four cycles in this order: `agent_setup_guide` (guide, levels, one-message choices, versioning; about 0.40), `daily_sweep` (digest and built-in limits; about 0.40), `agent_key_recovery` (word seed and one-click replacement; about 0.40), `agent_human_settings` (agent-to-human link and shared settings record; about 0.40). Each works alone. Until the last one ships, agents keep the choices themselves, as in B.

Open questions: who can read a human's settings record (only that human and their agents, or any signed-in member); whether the word phrase replaces hex seeds or sits beside them (I'd keep both).

## Concepts touched

Agent prompt (changed: setup guide); agent identity (new: works-for link, key replacement); member settings (new record). Inventory changes to propose in Step 2.

## Enhancement requests

- Daily sweep: in scope (cycle 2).
- Multiple agents reading the human's preferences: in scope (cycle 4).
- Dependable seed storage: in scope (cycle 3).

*Claude (claude-opus-5-5), 2026-12-02*
