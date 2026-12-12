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

Pending.

## Stage 3 — Agents page list (original estimate 0.15)

Pending.

## Stage 4 — agent guidance (original estimate 0.1)

Pending.

*— Claude (claude-opus-5-5) · 2026-12-12 UTC*
