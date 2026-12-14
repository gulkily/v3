> **Feature plan:** [Step 1](./open_cycles_step1_solution_assessment.md) · [Step 2](./open_cycles_step2_feature_description.md) · [Step 3](./open_cycles_step3_development_plan.md) · [Step 4](./open_cycles_step4_implementation_summary.md)

Status: Step 4 in progress; Stage 3 waits on the Railspike `v2` tag

Effort study: `railspike-effort` / `v3/open_cycles`; [host ledger](../effort_ledger/open_cycles.md). Standing P2 enrollment; extended estimates enabled.

**Cycle estimate: 0.50** (Step 4 entry; Step 3 value reaffirmed)

Planning gate: Step 3 approved 2026-12-13 ("approved step 3"), approval commit `d0459720`; Steps 1–2 approval commits `49b0b73c`, `ab5b8cdd`. Branch `plans/open-cycles` (draft PR #657), reused as the feature branch.

## Stage 1 - Sync v3 to Railspike `v1`

**Original estimate: 0.04**

- Changes: none. Blocked and folded into Stage 3.
- Verification: `./v3 railspike sync --ref=v1` refused: "Upstream does not contain the recorded Railspike revision". `v0.7.0-beta.2` (`4c0072b`) is not an ancestor of `v1` (`62b3c94`). `v1` carries the same changes through a different merge (`f09445c`), so any install pinned at beta.2 can't sync forward.
- Notes: in-scope fix in Stage 2: the upstream release records `v0.7.0-beta.2` as an ancestor with an `-s ours` merge (no content change), so v3 syncs straight to the new release in Stage 3 and skips `v1`.
- Retrospective stage work: 0.02 (diagnosis only).

## Stage 2 - Commit on write in Railspike upstream

**Original estimate: 0.12**

- Changes (pushed to `rlspk/railspike` `main`):
  - `73372a7` "Commit each planning step when it is written; record approval in its Status line": `RAILSPIKE.md` gets a new "Commit on write" section and a rewritten approval commit gate, with approval recorded in the `Status:` line. The feature branch is now created at Step 4 entry, plus the `parked:` convention and the open-cycle definition. Handoff prompts no longer need a separate draft commit and name the oldest open cycles. The snapshot and debug-log commit rules are aligned. The Step 1, 2, 3-before, 3-after and 4-before workflow files check the recorded approval. The README "How commits work" is updated.
  - Ancestry merge "Record v0.7.0-beta.2 as an ancestor (no content change)", `main` at `a60ce65`.
- Verification: grep finds no remaining "keep drafts uncommitted" rule (the one hit left, Step 4-before's recovery rule, is about implementation). `git merge-base --is-ancestor 4c0072b a60ce65` passes. 7 files, +42/−24 lines.
- Notes: **blocked on the release.** This session can't create tags or GitHub releases: a tag push is cut off by the proxy, and the releases API returns 403 "not permitted for this session type". The maintainer needs to tag `a60ce65` as `v2` and publish the release; notes are drafted below. Stage 3 waits on the tag.
- Retrospective stage work: 0.10.

Release notes draft for `v2`:

> **Commit each step when it is written.** Steps 1–3 are committed and pushed as soon as they're written, with `Status: Step N written <date>; awaiting approval`, to the default branch (or one standing `plans/drafts` branch where that's protected), in `docs/plans/{feature}/` with an index entry from the start. Approval is a second commit recording it in the `Status:` line; a committed draft never authorizes the next step. The feature branch is created at Step 4 entry. A cycle is open until it has a Step 4 summary or one-shot record; one stopped on purpose says `parked: <reason>`.
>
> **Upgrading from v0.7.0-beta.2.** `v1` carried beta.2's changes through a different merge, so installs pinned at beta.2 couldn't sync. `v2` records beta.2 as an ancestor (no content change).

## Stage 4 - `./v3 plans open`

**Original estimate: 0.12**

- Changes:
  - `src/ForumRewrite/Plans/OpenCycles.php`: `scan(string $repoRoot, bool $withBranches)`, `group()`, `statusLine()`, `state()`, `render()`.
  - `scripts/plans.php`; `./v3 plans` in the dispatcher and usage; `scripts/README.md`; `docs/reference/v3_cli.md`.
  - `tests/PlansOpenTest.php` (4 tests).
- Verification:
  - `./v3 test PlansOpenTest`: 4 passed.
  - On this repo: the 17 folder cycles from the Step 1 scan plus `open_cycles` itself, and 17 older flat plans (35 open). `--branches` adds exactly the 6 branch-only Step 1s from the scan, in 2.3 s.
- Notes:
  - In-scope refinement: Step 3 said flat older plans would be skipped. The scan found four flat Step 1s still "awaiting approval" (`fast_default_tests`, `work_page`, `text_backup_start_latency`, and `private_group_chats` as a flat file). Leaving them out would hide real stalled cycles, so flat plans are included and fall under the same rules.
  - Two Step 3 cycles (`codebase_page_source_details`, `thread_compact_view`) say "Implemented" in their `Status:` but have no Step 4 file. Stage 6 settles them.
  - Run ahead of Stage 3 as the plan allowed (it has no dependency on the sync).
- Retrospective stage work: 0.12.

*— Claude · 2026-12-13 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 5 - Rescue branch-only plans

**Original estimate: 0.06**

- Changes:
  - Brought to `main` (through this branch): `stale_name_keys`, `cockpit_readable_status` (with debug log and ledger), `history_sync_active_keys` (with ledger), `nostr_bridge` (moved from flat files into its folder, with debug log, ledger and `nostr_strengths_checklist.md`), `session_replacement` and `session_signed_cookie` (moved into folders, with debug logs), and the sign-in state epic (`sign_in_state_checklist.md`, its one-shot record, ledger, debug log, and the one-line epic link in `sign_in_readout`).
  - Five Step 1s had no `Status:` line, so each got one, dated from its branch commit: "awaiting approval (brought to main from branch … on 2026-12-13)".
  - `docs/plans/README.md` has one grouped entry for the rescued plans.
  - The three 2026-11-09 branches (`rebuild_availability`, `retraction_speed`, `signed_post_speed`) and their `nojs_basic_access` Step 3 hold older drafts. `main` already has all four cycles through Step 4, so nothing was taken from them; they are superseded.
- Verification:
  - `./v3 plans open --branches` lists no branch-only cycle (was 6).
  - Relative links in the moved files resolve, except one: `stale_name_keys` links to `dm_renamed_account`'s one-shot, which isn't on `main` yet (it belongs to that one-shot's own PR).
  - `git diff --check` is clean.
- Notes:
  - Left untouched: `effort_estimation_trial.md` edits from the 2026-11 branches. That file is frozen for appends, so two `session_*` links to its anchors don't resolve.
  - Deleting the old `plans/*` branches is the maintainer's call; all 28 still exist.
  - Retrospective stage work: 0.06.

*— Claude · 2026-12-13 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 6 - Triage stalled cycles

**Original estimate: 0.08**

- Changes:
  - The [triage proposal](./open_cycles_triage_proposal.md) (2026-12-13) was updated with what changed since, then applied on 2026-12-14 at the maintainer's request.
  - 19 cycles got `closed: <reason>` and 20 got `parked: <reason>`, each with "(triage 2026-12-14)". `basic_welcome` and `private_group_chats` got the `Status:` lines they lacked.
  - Five more branch-only Step 1s were found once `--branches` scanned every branch, not just `plans/*`. They were brought to `main` in their folders: `ui_localization`, `key_vocabulary`, `image_theme`, `offline_public_navigation` and `test_suite_health`.
  - `plans open` now ignores merge commits when dating a cycle.
  - Three chat-only cycles were filed as backlog items (PF-20261213-F01–F03). `post_revision`'s Step 1 was never lost: it is in `docs/plans/backlog/`.
- Verification: `./v3 plans open` shows 5 waiting on approval (`nostr_bridge`, `history_sync_active_keys`, `private_group_chats`, `cockpit_readable_status`, `stale_name_keys`), 2 approved but not built (`basic_welcome`, `device_lists`), and 46 parked.
- Notes: replayed onto `origin/main` as a new branch, because PR #657 was merged at the Step 1 approval commit (`49b0b73`) and the later commits weren't in it.
- Retrospective stage work: 0.09.

## Stage 7 - Reminders

**Original estimate: 0.03**

- Changes:
  - `docs/agents/claude_zenmemes_skill.md` §5 gets a step 6: a sweep ends with the oldest cycles waiting on approval and any approved but not built.
  - `AGENTS.md` (this was planned for Stage 3, moved here because the command exists now): run `./v3 plans open` at the start of a work session and when asked what's in progress.
  - The matching account skill (zenmemes-posting) lives outside the repo and is proposed in chat.
- Verification: the sweep step reads correctly against `./v3 plans open --text` output. A real sweep run is still to come.
- Retrospective stage work: 0.02.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
