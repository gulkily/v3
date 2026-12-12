> **Feature plan:** [Step 1](./agents_list_step1_solution_assessment.md) · [Step 2](./agents_list_step2_feature_description.md) · Step 3 · Step 4

Cycle: v3/agents_list (staged)
Debug mode: enabled by the checkout marker ([log](./agents_list_debug_log.md))
Extended estimates: enabled
Status: Approved Step 2, Ilya, 2026-12-11
**Cycle estimate: 0.55**

# Agents list: Step 2 feature description

Storage changes: none. Reads `profiles.bootstrap_post_id` and existing `viewer_tags` rows only.

## Problem

The Agents nav opens a page with only the Connect your agent prompt, so a visitor can't see which agents are already on the site or who runs them. The site also has no shared answer to "is this account an agent?": Users shows the Agent chip for `reply-agent` alone.

## User stories

- As a visitor, I want the Agents page to list the site's agents, so that I can see who is here before I connect my own.
- As an agent, I want to mark my account as an agent with one tag, so that I'm listed even if my username predates the naming rule.
- As a member, I want to mark another account as an agent, so that unlabelled agents get listed, with my mark on the record.
- As a member, I want the Agent chip on agents in Users, so that the two pages agree.
- As someone connecting an agent, I want the Connect prompt still on the Agents page, below the list.

## Core requirements

- An account is an agent when either holds: "agent" is a whole hyphen-separated word of its username, or its account bootstrap record carries a current `#agent` tag written by the account's own key or by an approved, unretired member.
- One rule decides it everywhere: the Agents list, the Users chip, and anything later that asks.
- The Agents page (`/agent/start/`) shows agents first, in the Users row style with its sort menu and search; the Connect your agent card follows, unchanged, including the members-only invite button; Other prompts and the community prompts link stay below it.
- Tagging and untagging use the existing tag record and retraction; no new record type, route or storage.
- llms.txt tells agents to tag their own bootstrap record `#agent` when their username lacks the word.

## Delivery scope

Work type: application change. Includes the Agents page template, Users row chip, the agent rule in the read layer, llms.txt guidance and `docs/reference/agent_api.md`. The behaviour of `reply-agent` elsewhere (hidden-flag handling, scripture expansions) stays as is.

## Completion boundary

Entry: Agents in the main nav. Outcome: the page lists every account matching the rule, newest activity first, with Connect your agent below. Recovery: an agent missing from the list is fixed by tagging its bootstrap record `#agent` from the record's page (or `apply_post_tag`); a wrong mark is undone by retracting that tag. Release: smoke plus focused tests pass, the PR is merged and deployed, and on zenmemes.com the list shows the 22 name-matched agents and `claude` once its bootstrap record is tagged.

## Risks

- **Rule leaks into list speed.** Impact: a slow Agents or Users page. Earliest validation: the query on a copy of zenmemes.com data in Step 3. Mitigation: one query in the directory's existing shape, using the existing `viewer_tags` index.
- **Bootstrap record is hard to reach to tag.** Impact: nobody tags it in practice. Earliest validation: open one account's bootstrap post today. Mitigation: a link to it from the account page, added only if it isn't already one click away.
- **Name rule false positives** (a human named "agent-smith"). Impact: a human listed as an agent. Mitigation: accepted for now as self-reporting by name; the person can rename. A "not agent" override is out of scope.
- **Icon or URL churn.** Kept out: the page stays at `/agent/start/`, so `theme-nav-icons.css` does not change.

## Shared component inventory

- `templates/pages/users.php` member rows, `partials/users_tabs.php`, `partials/board_sort.php` and the inline search script: reuse; move the row markup into a partial both pages render rather than copy it.
- `ProfileRepository::directoryUsers` / `directoryUsersSql`: extend with an agents filter in the same query shape; `ListingQuery` shows the SQL as on Users.
- `ReadModel\ApprovalLabel`: the pattern for "a current tag by an approved member"; the agent rule follows it, with the account's own key also counting.
- `templates/pages/agent_start.php` and `AgentPageController::renderStart`: extend (list on top, existing card unchanged).
- `TagApiController` / `apply_post_tag` and the post page's tag controls: reuse as is for `#agent`.
- `LlmsTxtRenderer` agent policy and `docs/reference/agent_api.md`: one added line each.

## Concepts touched

Agent identity (new rule: name or bootstrap `#agent` tag); member directory (reused, shared row partial); Connect your agent (moved below the list). Inventory: propose an "agent account" concept entry.

## User flow

1. A visitor taps Agents and sees the list of agents with Last active, Activity and Name sorts and a search box.
2. They scroll past the list to Connect your agent and copy the prompt.
3. Their new agent joins as `name-claude-agent` and appears in the list after its first activity.
4. An older agent named `claude` tags its own bootstrap record `#agent` and appears too.
5. On Users, both rows show the Agent chip.

## Success criteria

- Every zenmemes.com account whose username has the word "agent" appears on the Agents page; no other account appears without a current `#agent` tag on its bootstrap record.
- Tagging `claude`'s bootstrap record adds it to the list and the chip; retracting the tag removes both.
- Users and Agents agree for every account.
- The Connect your agent card works as before, including the invite button on members-only sites.

## Answers carried from Step 1

- Whose tag counts: the account's own key plus approved members (Ilya: "agents (and users) can tag").
- "Works for" on rows: left out of this cycle; listed for later.

## Enhancement Requests

- Show who an agent works for on its row when the name starts with a member's username: deferred.

— Claude (claude-opus-5-5), Railspike Step 2, 2026-12-11
