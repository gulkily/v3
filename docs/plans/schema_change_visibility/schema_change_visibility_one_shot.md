# Schema change visibility

Cycle v3/schema_change_visibility · One-shot · [Plans](../README.md)

Debug mode: disabled

Effort study: `railspike-effort` / `v3/schema_change_visibility`; host ledger [schema_change_visibility.md](../effort_ledger/schema_change_visibility.md). Standing P2 enrollment. Extended estimates: disabled. Prior exposure: the rater wrote the root-cause findings this cycle acts on.

**Cycle estimate: 0.25** (intake and execution entry, 2026-12-04 UTC)

Storage changes: none. This cycle changes instructions, the schema spec and one test. It changes no read-model table, column or index.

Status: planned; implementation not started.

## Original request

"we should make it highly visible that we're updating schema", plus the four suggested instruction changes (Ilya, 2026-12-04):

- In `implementation_standards.md`, replace "where possible" with a requirement: any new column, table or index must name the existing fields checked and say why they can't serve, and a column for a single attribute or a single tag isn't allowed when generic tag data covers it.
- In the Step 3 template, add a required Storage changes line (or "none") that the approver sees.
- In Step 4, count any schema difference from the approved plan as a plan change that needs renewed approval.
- In CONTRIBUTING, add one sentence saying the read-model procedure is how to make a justified change, not permission to make one.

He chose "v3 now, upstream later": every rule goes into v3's own guidance (`AGENTS.md`, `CONTRIBUTING.md`) plus a test. The generic Step 3 and Step 4 changes are proposed to rlspk/railspike later, as separate work. The vendored `docs/railspike/` tree is not edited.

## Why (root cause)

[agent_opt_out](../agent_opt_out/agent_opt_out_step4_implementation_summary.md) added two `posts` columns for one attribute, and nobody stopped it:

- The plan named a column once, in Stage 1's expected changes. "Approved step 3" covered it without the approver being asked.
- Stage 1 then built two columns and an index. The Step 4 summary didn't list that as a plan change.
- `post_tags_json` and `viewer_tags` already held the tag. No check of existing data was required, only encouraged ("where possible").
- CONTRIBUTING's read-model section reads as a procedure for making a change, and nothing tests it: #547 also skipped the required `read_model_schema_v1.md` entry.

Reverted in [revert_agent_opt_out](../revert_agent_opt_out/revert_agent_opt_out_one_shot.md) (PR #555).

## Authorization

A bounded one-shot: the four rule changes, done the v3-side way, plus making schema changes highly visible. Push and open a PR. This does not authorize editing `docs/railspike/`, an upstream Railspike PR, a merge or a deploy.

## Outcome and work type

Documentation plus one test. After this, a read-model schema change can't happen quietly:

1. **Plans:** every Step 1 option, every Step 3 plan and every one-shot record carries a `Storage changes:` line near the top: `none`, or a warning callout that names each table, column or index and the existing fields checked. The approval request message repeats it.
2. **Implementation:** any storage difference from the approved plan stops work and needs renewed approval. It isn't just recorded.
3. **Commits and PRs:** a schema change puts `⚠ Schema N:` at the start of the PR title and a warning callout first in the PR body and commit message.
4. **Test:** a new test fails when the schema's fingerprint changes without a matching `## Version N` entry, with that fingerprint, in `read_model_schema_v1.md`. That catches both a change made without bumping the version and a bump made without the spec. #547 would have failed it.
5. **Rule:** a new column, table or index must name the existing fields checked and why they can't serve. A column for one attribute or one tag is not allowed when tag data (`post_tags_json`, `viewer_tags`) can answer it.

## Reuse decisions

- `AGENTS.md` already sends agents to CONTRIBUTING's read-model section. The new AGENTS.md section is short and points to the detail in CONTRIBUTING, without duplicating it.
- The test follows `SqlInsertColumnsTest` (a repository-wide guard with a plain failure message). It uses the existing `ReadModelSchema::fingerprint()` and `ReadModelMetadata::SCHEMA_VERSION`, and is added to the smoke set as one fast test.
- Fingerprints are recorded in the spec's existing version sections (a `Fingerprint:` line), not in a new file.

## Risks

- Impact: the guard fails for cosmetic changes to schema statements (whitespace). Mitigation: that is acceptable, because the fingerprint already treats them as a change that needs a rebuild. The failure message says what to do.
- Impact: this branch is stacked on #555, because the guard needs the version-59 entry. Mitigation: say so in the PR. Merging this PR first would also merge the revert.

## Verification

- The new test passes. Before committing, a deliberate edit to a schema statement and a version bump without a spec entry each make it fail.
- Smoke set plus `ReadModelSchemaTest` and the new test. The full suite is not run.
- `git diff --check`; links in edited docs resolve.

## Concepts touched

None. These are workflow and contributing rules, not product concepts.

## History

- 2026-12-04: planned.
