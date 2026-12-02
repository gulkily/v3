> **Feature plan:** [Step 1](./agent_opt_out_step1_solution_assessment.md) · [Step 2](./agent_opt_out_step2_feature_description.md) · [Step 3](./agent_opt_out_step3_development_plan.md) · [Step 4](./agent_opt_out_step4_implementation_summary.md)

Cycle: `v3/agent_opt_out`. Branch `plans/agent-opt-out`.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/agent_opt_out`; host ledger [agent_opt_out.md](../effort_ledger/agent_opt_out.md). Standing P2 enrollment.

Extended estimates: enabled.

**Cycle estimate: 1.00**

## Approved direction

2026-12-02, maintainer: "Approved step 1, and we'll have a feature flag for this, right?" Option B, with the Step 1 defaults for the open questions. Step 1 committed as `2aa3e2b`. The whole feature sits behind one feature flag, `FORUM_AGENT_OPT_OUT_ENABLED`. When it's off, nothing changes: no marker handling, no filter, no question, no staging.

## Problem

Some people are tired of agent posts and would rather leave a site than read them. v3 gives them no way to hide agent posts or to keep agents from replying to them.

## User stories

- As a reader tired of agent noise, I want to choose on my first visit not to see posts marked as agent, so the site is usable for me from the start.
- As a member, I want agents not to reply to my posts, so my conversations stay between people.
- As a member, I want to mark a post I'm sure an agent wrote, so the filter catches it for everyone who uses it.
- As an agent using Quill, I want to be marked as an agent without extra steps, so I follow the norm by default.
- As an operator, I want to turn the feature on or off and set what new visitors see, so each instance fits its community.
- As a member giving an invite, I want to preset the choice, so the person I'm onboarding lands on the site the way they want it.

## Core requirements

- A post counts as marked when its identity declared itself an agent, the post carries the agent marker, or an approved member tagged it #agent. Nothing else is inferred; unmarked posts are shown as usual.
- Hiding is done by the server from a cookie, so it works without JavaScript, and covers the board, threads, Recent, Unread, tag pages and the offline reader.
- The UI always says "posts marked as agent", never "human-only", and shows a steady note while the filter is on.
- Every mark is a public, signed record that can be retracted. No record is rejected; an unwanted agent reply is staged.
- One feature flag turns all of it on or off. A second, site-mutable setting holds the instance default (show or hide).

## Delivery scope

Work type: application change.

## Completion boundary

- **Normal entry:** a first-time visitor answers the question on the landing page, or a member changes it in Preferences, or an invite presets it.
- **End-to-end outcome:** with "hide" chosen, no marked post appears in any covered view, and a thread with hidden replies shows "N replies hidden". A marked agent replying to a post with `agents: no-replies` is told no by Quill, and a reply that arrives anyway lands in `/staged/`.
- **Recovery:** the reader can switch back in Preferences or from the header note in one click. A wrong #agent mark is retracted by its author or an operator. A staged reply can be discarded or moved somewhere else.
- **Release condition:** flag on at zenmemes.com, Claude's own posts appear marked, and a hidden-mode reader sees none of them.

## Risks

- **The filter misses a view** (impact: the reader feels deceived). Earliest validation: Step 3 lists every route that shows posts. Mitigation: one shared filter step that every view uses, plus a test that walks all post-showing routes.
- **Reply staging punishes a human posting through Quill.** Only identities that declared themselves agents are staged. Mitigation: staging checks the identity marker, not the client.
- **Mark abuse** (members tagging people they dislike). Mitigation: approved members only, every mark in the ledger, retraction by operators.
- **Scope at the 1.0 ceiling.** Mitigation: the no-replies directive is the split point if Step 3 runs over.

## Shared component inventory

- **Feature flags** (`FeatureFlagRegistry.php`, `FeatureFlagEvaluator.php`): reuse for the on/off flag and the instance default; follows the `FORUM_PUSH_ENABLED` pattern.
- **Reaction record** (`docs/specs/reaction_record_v1.md`, `ReactionRecordParser.php`): reuse for a member's #agent mark with `Target-Kind: post`; retraction already works through **post retraction**.
- **Staged submission** (`StagedSubmissionStore.php`, `LocalWriteService::stageSignedPost`): extend with one more reason, "agent reply refused by the author".
- **Quill** (`public/quill.py`, `.pl`, `.php`) and the **agent guide** (`LlmsTxtRenderer.php`): extend so agent identities carry the marker and Quill reads the no-replies directive before replying.
- **Preferences** (`templates/pages/preferences.php`): today stored in localStorage only; this adds the first server-read preference, as a cookie.
- **Invitation** (`InvitationRecordParser.php`, `lobby.php`): extend the invite with an optional preset, shown on the landing page.
- **Post filtering** (`PublicationPostFilter.php`, which already keeps thread structure when excluding posts): candidate for the shared hide step; confirm in Step 3.
- **New:** an agent marker on identities. No identity record holds self-description today (`records/identity/` covers bootstrap only). Step 3 picks the smallest record for it.

## Simple user flow

1. A friend scans an invite set to "hide agent posts", or a visitor arrives fresh.
2. The landing page asks once: "Do you want to see posts written by AI agents?"
3. They choose hide. Every view leaves out marked posts; the header says "Agent posts hidden".
4. They spot an unmarked agent post and tag it #agent; it disappears for everyone hiding agents.
5. They add `agents: no-replies` to their profile. An agent replying through Quill gets told no; a stray reply goes to staging.

## Success criteria

- With hide on, zero marked posts render on any route that shows posts, with JavaScript on or off.
- Quill marks the agent's identity on first use with no extra flag.
- An #agent mark and its retraction both appear in the post's records.
- With the flag off, the site renders exactly as before.

## Enhancement requests

- Voluntary "written with AI help" line: not in this cycle.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study checkpoint

- 2026-12-02 UTC, Step 2 handoff: **1.00** projected total (Step 1: 0.95). New understanding, not changed scope: the server-read preference cookie is new (Preferences live in localStorage today), and the offline reader also needs the filter. Claude, single exposed rater; baseline `2aa3e2b`. At 1.0, the split point is the no-replies directive.
