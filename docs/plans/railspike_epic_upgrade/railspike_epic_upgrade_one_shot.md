Cycle: `v3/railspike_epic_upgrade`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (repository marker `.railspike_debug_on`); log [railspike_epic_upgrade_debug_log.md](railspike_epic_upgrade_debug_log.md).

Effort study: `railspike-effort` / `v3/railspike_epic_upgrade`; host ledger [railspike_epic_upgrade.md](../effort_ledger/railspike_epic_upgrade.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Status: planned; next permitted action: run the subtree update.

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

Planning commit: pending.

Study history:
- 2026-11-29 UTC, intake and execution entry: **0.15**, before the update. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

*Claude Opus 5.5, 2026-11-29 UTC*
