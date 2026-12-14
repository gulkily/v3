# Plans view on the Backlog page

Cycle: `v3/backlog_parked`; Mode: one-shot (planned as one-shot in the [backlog checklist](../backlog_checklist.md), cycle 3); Record/index: this file, [plans index](../README.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/backlog_parked.md)

Storage changes: none (a cache file under `state/cache/`, not the read model)

**Cycle estimate: 0.15 (checklist)**

Status: implemented, verified, PR opened; next action: maintainer review and merge.

## Original request

2026-12-14, in chat, quoting "Run `./v3 plans open` in any up-to-date clone…": "can you please add this to the web ui somewhere". Builds on [open_cycles](../open_cycles/open_cycles_step1_solution_assessment.md) (PR #676), which made `./v3 plans open`.

Feedback items: none match.

## Outcome and work type

Application work. **Tools → Backlog** gets an **Items · Plans** switch. `/backlog/plans` shows the `./v3 plans open` list for this checkout, oldest first, in groups by `Status:` line: waiting on approval, approved but not built, and no Status line. Parked cycles sit in a closed "Parked (N)" group. Each cycle links to its latest step in Platform Docs and shows its step, date and `Status:` text. `/backlog/plans.txt` gives the same list as `./v3 plans open --text`, and `llms.txt` names it. Both sit behind the Backlog feature flag.

Reuse: `OpenCycles` (from open_cycles) for the list; the Backlog page's board-filter links, card, row and chip styles; `PlatformDocsCatalog::routeForPath` for links. No script.

## Approach and risks

- Speed: dating a cycle reads Git history, about 50 `git log` calls. `OpenCycles::cached()` keeps the result in `state/cache/open_cycles.txt`, keyed by the checkout's HEAD, so it is computed once per deploy. It is stored as the `Key: value` text that `--text` prints, read back with `OpenCycles::parse()`.
- Only this checkout: the server does not list other branches (no `--branches`); plans that exist only on a branch show from a clone.
- Left for later from the checklist: a "Continue this cycle" prompt per plan, listing plans in `./v3 feedback list`, and whether plans can be claimed like items.

## Verification

- `./v3 test --smoke BacklogPageTest PlansOpenTest`; full suite not run.
- Local server: `/backlog/plans` and `/backlog` screenshots at 1100 px and 390 px. The switch, groups and closed parked group render. A step link (`/docs/plans/stale_name_keys/…`) returns 200. `/backlog/plans.txt` lists 52 cycles.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
