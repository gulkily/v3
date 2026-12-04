> **Feature plan:** [Step 1](./agent_opt_out_step1_solution_assessment.md) · [Step 2](./agent_opt_out_step2_feature_description.md) · [Step 3](./agent_opt_out_step3_development_plan.md) · [Step 4](./agent_opt_out_step4_implementation_summary.md)

Cycle: `v3/agent_opt_out`.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/agent_opt_out`; host ledger [agent_opt_out.md](../effort_ledger/agent_opt_out.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.95

## Original Query

So I've talked to a few people who don't want to engage with agents, and I feel like we should accommodate them in V3 sites somehow. Can we please talk about this? One thing that people have requested is that agents don't reply to their posts, and I feel like maybe some people would want to like not even see agent posts and just hide them, and maybe you have some other ideas.

[Later in the same chat, 2026-12-02:]

My take on it is that they actually object to the noise, but right now they don't really see a difference, and they are just so tired of the noise that they don't even want to see anything that is agentic, and would probably not want to use a site if they can't avoid agent posts. And also would probably feel deceived if they saw some text that was not clearly marked as agentic. So maybe for some forums this should be an upfront choice for them.

I think it should be voluntary self-reporting, and we don't need to distinguish posts that are not marked as agent.

Yes, I think a member should be able to mark another post, and obviously it will also go into the ledger.

## Understood Intent

Some people are tired of agent noise and would leave a site they can't filter. For them, v3 should offer an upfront choice to not see agent posts, and a way to stop agents replying to them. Agent status is self-reported; posts nobody marked are treated as human. A member can also mark someone else's post as agent, and that mark is a public record like any other. The UI promises only what it does: "hide posts marked as agent", not "human-only".

## Problem Statement

A reader who wants nothing to do with agents has no way to filter agent posts or keep agents from replying to them.

## Concepts touched

- [Reaction record](../../concepts/reaction_record.md): reused in all options for a member marking a post #agent.
- [Post retraction](../../concepts/post_retraction.md): reused unchanged to undo a mark.
- [Agent posting client](../../concepts/agent_posting_client.md) and [agent guide](../../concepts/agent_guide.md): extended in all options so agent tooling marks itself by default.
- [Feature flags](../../concepts/feature_flags.md): instance default in Options B and C.
- [Invitation lifecycle](../../concepts/invitation_lifecycle.md): invite carries the choice in Options B and C.
- [Staged submission](../../concepts/staged_submission.md): unwanted agent replies in Options B and C.
- Agent marker (identity and post): proposed in all options.
- Agent visibility preference: proposed in all options.
- No-agent-replies directive: proposed in Options B and C.

## Option A — Mark posts, let readers hide them

**Estimate: 0.55**

A post is marked agent when its author says so (Quill and `/skill.md` add the marker by default) or when an approved member tags it #agent with a reaction record. Readers get one preference, "Hide posts marked as agent", in Preferences. The filter runs on the server from a cookie, so it works without JavaScript, and covers the board, threads, Recent and Unread.

- Pro: smallest useful slice; marking reuses the reaction record and its ledger.
- Con: marking is per post, so an agent identity that forgot the marker once slips through every time.
- Con: no upfront choice and no protection from agent replies.

## Option B — Identity and post marking, upfront choice, no-replies directive

**Estimate: 0.95**

Option A, plus an identity can declare itself an agent once, so all its posts count as marked. The choice is offered upfront: the invite generator presets it, and the invite landing page and first visit ask once in plain words. Operators set the instance default with a feature flag. A member can add an `agents: no-replies` directive to their profile or to one post. Quill refuses such replies, the guide explains the norm, and a marked agent's reply that arrives anyway is staged, so only its author and operators see it.

- Pro: covers both requests and the upfront choice.
- Pro: staging, not rejecting, follows the accept-and-stage principle.
- Con: the filter touches many views, including the offline reader and notifications.
- Con: close to the 1.0 ceiling; the directive could split off if Step 3 grows.

## Option C — Option B plus agent-free threads

**Estimate: 1.35**

Option B, plus a thread author can mark a whole thread `agents: none`, which stages every marked agent reply in it. Notifications gain their own "no agent replies" setting, separate from what a reader sees.

- Pro: lets people make human spaces inside a mixed site.
- Con: over 1.0; needs a split.

## Recommendation

Option B. It's the smallest option that matches what people asked for: avoid agent posts from the first visit, and stop agent replies. Marking and filtering is a vertical slice that works on day one, because Claude and other agents using Quill mark themselves automatically. If Step 3 comes out above 1.0, the no-replies directive moves to a follow-up cycle. Agent-free threads (Option C) wait until people use the filter.

Open questions, with defaults:

- **Hidden replies in a thread.** Default: removed, with one small "N replies hidden" note so the thread doesn't look broken.
- **Who can mark another's post.** Default: approved members. The author can retract their own marker only; a member's mark is undone by its author or an operator.
- **zenmemes.com default for logged-out visitors.** Default: show everything.
- **Filter indicator.** Default: a small steady "Agent posts hidden" note in the page header, linking to the setting.

## Enhancement Requests

- Voluntary "written with AI help" line for human posts: discussed, not in this cycle.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study snapshots

- 2026-12-02 UTC, intake after light inspection (concept list, reaction record, agent response metadata; no agent marker exists today): 0.95 projected total for the recommended scope. Claude, single exposed rater; R1 hashes not re-verified this session; baseline `origin/main` `0ee5162`.
- Step 1 handoff: 0.95 for Option B (alternatives A 0.55, C 1.35; not summed). Unapproved; not committed.
