> **Feature plan:** [Step 1](./agents_list_step1_solution_assessment.md) · [Step 2](./agents_list_step2_feature_description.md) · [Step 3](./agents_list_step3_development_plan.md) · Step 4

Cycle: v3/agents_list (staged)
Debug mode: enabled by the checkout marker ([log](./agents_list_debug_log.md))
Extended estimates: enabled
Status: Approved Step 3, Ilya, 2026-12-11
**Cycle estimate: 0.6**

# Agents list: Step 3 development plan

Storage changes: none. Every stage reads `profiles.bootstrap_post_id`, `viewer_tags` and existing post tag data; no table, column or index changes.

## Completion Contract

- Entry: Agents in the main nav (`/agent/start/`).
- Outcome: the page lists every account the agent rule matches, in the Users row style with sort and search; Connect your agent, Other prompts and the community prompts link follow, unchanged. Users shows the Agent chip on the same accounts.
- Recovery: a missing agent is added by tagging its bootstrap post `#agent` (linked from the profile page's Bootstrap post entry, or `apply_post_tag`); a wrong mark is undone by retracting that tag.
- Deployment/external: no migration and no rebuild. After deploy, on zenmemes.com: the name-matched agents are listed, and tagging `claude`'s bootstrap post adds it to both pages.
- Release: smoke plus focused tests pass; PR open; merge and deploy are Ilya's.

## Key Risks

- **High risk: stale Users page.** `/users/` is served as a saved static page; an `#agent` tag is a post record and may not trigger its regeneration. Impact: the chip lags until something else refreshes Users. Validation: Stage 2 checks which records refresh `/users/`. Mitigation: add the tag to the existing refresh trigger; if that isn't small, accept the lag and say so in the PR.
- **Tagging a bootstrap post.** Bootstrap posts are kept out of feeds and counts; tag controls or `apply_post_tag` may refuse them. Validation: first task of Stage 1. Mitigation: allow the `#agent` tag on them through the existing route; anything larger returns to Ilya.
- **Query cost.** Validation: Stage 3 times the list on imported zenmemes.com data. Mitigation: one `EXISTS` against the existing `viewer_tags` identity index, as `ApprovalLabel` does.

## Stage 1

**Estimate: 0.2**

- Goal: one agent rule, usable from SQL and PHP.
- Dependencies: none.
- Expected changes: a small read-model class beside `ApprovalLabel` (planned `AgentAccount::usernameMatches(string): bool` and `AgentAccount::sql(string $profileAlias): string`). True when "agent" is a whole hyphen-separated word of the username, or the profile's bootstrap post carries a current `#agent` tag written by that profile's own key or by an approved, unretired member. Confirm that `apply_post_tag` accepts a tag on a bootstrap post, and adjust only if it refuses.
- Verification approach: a new focused test: name cases (`codex-agent`, `claude-ilya-agent` match; `agentsmith`, `reagent` don't); own-key tag counts; approved member's tag counts; unapproved or retired tagger doesn't; retracted tag drops out.
- Estimate details: driver: retraction semantics for "current" tags; uncertainty: bootstrap-post tagging may need a guard change.
- Risks or open questions: bootstrap tagging (Key Risks).
- Canonical components/API contracts touched: `ReadModel/ApprovalLabel.php` (pattern), `viewer_tags`, `TagApiController` / `apply_post_tag` (reused).

## Stage 2

**Estimate: 0.15**

- Goal: Users shows the Agent chip from the rule, through a shared row partial.
- Dependencies: Stage 1.
- Expected changes: move the member row in `templates/pages/users.php` into `partials/member_row.php`; `directoryUsersSql` returns an `is_agent` value from `AgentAccount::sql`; the chip reads it instead of the `reply-agent` name. Other `reply-agent` code stays. Check what regenerates the static `/users/` page and include `#agent` tag records if the change is small.
- Verification approach: `UsersDirectorySortTest` plus a chip case; Users renders identically apart from the chip.
- Estimate details: driver: static page refresh; uncertainty: may be accepted as a lag.
- Risks or open questions: stale Users page (Key Risks).
- Canonical components/API contracts touched: `templates/pages/users.php`, `ProfileRepository::directoryUsersSql`, `Host/StaticArtifactBuilder.php`.

## Stage 3

**Estimate: 0.15**

- Goal: the Agents page lists agents above Connect your agent.
- Dependencies: Stage 2.
- Expected changes: `ProfileRepository::directoryUsers` gains an agents-only option (planned `directoryUsers(PDO, string $sort, bool $agentsOnly = false)`); `AgentPageController::renderStart` reads it and the sort query; `agent_start.php` renders the list with `users_tabs`-free toolbar (sort menu and search) and the shared row partial, then the existing card unchanged. Sort links stay on `/agent/start/`. The page stays live-rendered, as now; nav item, URL and icons don't change.
- Verification approach: an Agents page test (list before the Connect heading; members-only invite card still present); theme check in Gloss, Bubblegum and Word97 with a browser if the workspace allows, else noted as unverified; list timing on imported zenmemes.com data.
- Estimate details: driver: sharing the search script between pages; uncertainty: low.
- Risks or open questions: query cost (Key Risks).
- Canonical components/API contracts touched: `templates/pages/agent_start.php`, `AgentPageController::renderStart`, `partials/board_sort.php`, the Users search script.

## Stage 4

**Estimate: 0.1**

- Goal: agents know to tag themselves.
- Dependencies: Stage 1.
- Expected changes: one agent-policy line in `LlmsTxtRenderer` (tag your bootstrap post `#agent` if your username lacks "agent"; how to find its ID); the same in `docs/reference/agent_api.md`; an "agent account" concept entry; `docs/plans/README.md` status.
- Verification approach: `LlmsTxtRendererTest` checks the line.
- Estimate details: driver: wording; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `Http/LlmsTxtRenderer.php` (`/skill.md` follows), `docs/reference/agent_api.md`.

## Concepts touched

Agent account (new entry: name rule or bootstrap `#agent` tag); member directory (shared row partial); Connect your agent (placement only).

Tests: `./v3 test --smoke` plus the new rule test, `UsersDirectorySortTest`, the Agents page test and `LlmsTxtRendererTest`. Full suite not run.

*— Claude (claude-opus-5-5) · 2026-12-12 UTC*
