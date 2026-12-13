> **Feature plan:** [Step 1](./open_cycles_step1_solution_assessment.md) · [Step 2](./open_cycles_step2_feature_description.md) · [Step 3](./open_cycles_step3_development_plan.md)

Status: Step 2 written 2026-12-13; approved 2026-12-13 ("approved step 2")

Effort study: `railspike-effort` / `v3/open_cycles`; [host ledger](../effort_ledger/open_cycles.md). Standing P2 enrollment.

**Cycle estimate: 0.50**

Approved direction: Step 1 Options A + B + D plus the one-time cleanup, with Revision 1's answers (maintainer, 2026-12-13: "approved step 1"; approval commit `49b0b73c`).

# Step 2: Feature Description — Railspike cycles that stall and get lost

## Problem

A Railspike step exists only in the chat until it is approved, and nothing lists the cycles that are waiting on someone, so cycles stall at Steps 1–3 and are forgotten. The Step 1 scan found 5 cycles that exist only in old chats, 6 Step 1s on branches with no PR, and 17 stalled cycles on `main`.

## User stories

- As the maintainer, I want every step committed the moment it is written, so that closing a chat never loses a plan.
- As the maintainer, I want one command that lists every open cycle, oldest first, so that I can pick one up without remembering its name.
- As an agent starting a session or a sweep, I want that list as plain text, so that I can tell the maintainer what is waiting.
- As someone reading a plan, I want its `Status:` line to say plainly whether each step is approved, so that a draft on `main` can't be taken for an approved plan.

## Core requirements

- **Commit on write (Railspike upstream).** Writing or revising Step 1, 2 or 3 commits and pushes it right away, straight to `main`, with a `Status:` line saying "written <date>; awaiting approval". Approval is a separate commit that records the approval in the `Status:` line. The feature branch is still created at the first approval and used for implementation. The old "keep drafts uncommitted" rule and the "draft, not approved" handoff exception are removed. Starting a cycle also adds its entry to `docs/plans/README.md`.
- **Open means not finished.** A cycle is open until its folder has a Step 4 summary or a one-shot record. Approved-but-unbuilt steps count as open. The list groups cycles as *waiting on approval*, *approved, not built* and *parked*. A cycle is parked when its `Status:` line contains `parked`.
- **`./v3 plans open`** lists open cycles from `docs/plans/` oldest first. Each line gives the folder, latest step, last commit date and the `Status:` line as written. `--text` prints plain text for agents. With `--branches`, it also includes `plans/*` branches the clone has fetched. Plans laid out flat in older style are left out.
- **Reminders.** The ZenMemes sweep procedure and Railspike's handoff prompt name the few oldest open cycles from `./v3 plans open --text`.
- **Cleanup.** Every Step 1 and checklist that lives only on a branch reaches `main` or is marked superseded. The three 2026-11-09 Step 3 branches are compared with `main`. Each of the 17 stalled cycles is either marked parked or left open. The 5 chat-only cycles become backlog items.

## Delivery scope

Work type: application change (a CLI command and its test) plus documentation.

- `rlspk/railspike`: `RAILSPIKE.md` (approval commit gate, commit discipline, handoff prompts) and the Step 1–3 workflow files. These ship as a new release.
- v3: the Railspike subtree sync, the `./v3 plans` command, `docs/plans/README.md`, the sweep section of `docs/agents/claude_zenmemes_skill.md`, `Status:` lines in stalled cycles, and new backlog items.

No site pages, database, read model or feature flags are involved. Storage changes: none.

## Completion boundary

- Normal entry: an agent writes a Step 1, and the commit appears on `main` before the agent asks for approval. The maintainer runs `./v3 plans open` and sees that Step 1 at the top under *waiting on approval*.
- Recovery: if a push fails, the step stays committed locally, the agent says so, and it does not ask for approval until the push succeeds. A wrongly parked cycle is fixed by editing its `Status:` line.
- Release condition: the Railspike release is tagged, v3 is synced to it, and the command is merged. After the cleanup, the open list shows only cycles that someone actually means to finish.

## Risks

- **Sync gap.** v3 runs Railspike `v0.7.0-beta.2`, and upstream is now at `v1`, so the sync brings in everything in between. Impact: unrelated workflow changes land along with ours. Validate first by diffing `v0.7.0-beta.2..v1` before editing. Mitigation: review that diff in Step 3, and sync to `v1` as its own stage before adding our change.
- **Drafts on `main` mistaken for approved plans.** Impact: an agent builds from an unapproved step. Validate with the rule text. Mitigation: the approval must be recorded in the `Status:` line, and the Step 2 and Step 3 instructions refuse to start without it.
- **Noisy list.** With 17+ stalled cycles, the reminder becomes noise. Mitigation: do the cleanup before turning on the reminders.
- **Other agents' clones.** Agents on older Railspike keep the old rule until they sync. This is acceptable because the `Status:` line works under both rules.

## Shared component inventory

- Railspike approval commit gate and handoff prompts (`docs/railspike/RAILSPIKE.md`): extended, not replaced.
- `./v3` dispatcher (`v3`) and the PHP CLI pattern of `scripts/feedback.php`: reused for `plans`.
- `docs/plans/README.md` index: reused, with a new "Waiting on approval" entry style.
- Backlog view's planned `backlog_parked` tab: not built here. It will later read the same list.
- Sweep procedure (`docs/agents/claude_zenmemes_skill.md` §5): extended by one step.

## Concepts touched

None of v3's concept docs change. Proposed inventory addition: none until `backlog_parked`.

## User flow

1. An agent writes Step 1, commits it to `main` and pushes, then asks for approval.
2. The chat ends without approval.
3. Days later, a sweep or new session runs `./v3 plans open --text` and mentions the cycle.
4. The maintainer approves it in a new chat, and the agent records the approval in the `Status:` line and continues.

## Success criteria

- Every step written after the release has its commit on `main` before approval is asked.
- `./v3 plans open` lists all 17 cycles found in the Step 1 scan before cleanup, and after cleanup it lists none that nobody intends to finish.
- No Step 1 or checklist remains only on a `plans/*` branch.
- The 5 chat-only cycles appear in the backlog.

*— Claude · 2026-12-13 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
