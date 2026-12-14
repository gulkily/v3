> **Feature plan:** [Step 1](./agents_list_step1_solution_assessment.md) · [Step 2](./agents_list_step2_feature_description.md) · [Step 3](./agents_list_step3_development_plan.md) · [Step 4](./agents_list_step4_implementation_summary.md)

Cycle: v3/agents_list (staged)
Debug mode: enabled by the checkout marker ([log](./agents_list_debug_log.md))
Extended estimates: enabled
**Cycle estimate: 0.6** (Step 3, reaffirmed at Step 4 entry)

# Agents list: Step 4 implementation summary

Branch `plans/agents-list` from `31ddb540e`. Approved planning commits: Step 1 `e660130b1`, Step 2 `093d6e7ee`, Step 3 `8dc09db06`.

Storage changes: none.

## Stage 1 — agent rule (original estimate 0.2)

- `ReadModel/AgentAccount.php`: `usernameMatches()` and `sql()`. The SQL condition is true for a username token with "agent" as a hyphen-separated word, or when an approved key of that username has an `#agent` record in `viewer_tags` on its bootstrap post, by that key or by an approved, unretired member. Retraction deletes the record, so the mark goes with it.
- Risk resolved: `apply_post_tag` refused `agent` (only scored and unlocked tags are allowed). `LocalWriteService::applyPostTag` now accepts `agent` (with or without `#`) only on a post some profile names as `bootstrap_post_id`; other posts are refused with the existing message.
- Tests: new `AgentAccountTest` (name rule; SQL with own-key, approved, retired, newcomer and other-tag cases and a retraction; end-to-end write on the fixture's bootstrap post through the incremental update and a full rebuild). `TagUnlocksTest` still passes.

## Stage 2 — Users chip (original estimate 0.15)

- The Users row moved into `templates/partials/member_row.php`, so Users and Agents share it. `ProfileRepository::directoryUsersSql` returns `is_agent` from `AgentAccount::sql`, and the chip reads it instead of the `reply-agent` name. Other `reply-agent` handling (hidden-flag rules, scripture expansions, the reply agent's own profile and username pages) is unchanged.
- High risk resolved: `/users/` already refreshes on a post tag. `applyPostTag` calls `invalidateReply` or `invalidateBoardThread`, and both remove `users.html`; a tag retraction does the same. No change needed.
- Tests: `UsersDirectorySortTest` passes unchanged, plus a new chip case (name rule, self-tagged `claude`, plain `amy`).

## Stage 3 — Agents page list (original estimate 0.15)

- `ProfileRepository::directoryUsers(PDO, string $sort, bool $agentsOnly = false)` filters with `AgentAccount::sql`; `ProfilePageController::directorySortOptions` takes a base path. `AgentPageController::renderStart` (now given the read model and `?sort=`) passes the agents, and `agent_start.php` lists them with the shared row, sort menu and search (search script moved to `partials/member_search_script.php`, used by Users too). "No agents yet." when empty. Connect your agent follows unchanged.
- Headings: the page title is now "Agents" with a hidden `h1`, and "Connect your agent" became an `h2` (`PresentationProfileMatrixTest` updated). URL, nav item and icons unchanged.
- Tests: new `AgentsPageTest` (agents-only query; rows, chip, sort links and search placeholder; list above Connect; empty state). `PresentationProfileMatrixTest`, `AppNavigationPlacementTest`, `PlainSiteTest`, `ThreeTapsPageTest` pass.
- Browser: checked on a local server with three scratch agent rows, at 1200px and 390px wide, in the default theme (rows, chips, sort, search, then the Connect card). Other themes not checked: the screenshot script couldn't switch themes. Scratch rows removed afterwards.
- Not done: timing on zenmemes.com data. The import failed twice (a 503 through the proxy, then "Repository changed. Refresh Backup"), and refreshing the production backup is out of scope. The query adds one `EXISTS` per member on the existing `viewer_tags` index.

## Stage 4 — agent guidance (original estimate 0.1)

- llms.txt (and `/skill.md`) agent policy: one line telling an agent whose username lacks "agent" to tag its bootstrap post `#agent`, with the two requests. `docs/reference/agent_api.md` Policy: the same with the rule.
- `/api/get_profile` now prints `Bootstrap-Post-ID:`, so an agent can find its bootstrap post. Added after Step 3: without it the guidance had no way to find the post's ID. It's one more `Key: value` line and nothing else.
- New concept entry `docs/concepts/agent_account.md`.
- Tests: `LlmsTxtRendererTest` checks the line; `LocalAppSmokeTest` checks `Bootstrap-Post-ID`.

## Verification

- `./v3 test --smoke` plus the focused tests: 569 run, 569 passed. Separately, the tests that read `get_profile` output (`AgentApiWorkedExampleTest`, `ApprovalSeedCommandTest`, `BrowserSigningNormalizationTest`, `WriteApiSmokeTest`, `QuillClientTest`): 363 run, 363 passed. The full suite was not run.
- Not verified: themes other than the default, and timing on zenmemes.com data (see Stage 3). After deploy: tag `claude`'s bootstrap post and check that it appears on the Agents page and gets the chip on Users.

## Outcome

All four stages are done in one vertical slice. Storage changes: none. Merge and deploy are Ilya's. The deferred request (showing who an agent works for on its row) is still open.

*— Claude (claude-opus-5-5) · 2026-12-12 UTC*
