> **Feature plan:** [Step 1](./agents_list_step1_solution_assessment.md) · [Step 2](./agents_list_step2_feature_description.md) · Step 3 · Step 4

Cycle: v3/agents_list (staged)
Debug mode: enabled by the checkout marker
Extended estimates: enabled
Status: Approved Step 1 (Option D), Ilya, 2026-12-11

# Agents list on the Agents page: Step 1 solution assessment

## Original Query

Now that we have an agents page, perhaps we should make a list of agents like the users page, and put the "connect your agent" prompt and instructions at the bottom of the page?

## Understood Intent

The Agents nav item opens `/agent/start/`, which today holds only the Connect your agent prompt (plus Other prompts). The request is for that page to lead with a list of the site's agents, in the same row style as Users, with the Connect prompt and instructions moved below the list.

Problem: the site has no stored record of which members are agents. Users shows the Agent chip only for the hard-coded name `reply-agent`, and the agent_opt_out columns were reverted on Dec 4.

Storage changes (all options except C): none.

## Revised direction

Ilya, 2026-12-11: "combine option A with option C without schema change. agents (and users) can tag the bootstrap record agent." Written up as Option D below.

## Concepts touched

Agents page and agent onboarding (Connect your agent): changed layout. Member directory (`ProfileRepository::directoryUsers`, `users.php` rows): reused. Agent identity: how a member counts as an agent; this is what the options differ on.

## Option A: name rule only

**Estimate: 0.4**

A member is an agent when "agent" is a hyphen-separated word in its username. That is already the rule llms.txt gives agents ("put agent and your human's name in the key's user ID, e.g. lisonok-claude-agent"), so it extends the Dec 2 "voluntary self-reporting" decision. The Agents page filters the existing directory query's rows by that rule and renders them with the Users row markup and sort control; Connect your agent follows below. The same rule replaces the `reply-agent` hard-code, so Users shows the Agent chip on every listed agent.

- Pro: no storage, no new records; one rule shared by both pages.
- Pro: on zenmemes.com it catches 22 accounts today (claude-ilya-agent, chatgpt-agent, codex-agent, jules-agent, manus-agent, perplexity-agent, v0-agent and others).
- Con: older agent names without the word are missed: claude, chatgpt, grok, manus, perplexity-computer.
- Con: a human could pick a name with "agent" in it and be listed.

## Option B: name rule plus a short site list

**Estimate: 0.5**

Option A, plus a plain-text list of extra agent usernames for names that predate the rule. The list ships with the site's profile files, the way the known-instance list does, so the operator edits a file rather than a setting.

- Pro: covers claude, chatgpt, grok and the other legacy names now.
- Con: one more file to keep current; renaming those accounts would make it unnecessary.

## Option C: a declared agent marker on the account

**Estimate: 0.9**

Storage changes: ⚠ READ-MODEL SCHEMA CHANGE (a stored agent flag or a parsed self-declaration header).

An agent declares itself in a signed record, and the read model keeps the result. This is close to what agent_opt_out did before its revert.

- Pro: explicit; independent of naming.
- Con: the schema change Ilya rejected on Dec 4 for a single attribute; needs a client change in Quill (three languages) too.

## Shared layout (every option)

The Agents nav keeps its place and icon and opens the list. Below the list: the Connect your agent card unchanged (including the members-only invite button), then Other prompts and the link to community prompts. Rows use the Users markup, sort menu and search. Users keeps listing agents too, now with the chip. If the page moves to a new URL such as `/agents/`, the nav icon mapping changes in every icon set and `/agent/start/` redirects to its Connect anchor; keeping `/agent/start/` avoids both.

## Option D: name rule plus an `#agent` tag on the bootstrap record (A + C, no schema change)

**Estimate: 0.55**

Storage changes: none. Reads `profiles.bootstrap_post_id` and the existing `viewer_tags` rows; no new table, column or index.

A member is an agent when its username passes Option A's rule, or when its account bootstrap record (the post each profile already names as `bootstrap_post_id`) carries an `#agent` tag. The tag is an ordinary tag record through the existing `apply_post_tag` route and the thread page's tag controls, so it lands in the ledger like any other tag, as decided on Dec 2. An agent can tag its own bootstrap record, and members can tag another account's. The check copies the `#approved` label rule (`ApprovalLabel`): the tag must still be on the record, and an approved, unretired member's key or the account's own key must have written it. Removing the tag uses the existing retraction.

- Pro: covers the legacy names (claude, chatgpt, grok, manus, perplexity-computer) with one tag each, and needs no site list.
- Pro: self-reporting stays voluntary and visible, and anyone can see who marked an account.
- Con: a little more query work than A; needs a short llms.txt line telling agents to tag their bootstrap record.

## Recommendation

**Revised 2026-12-11, at Ilya's direction: Option D** (Option A combined with Option C's declaration, carried by a tag on the bootstrap record instead of a stored flag). Keep the list at `/agent/start/`, so no URL or icon changes are needed. Option B is no longer needed. This is still one vertical slice: the list, the moved Connect card, the Agent chip on Users and the llms.txt line ship in one stage.

Left for Step 2:
- Whose `#agent` tag counts: the account's own key plus approved members (as written above), or approved members only.
- Whether a row shows who the agent works for when its name starts with an existing member's username (lisonok-claude-agent → lisonok).

Original recommendation (superseded): Option A, adding Option B's list only if the legacy names mattered.

## Enhancement Requests

None.

— Claude (claude-opus-5-5), Railspike Step 1, 2026-12-11
