Cycle: `v3/railspike_epic_upgrade`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (repository marker `.railspike_debug_on`); log [railspike_epic_upgrade_debug_log.md](railspike_epic_upgrade_debug_log.md).

Effort study: `railspike-effort` / `v3/railspike_epic_upgrade`; host ledger [railspike_epic_upgrade.md](../effort_ledger/railspike_epic_upgrade.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: "can you please make sure we're upgraded to railspike which includes epic instructions?"

Authorization: the maintainer's message on 2026-11-29 UTC asks for the upgrade directly; the outcome is clear, so it runs as a one-shot. Exclusions: no change to host plans or to how existing cycles run; the basic-first epic is planned separately.

Outcome and work type: documentation change to the vendored workflow. `docs/railspike/` moves from `v0.6.1-beta.1` to `v0.7.0-beta.2` (`4c0072b`, 2026-11-24), the first release with `docs/workflow/epic_checklist.md` and handoff prompts. The installation record and `docs/reference/railspike_workflow.md` name the new pin.

Approach and risks:
- Use the documented `./v3 railspike sync --ref=v0.7.0-beta.2`, which merges the subtree with a squash commit.
- **Risk:** this clone is shallow, and the sync needs subtree history. Mitigation: fetch enough `main` history first; never rewrite or replace the subtree by hand.
- **Risk:** host instructions (AGENTS.md, the effort study) may conflict with new upstream text. Mitigation: read the incoming diff and record any conflict for the maintainer instead of editing upstream files.

Reuse decisions: the existing `railspike sync` command and the installation record format in `docs/railspike/RAILSPIKE_SOURCE.md`.

Completion conditions: `docs/railspike/docs/workflow/epic_checklist.md` exists; product files match `v0.7.0-beta.2`; the installation record names the tag and commit; a plain `./v3 railspike sync` is a no-op at the new pin.

Concepts touched: none.

Verification and recovery plan: compare `docs/railspike/` with the tag's tree; run the smoke set plus any Railspike or docs tests (`DocsPublicationTest`). Recovery: revert the update commits.

Starting revisions and branch: `railspike-v0.7.0-beta.2` from `origin/main` `50b8821`.

Planning commit: `935fec2` (plan only, before any implementation).

Study history:
- 2026-11-29 UTC, intake and execution entry: **0.15**, before the update. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-11-29 UTC: fetched `main` to depth 3000 so the subtree history was available. Ran `./v3 railspike sync --ref=v0.7.0-beta.2`: clean merge `75dd1539f`, source record `d575f4b7c`.
- 2026-11-29 UTC: updated the default pin and help in `v3` and `scripts/railspike_sync.sh`, `docs/reference/v3_cli.md`, `docs/reference/railspike_workflow.md` and the pinned-tag assertion in `RailspikeSyncCommandTest`: `6f63cd4e9`. Same set of host files as the 2026-11-04 upgrade.
- 2026-11-29 UTC, correction: `RailspikeWorkflowTest` named in the plan does not exist; only `RailspikeSyncCommandTest` was run.

Changes in the release: a new `docs/workflow/epic_checklist.md` (epic checklists: Resume here, stable item IDs, layered status, MVP line, approver); handoff prompts; and an approval commit gate, under which each approved Step 1–3 is committed on the feature branch at approval, and plans move into their feature folder at the first approval. Existing cycles keep their history; new staged cycles follow the gate.

Outcome: delivered as planned. No conflict with host instructions found; AGENTS.md needs no change.

Verification: `./v3 test --smoke RailspikeSyncCommandTest`: 509 run, 509 passed. The full suite was not run. All 21 upstream files match `v0.7.0-beta.2` byte for byte; only `RAILSPIKE_SOURCE.md` is extra. A plain `./v3 railspike sync` reports the pin as installed and creates no commit. `bash -n` on `v3` and `scripts/railspike_sync.sh` and `git diff --check` passed. Local link targets in the changed upstream files were not checked.

Final review: diff limited to the subtree update, the installation record, the four host pin locations, one test expectation, and this cycle's plan, ledger, index and debug log.

Commit/merge/publication status: branch `railspike-v0.7.0-beta.2`; completion commit pending at time of writing; not merged.

*Claude Opus 5.5, 2026-11-29 UTC*
