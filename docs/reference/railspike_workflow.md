# Project Railspike workflow

New work follows [Railspike](../railspike/RAILSPIKE.md). Its instructions are
included in ordinary clones at `docs/railspike/` as a **Git subtree**. This
project does not use the submodule installation/update commands in the upstream
README. Plans belong in this project's `docs/plans/`, outside the vendored tree.

## Provenance

- Source: [rlspk/railspike](https://github.com/rlspk/railspike), release tags, pinned at `v0.7.0-beta.2` (migrated from gulkily/railspike `master`; see docs/railspike/RAILSPIKE_SOURCE.md).
- Initial reviewed revision: `95c435b82bf66c25bde834cbedfed8c54c361863`.
- The full upstream tree and license are retained. The historical local effort-estimation patch described below is now included upstream; only the host installation record differs from the release.
- Subtree squash commits record later upstream revisions in `git-subtree-split`.
  Review those revisions and changes when updating. Keep project guidance here,
  outside `docs/railspike/`, to avoid conflicts with upstream instructions.

## Start or resume work

For new work, ask for the appropriate step of `docs/railspike/RAILSPIKE.md`.
Follow its approval gates, debug-mode state, and organization rules.
Only an explicit approval counts. Feedback such as "option a is good" with
changes is not an approval: revise the step document with the changes, then ask
again (maintainer, 2026-12-19). After Step 3
approval and branching, new cycles move into their feature folder before the
planning commit, with navigation and the planning index updated.

The legacy `docs/fdp/` tree has been removed after the Railspike migration.
Historical plans retain their original FDP wording, approvals, and paths; those
paths refer to the former tree rather than current documentation. To inspect the
frozen workflow for an existing cycle, use Git history, for example:

```bash
git show 213cdea966f43f851c3d11208890b599012fd239:docs/fdp/FEATURE_DEVELOPMENT_PROCESS.md
```

Existing cycles keep their approved process unless explicitly replanned and
approved. Do not bulk-move or rewrite old plans.

## Local experimental effort-estimation patch

The [effort estimation trial](../plans/effort_estimation_trial.md) adds an opt-in contract in [vendored Railspike](../railspike/RAILSPIKE.md#experimental-effort-estimation) and hooks in its eight Step 1–4 instruction files. Project-specific sources, hashes, candidates and outcomes remain in the host ledger; selected feature artifacts carry snapshots. Selection must be explicit, and the setup cycle itself is not one of the six study outcomes. Unrelated cycles need no estimates.

This is an intentional local product patch, not a new upstream release. Its scope is `docs/railspike/RAILSPIKE.md` and the eight Markdown files in `docs/railspike/docs/workflow/`. Keep the recorded upstream provenance unchanged. The setup's [implementation summary](../plans/effort_estimation_trial/effort_estimation_trial_step4_implementation_summary.md) records the stage commit for later roll-up. Plans, diagnostics and study data stay outside the vendored tree.

Before a future subtree update, inspect and preserve this patch in branch history; compare the incoming workflow for equivalent estimation behavior and resolve any conflicts deliberately. Do not silently drop the experiment or duplicate its contract. Recheck opt-in behavior, checkpoint hooks and relative links after updating. Upstream submission/roll-up and any subtree update are separate authorized work; this trial does not perform them.

## Update commands

```bash
./v3 railspike sync                      # pinned v0.7.0-beta.2: no-op when installed
./v3 railspike sync --ref=<newer-tag>    # deliberate upgrade
./v3 railspike sync --repository-root=/path/to/another/migrated/repository
```

`./v3 fdp sync` is a deprecated alias with the same options. It updates Railspike,
never the retired FDP workflow. See the [CLI reference](v3_cli.md#synchronize-railspike-workflow-documentation).
The command requires a clean repository root, validates the subtree metadata,
and fetches the explicit release tag (never a branch). It refuses a target that does not descend from the commit recorded in `docs/railspike/RAILSPIKE_SOURCE.md` (e.g. `main`, which is currently older than the beta). It rejects an unexpected `railspike` remote unless you
explicitly select a source with `--remote-url`. That selection is recorded only
after success; forks must retain the recorded upstream history. No-op updates
create no new commits. Failed validation does not modify files or configuration.
Fetches may update Git objects and `FETCH_HEAD`, even if later validation fails.

Review upstream changes before invoking sync: it creates commits without an
interactive approval prompt. To inspect first, use the fetch/diff commands below,
then run sync or the manual pull on the reviewed source. If upstream changes
between review and fetch, review the resulting commit before integrating it.

## Manual subtree update

Use a clean working tree on a maintenance branch. Review the upstream revision
and its diff before incorporating it. A subtree update creates Git commits;
it does not publish or deploy anything.

```bash
git status --short
git fetch --no-tags https://github.com/rlspk/railspike.git refs/tags/<tag>
git diff HEAD:docs/railspike FETCH_HEAD   # review; target must descend from the recorded commit
git subtree pull --prefix=docs/railspike https://github.com/rlspk/railspike.git <tag> --squash
# then update Ref/Commit in docs/railspike/RAILSPIKE_SOURCE.md
```

Do not run the pull until existing work is committed or otherwise preserved.
Check the resulting diff, instruction links, and ordinary-clone availability.
The retired `docs/fdp/` tree does not need to be restored for updates.

## Recovery and older target repositories

For a failed fetch, check connectivity/source and retry; no working files should
have changed. For a subtree merge conflict, inspect `git status`, resolve and
commit deliberately, or run `git merge --abort` in the target repository to
restore its pre-update state. Never discard local work with a hard reset.

A target without the Railspike subtree must first receive the reviewed migration
commits through the project's normal Git integration. Missing subtree metadata
requires restoring the import history; copying files alone is insufficient.
Do not manufacture metadata from old FDP squash commits. Keep full subtree
history available in maintenance clones. This procedure does not automatically
migrate other repositories.

## Forum handoffs

New handoff drafts name Railspike and point to its workflow entrypoint. The
`railspike` board tag or thread label is eligible alongside existing development
tags, including `fdp`. Thread-label eligibility still applies only to the root
post, and existing localhost and user-approval requirements remain in force.
Existing drafts are not regenerated. The `fdp_step1` storage/API field remains
for compatibility with both PHP previews, the browser preview, and older clients;
this terminology change requires no data migration. Runner execution and approval
behavior are unchanged.

## Phone intake (removed)

The operator-only on-site workflow that queued a Codex Step 1 assessment from a post was removed on 2026-11-07, along with its worker, API, panel and `FORUM_RAILSPIKE_ENABLED` flag. To build from a thread, follow [thread to pull request](../agents/thread_to_pr.md).

## Continuing collection update — 2026-10-21

Standing enrollment under [protocol P2](../plans/effort_estimation_trial.md#continuing-enrollment--2026-10-21-protocol-p2) supersedes the individual-selection-only wording above for future cycles. All future Railspike cycles join the same `railspike-effort` study; R1 and historical records are preserved. The installed experiment contract now recognizes standing enrollment and worktree deduplication. This remains a local patch pending the next minor upstream beta; upstream Ref/Commit metadata has not changed. There was no subtree sync, upload or application change.

## Per-cycle ledger files — 2026-11-15

Ledger entries now go in one file per cycle under [`docs/plans/effort_ledger/`](../plans/effort_ledger/README.md), so open PRs no longer conflict on the shared ledger. `effort_estimation_trial.md` keeps its protocol and history and is frozen for appends; `.gitattributes` marks it `merge=union` for local merges of PRs opened before the change. Vendored Railspike still describes a single host ledger; this host splits it by cycle ID.

## Upgrade — 2026-10-21

Upgraded to `v0.2.1-beta.1` (`b6c399424f75dc2e94af496411467480487cc319`) through a squash subtree merge. The release incorporates the installed effort-estimation contract and all eight checkpoint instruction files unchanged, so no local experiment patch remains. The historical patch notes above describe the pre-upgrade installation. Resolved the two README conflicts to the reviewed release versions; the product tree matches upstream except for the host installation record. Updated the CLI default pin and source record, and migrated the legacy `railspike` remote to `https://github.com/rlspk/railspike.git`.

Verification: all 17 upstream product files match the release byte-for-byte; `php tests/run.php RailspikeSyncCommandTest RailspikeWorkflowTest` passed all 20 tests; shell syntax and `git diff --check` passed. No UI files changed.

## Upgrade — 2026-10-24

User authorization: “Please upgrade to 0.3.0-beta.1.” This explicitly approves the Railspike dependency update from v0.2.1-beta.1 to v0.3.0-beta.1. This routine pinned update uses the direct maintenance path, without a new Railspike planning cycle.

Source: https://github.com/rlspk/railspike.git; MIT license; delivery: existing Git subtree at `docs/railspike/`. Verified product commit `c336536f88d1ce471b4f582a7d87203864f8526e` descends from the prior installed revision. Reviewed all upstream changes: 11 existing Markdown files, 116 insertions and one deletion (roughly 15 KB added text), with no new files, transitive dependencies, runtime packages, manifests or locks. The release adds optional option/stage estimates and exact frozen-reference recovery. The reduced-scope alternative was retaining the previous beta. Maintenance remains deliberate tag review, subtree sync and provenance verification.

Updated the CLI default pin, help, reference and affected test assertion. Extended estimates remain off absent explicit cycle activation or host policy; existing standing study enrollment is preserved. The clean maintenance worktree keeps unrelated host edits intact. The prior installed state remains recoverable from the subtree merge's first parent.

Verification: all 17 upstream product files match the release byte-for-byte; `php tests/run.php RailspikeSyncCommandTest RailspikeWorkflowTest` passed all 20 tests; shell syntax and `git diff --check` passed. Actual dependency delta matches the approved inventory: one existing instruction dependency upgraded, zero added packages or transitive dependencies. UI/runtime/deployment checks are inapplicable to this instruction-only upgrade.

## Upgrade — 2026-10-25

User authorization: “please upgrade to latest railspike beta.” Resolved the latest
upstream beta tag to `v0.3.0-beta.4`, commit
`f8c8d2588a4a849a12acc7c425d99f533e218f8d`, and verified descent from the
installed v0.3.0-beta.1. This routine dependency update uses the direct maintenance
path, without a new Railspike cycle. Uncommitted README planning and study records
remain untouched in the original worktree.

Inventory: existing MIT-licensed dependency from https://github.com/rlspk/railspike.git,
through the existing `docs/railspike/` Git subtree; 17 product files, about 138 KB.
The reviewed update changes 10 Markdown files (149 insertions, 45 deletions),
with zero new product files, packages, transitive dependencies, manifests or locks.
The reduced-scope alternative was retaining beta 1. Maintenance remains deliberate
tag review, subtree sync, provenance verification and focused host checks.

Beta 2 enables extended estimates for new enrolled cycles; beta 3 improves estimate
presentation and contribution attribution; beta 4 uses one attribution footer for
a Step 3 plan generated by one agent in one pass, with later stage revisions
attributed separately. Existing cycle modes and missing historical values are
preserved. Standing P2 enrollment and R1 are unchanged. Earlier upgrade notes
are historical, not a host policy overriding the new-cycle default.

Updated the CLI default pin, help, reference and affected assertion. The previous
installation is recoverable from the subtree merge's first parent. No deployment
or bulk rewrite of existing plans is included.

Verification: all 17 product files match the pinned upstream commit byte-for-byte
(138,452 bytes). `php tests/run.php RailspikeSyncCommandTest RailspikeWorkflowTest`
passed 20/20; shell syntax and `git diff --check` passed. The actual dependency
delta matches the inventory above. UI/runtime/deployment checks are inapplicable
to this instruction update.

*— Codex · 2026-10-25 UTC*

## Upgrade — 2026-10-26

Upgraded from `v0.2.1-beta.1` to `v0.4.0-beta.1` (`0dcab22380874e53dae641b3d82a24c703241ac9`) with `./v3 railspike sync --ref=v0.4.0-beta.1` on the maintenance branch `railspike-v0.4.0-beta.1`. The merge was clean; no local product patch existed to preserve. Updated the CLI default pin, its usage text and test, the CLI reference, and the source record.

What changed upstream (13 commits):

- **One-shot mode** (`docs/railspike/docs/workflow/one_shot.md`): explicitly authorized, bounded work runs in one evolving record (`docs/plans/{feature}/{feature}_one_shot.md`) without intermediate step approvals, normally with one completion commit. Staged cycles are unchanged. Railspike now starts by choosing the execution mode.
- **Agent attribution**: authored or revised plan sections are signed with an italic line (agent name, UTC date, and verified model/settings only).
- **Effort estimation**: extended estimates (every Step 1 option and every Step 3 stage) are enabled by default for new enrolled cycles; estimates are shown as bold `Estimate:` and `Cycle estimate:` lines; one-shot cycles have their own checkpoints; frozen references are recovered from host-local snapshots.

Effect on the `railspike-effort` study: standing enrollment under protocol P2 still applies, now to one-shot cycles as well. New enrolled cycles get extended estimates unless the user overrides it; existing cycles keep their recorded state.

Verification: installed product files match the tag byte-for-byte (the only difference is the host `RAILSPIKE_SOURCE.md`); the Railspike sync and workflow tests are recorded in the commit that updated the pin.

## Upgrade — 2026-10-28

Authorization: “Please upgrade railspike to latest.” Resolved the latest release
from upstream tags to v0.4.0, commit ea1ad5b524c2b447d3e61b15ccd3cd412ce6ecef,
and verified descent from installed v0.3.0-beta.4. Routine direct maintenance,
without starting a new Railspike cycle or changing existing cycle modes.

Inventory: Existing MIT-licensed instruction dependency from
https://github.com/rlspk/railspike.git, delivered through the existing Git subtree
at docs/railspike/. Eight Markdown files change (206 insertions, 26 deletions),
including the new one-shot workflow; 18 upstream files total. No added packages,
transitive dependencies, manifests or locks. The reduced-scope alternative was
retaining beta.4. Maintenance remains reviewed tag updates and provenance checks.

Changes: Optional explicitly authorized one-shot execution with a consolidated
record, matching effort checkpoints, revised welcome guidance and uninstall
instructions. Host subtree update instructions remain authoritative over upstream
copy/submodule examples. Existing AGENTS.md guidance, standing P2 enrollment,
frozen R1 references and historical cycle settings remain intact. Updated the
CLI default pin, top-level help, reference and affected test expectation.

Recovery: Prior installation is available from the subtree merge's first parent.
No deployment or remote publication is included. Upgrade commits are on
maintenance/railspike-v0.4.0.

Verification: All 18 upstream files match the pinned revision byte-for-byte
(163,487 bytes). RailspikeSyncCommandTest and RailspikeWorkflowTest passed 20/20.
Shell syntax, CLI help and git diff --check passed. Local document link paths
in the entrypoint, one-shot workflow, effort guide, index and welcome resolve;
anchors and remote links were not checked. The initial link scan included fenced
template examples; excluding those corrected that check. Actual dependency delta
matches the inventory above. UI, deployment and full application-suite checks
are inapplicable to this instruction and CLI-pin update.

*— Codex · 2026-10-28 UTC*

Merge handoff — 2026-10-28: User authorized merge and push. Integrated remote
main at 631ebab0a, retaining its beta.1 upgrade history and both branches' planning,
study and UI verification records; resolved current pins/product to v0.4.0.
All 18 product files still match upstream. Focused Railspike checks passed 20/20
again; startup dependency regressions, shell syntax and staged whitespace checks
passed. Full application suite was not rerun. No new dependency changes.

## Upgrade — 2026-10-29

Authorization: “please update to latest railspike beta.” Latest upstream beta tag
is v0.5.0-beta.1, commit 583e69da722e37d6993dfc017b140473d143c554, verified to
descend from installed v0.4.0 (ea1ad5b524c2b447d3e61b15ccd3cd412ce6ecef).
Routine direct maintenance on maintenance/railspike-v0.5.0-beta.1; no new
Railspike cycle or changes to previous cycle approvals/study history.

Inventory: existing MIT-licensed instruction dependency from
https://github.com/rlspk/railspike.git via the existing docs/railspike Git subtree.
Nine instruction files change (43 added lines), including one new concepts guide;
19 upstream files total, 167,503 bytes. Zero added packages, transitive dependencies,
manifest/lock changes or external runtime components. The reduced-scope alternative
was keeping v0.4.0. Maintenance remains reviewed tag updates and provenance checks.

The release adds a host-project concept inventory under docs/concepts and Concepts
touched references in staged and one-shot plans. Populate entries only through
relevant authorized cycles; do not survey the project or backfill old plans. This
installation update does not start a concept-inventory project. R1/P2 enrollment,
approval gates and existing cycle state remain unchanged.

Updated the default pin, CLI help, reference and sync-test expectation. No merge,
push or deployment is included. Previous installation remains recoverable from
the subtree update merge's first parent.

*— Codex · 2026-10-29 UTC*

Verification — 2026-10-29: all 19 upstream files match the reviewed tag byte-for-byte;
59 local link targets in changed instruction files resolve (anchors/remote links
not checked). RailspikeSyncCommandTest and RailspikeWorkflowTest passed 20/20;
shell syntax, actual sync help and whitespace checks passed. Actual dependency
delta matches the inventory above; no added packages or runtime components.
Full application/UI/deployment checks are inapplicable to this instruction update.
Log: /tmp/railspike-beta-upgrade-tests.log.


## Upgrade — 2026-11-04

Request: please upgrade railspike to 0.6.1-beta.1
Authorization: This request explicitly approves the existing Railspike dependency upgrade to v0.6.1-beta.1.
Workflow: Direct maintenance; no new Railspike cycle or effort-study enrollment.
Feedback: Searched docs/feedback/items/; no matching upgrade item found.
Source: https://github.com/rlspk/railspike.git
Target: v0.6.1-beta.1; commit 5d54e065fa5f9f6e2555977034b5073456dd104c.
Inventory: Existing MIT-licensed instruction dependency through the docs/railspike Git subtree; 20 upstream files, 181681 bytes. Fifteen files change, including one new shared-standards guide; 115 insertions and 46 deletions. Zero added packages, transitive dependencies, manifests, locks or runtime components.
Alternative: Keep v0.5.0-beta.1 and omit the requested upgrade.
Maintenance: Continue deliberate tag review, subtree sync and provenance checks.
Reuse: Use scripts/railspike_sync.sh through ./v3 railspike sync. Extend the existing source record, CLI pin/help, docs/reference/v3_cli.md and tests/RailspikeSyncCommandTest.php. Keep this existing upgrade log as the implementation record.
Scope: Vendored instructions, installation provenance, CLI default/help, affected test expectation and host references. Existing cycle records and host policies remain unchanged.
Completion: Sync the reviewed tag through the ordinary CLI; compare every installed product file to upstream; update the default pin; verify repeat sync is a no-op.
Risks: Wrong source or lost local patches would change workflow behavior. Verified ancestry from installed 583e69da and reviewed upstream changes before sync; compare the installed tree before and after.
Verification plan: Run ./v3 test --smoke RailspikeSyncCommandTest RailspikeWorkflowTest, shell syntax, CLI help, local instruction links and git diff --check. Full suite will not be run. UI, deployment and migration checks are inapplicable because this upgrade changes instructions and CLI constants only.
Recovery: Fetch failures leave working files intact and can be retried. For a merge conflict, inspect and resolve deliberately or use git merge --abort. The subtree merge first parent preserves the previous installation.
Changes: Shared implementation standards now apply across staged and one-shot work. One-shot work requires a planning commit before implementation. The release also adds writing guidance and a conditional Step 1 context-reset reminder. Existing cycle approvals, study history and host policies were preserved.
Outcome: Installed the reviewed tag through ./v3 railspike sync --ref=v0.6.1-beta.1 with a clean merge. Updated source provenance, CLI default/help, reference and affected assertion. Actual dependency changes match the reviewed inventory.
Verification: Passed ./v3 test --smoke RailspikeSyncCommandTest RailspikeWorkflowTest: 443 tests passed, zero failed. Full suite was not run. Log: /tmp/railspike-0.6.1-beta.1-tests.log.
Integrity: All 20 upstream files match the tag byte-for-byte; only the host installation record is extra. All 119 local link paths in changed upstream documents resolve; anchors and remote links were not checked.
CLI checks: Passed bash -n v3 scripts/railspike_sync.sh, actual sync help, tests/missing_php_startup_test.sh and git diff --check. Plain ./v3 railspike sync confirmed the installed pin and created no commit. Focused checks cover fetch failure, conflict recovery, source rejection and ordinary-clone availability.
Final review: Inspected upstream and host diffs; changes remain within the recorded scope without duplicated components or extra dependencies. UI, deployment and migration checks remain inapplicable. No reported environment failure required replay.
Status: Complete locally on maintenance/railspike-v0.6.1-beta.1. Subtree merge: 25fba7f7; source record: 773ba117; host pin: e99f60f2. This verification record is committed separately. No merge to main, push or deployment performed.

*— Codex · 2026-11-04 UTC*

## Upgrade — 2026-11-29

Request: "can you please make sure we're upgraded to railspike which includes epic instructions?"
Target: v0.7.0-beta.2; commit 4c0072ba72f4b0c3315ca4b8f16b3f3f25699636. Adds epic checklists, handoff prompts and the approval commit gate.
Record: [railspike_epic_upgrade one-shot](../plans/railspike_epic_upgrade/railspike_epic_upgrade_one_shot.md).

*— Claude · 2026-11-29 UTC*
