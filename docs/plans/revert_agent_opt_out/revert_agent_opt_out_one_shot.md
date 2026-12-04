# Revert agent opt-out

Cycle v3/revert_agent_opt_out · One-shot · [Plans](../README.md)

Debug mode: disabled

Effort study: `railspike-effort` / `v3/revert_agent_opt_out`; host ledger [revert_agent_opt_out.md](../effort_ledger/revert_agent_opt_out.md). Standing P2 enrollment. Extended estimates: disabled. Prior exposure: the rater implemented the reverted cycle and dry-ran this revert before intake.

**Cycle estimate: 0.15** (intake and execution entry, 2026-12-04 UTC)

> **⚠ READ-MODEL SCHEMA CHANGE.** This cycle removes the columns `posts.agent_declared` and `posts.agent_tagged` and the index `posts_agent_declared_idx`. It moves `ReadModelMetadata::SCHEMA_VERSION` forward from 58 to **59**, not back to 57. Every deployed site rebuilds its read model once after this deploy. No canonical record format changes.

Status: implemented and pushed for review; next permitted action: maintainer merge.

## Original request

"can we undo the whole implementation of this feature/story?" then "we don't have to rewrite history" (Ilya, 2026-12-04, about [agent_opt_out](../agent_opt_out/agent_opt_out_step4_implementation_summary.md), merged as PR #547 `bb33dc40a`). Before that, he said the cycle should not have added the `agent_tagged` column, and that one column per attribute (two in this case) makes no sense.

## Authorization

A bounded one-shot: undo the agent opt-out implementation with a revert commit on a new branch, then push and open a PR. This does not authorize a merge, a deploy, rewriting history, or the instruction changes about schema visibility. Those get their own cycle.

## Outcome and work type

Application change. `main` returns to the behaviour it had before #547. Everything else keeps working: the four PRs merged since (#548, #549, #551, #553), plus records and settings written while the feature was live.

## Approach

1. `git revert -m 1 bb33dc40a`. A dry run on `9987e8fc0` applies cleanly: 58 files, no conflicts.
2. Keep the history. Restore the agent_opt_out plan folder and its effort ledger file. The revert would otherwise delete them, and they record what happened. Add a note to the top of its Step 4 summary saying the work was reverted, with a link to this record. Reverting the concept docs is fine, since they describe behaviour that no longer exists.
3. **Schema:** set `SCHEMA_VERSION` to `59` instead of the reverted `57`. CONTRIBUTING requires a schema change to move the version forward. A plain revert would reuse 57 for a different history. Update `docs/specs/read_model_schema_v1.md` to match.
4. **Quill:** move `QUILL_VERSION` forward to `2026-12-04.1` in all three clients, instead of back to `2026-12-02.1`. That way, agents running the 12-02.2 client get the update notice and stop sending `Agent:` headers.

## Reuse decisions

No new code. The revert restores existing components. The version handling reuses the existing schema-version and Quill-version update paths.

## Compatibility checks (before implementation)

- **Canonical records with `Agent: yes|no`:** `PostRecordParser` before #547 reads only the headers it knows, and ignores unknown ones. These posts keep parsing. Verified below with a parser test, not left to inference.
- **`#agent` reaction records:** an ordinary tag again.
- **Stored site flag `FORUM_AGENT_OPT_OUT_ENABLED`:** `FeatureFlagEvaluator` looks up stored site values only by registered keys (`$this->siteValues[$definition->key]`), so a leftover value is ignored.
- **`agent_view` cookie, invite links with the agent preset, `agents: no-replies` lines in profiles:** after the revert, nothing reads them. They are harmless.
- **Rollback warning:** `AppUpdate::formatWarnings` compares schema versions, so a rollback across this change warns as usual.

## Risks

- Impact: a later PR uses a symbol the revert removes. Early validation: grep `src/`, `public/`, `templates/` and `tests/` for the removed symbols after the revert, then run the smoke set and the touched tests. Mitigation: fix forward in this branch.
- Impact: deployed read models stamped 58 don't rebuild. Mitigation: version 59 fails `hasExpectedSchemaIdentity()` against 58 (and 57), which triggers the normal rebuild.

## Verification

- `./v3 test --smoke` plus `ReadModelSchemaTest`, `FeatureFlagEvaluatorTest`, `CanonicalRecordParsersTest`, `QuillClientTest`, `LlmsTxtRendererTest`, `EventWhenRecordTest`, and `tests/quill_client_test.py`.
- A parser check that a post with `Agent: yes` still parses.
- The full suite is not run (the maintainer runs it).

## Concepts touched

Removes `agent_marker` and `agent_visibility`. Reverts the agent opt-out edits to `agent_guide`, `agent_posting_client`, `reaction_record` and `staged_submission`.

## History

- 2026-12-04: planned (planning commit `94802f2bc`).
- 2026-12-04: implemented. `git revert -m 1 bb33dc40a` applied with no conflicts. The agent_opt_out plan folder and ledger were restored, and its Step 4 summary now carries a reverted note. `SCHEMA_VERSION` is 59 with a spec entry. `QUILL_VERSION` is `2026-12-04.1` in quill.py, quill.pl and quill.php. `EventWhenRecordTest` keeps reading the schema constant instead of the restored literal `'57'`.
- Discovery: #547 never updated `docs/specs/read_model_schema_v1.md` for version 58, which CONTRIBUTING requires. The 59 entry now covers it. This goes to the separate schema-visibility instructions cycle as evidence.

## Verification results

- `./v3 test --smoke ReadModelSchemaTest FeatureFlagEvaluatorTest CanonicalRecordParsersTest QuillClientTest LlmsTxtRendererTest EventWhenRecordTest`: exit 0, 552 passed, 0 failed.
- `python3 tests/quill_client_test.py`: 41 tests OK.
- Parser check with `PostRecordParser::parse()`: a reply carrying `Agent: yes`, `Agent: no` or `Agent: maybe` parses. Unknown headers are ignored, so no separate parser fix is needed.
- No references to removed symbols remain in `src/`, `public/`, `templates/`, `tests/` or `scripts/` (`AgentMarker`, `AgentView`, `AGENT_OPT_OUT`, `agent_tagged`, `agent_declared`, `agent_marked_posts`, `agent_view`).
- Not run: the full suite (the maintainer runs it), and a production rebuild timing.

## Retrospective

Retrospective scope assessment **0.15**, single exposed Claude rater. Delivered scope matches the plan. Maintainer judgment pending.
