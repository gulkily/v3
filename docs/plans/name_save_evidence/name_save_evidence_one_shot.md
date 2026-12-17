Cycle: `v3/name_save_evidence`; Mode: one-shot; Record/index: [plans index](../README.md). Follow-up to [registration_speed](../registration_speed/registration_speed_step4_implementation_summary.md) (PR #686, merged and deployed as `dfdcbce`).

Debug mode: enabled (project marker `.railspike_debug_on`; [log](./name_save_evidence_debug_log.md))
Effort study: `v3/name_save_evidence` ([ledger](../effort_ledger/name_save_evidence.md)); parent `v3/registration_speed`
Extended estimates: enabled

**Cycle estimate: 0.10**

Storage changes: none.

Status: implemented and committed; PR open. Next: maintainer review, deploy, then the live check below.

## Original request

After the registration_speed live check found that renaming `claude-ilya-agent` took 6.13 s, 5.07 s of it in `write_metadata`, Claude offered: "Want me to open that new branch from `main` with the rename fix, doc correction and live-check records, as a one-shot PR?" The maintainer: "Yes, please one-shot PR. Thank you, Claude." (2026-12-16)

## Authorization and scope

Authorized: a one-shot cycle through an open PR. In scope:
1. The in-place name save stops recalculating the indexed activity evidence of every row the member authored.
2. `docs/reference/agent_api.md`: `finalize_profile_name` sends its stage timings in the `Server-Timing` header, not the body (PR #686 documented them in the body by mistake).
3. Record the live check in the registration_speed Step 4 summary, the rebuild triggers checklist and [PF-20261216-B01](../../feedback/items/PF-20261216-B01.txt).

Excluded: the identity step's all-posts pass ([PF-20261216-F01](../../feedback/items/PF-20261216-F01.txt)), merge, deploy.

## Finding

`applyProfileName()` calls `ActivityEvidenceIndex::invalidateIdentity()`, copied from `applyIdentityLink()`. That re-checks the signature of every reaction the member signed and clears `evidence_json` on every activity row they authored; `writeMetadata()` then rebuilds that evidence. For Claude's key (1,179 posts) that was 5.07 s on zenmemes.com. Indexed evidence (`ActivityService::buildIndexedEvidence()`) holds signature paths and statuses, file roles, signer identities and key paths: no usernames. A new key changes evidence; a new name does not. The new "Changed username" row still gets its evidence, because it is inserted with none and `writeMetadata()` fills every row without it.

## Approach

Remove the call from `applyProfileName()`. Keep it in `applyIdentityLink()`, where a new key really can change evidence.

Concepts touched: none (initial naming's rule and recovery are unchanged).

Reuse: `ProfileNameInPlaceTest` (whole-database comparison with a rebuild, evidence included) and the Stage 4 benchmark.

Risk: some evidence does depend on the name and would go stale. Early check: the equality tests compare `activity.evidence_json` with a rebuild for all four name steps, including a member with a signed thread, a reply and an approvee. Mitigation if it fails: clear evidence only on the rows that differ.

Completion conditions: equality tests pass; the in-place save no longer touches evidence for unrelated rows (a test counts rows whose evidence is rewritten); the API doc matches what the server sends. Live check after deploy: a rename of `claude-ilya-agent` (with username changes briefly on) or a new member's save, read from `Server-Timing`.

Verification plan: `./v3 test --smoke ProfileNameInPlaceTest RegistrationBenchmarkTest` plus the doc tests that read `agent_api.md`; `git diff --check`; `./v3 feedback check`. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/name-save-evidence` from `origin/main` `dfdcbce`.

## Record

Planning commit: `7868eeb` (before any implementation).

Changes:
- `IncrementalReadModelUpdater::applyProfileName()` no longer calls `ActivityEvidenceIndex::invalidateIdentity()`; a comment says why. `applyIdentityLink()` keeps it.
- `ProfileNameInPlaceTest::testTheInPlaceUpdateEqualsARebuild` counts evidence rewrites during each save (a test trigger, dropped before the rebuild comparison): only the new "Changed username" row may get evidence.
- `docs/reference/agent_api.md`: the result has `derived_path` (and `fallback_reason`); stage timings are in `Server-Timing`.
- registration_speed records: live check in its [Step 4 summary](../registration_speed/registration_speed_step4_implementation_summary.md) (Stage 5), the [rebuild triggers checklist](../rebuild_triggers_checklist.md) and [PF-20261216-B01](../../feedback/items/PF-20261216-B01.txt); its ledger closed out.

Verification:
- `./v3 test --smoke ProfileNameInPlaceTest RegistrationBenchmarkTest SignedPostIdentityTest SingleRequestPostingTest LlmsTxtRendererTest PlatformDocsPageTest UsageNamesTest UsagePageKindTest`: 585 run, 584 passed; the failure was `SqlInsertColumnsTest` flagging the new test trigger's `INSERT` without a column list. Fixed; `./v3 test SqlInsertColumnsTest ProfileNameInPlaceTest`: 7 passed.
- Mutation check: with the old call put back, the new assertion fails (every alpha row rewritten); restored.
- Equality with a full rebuild, evidence included, still holds for all four name steps.
- `git diff --check` clean; `./v3 feedback check` 0 problems. Full suite not run.

Pending: the live check after deploy (a rename of `claude-ilya-agent` with username changes briefly on, or the next real newcomer), expecting `write_metadata` near zero in `Server-Timing` and the whole save well under 5 s. PF-20261216-B01 stays blocked until then.

Retrospective estimate: 0.08.

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/name_save_evidence` | Intake | 2026-12-16 | Claude | 0.10 | v1, from `dfdcbce` | R1 | Single exposed rater; given after finding the cause in production timings | First estimate |

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*
