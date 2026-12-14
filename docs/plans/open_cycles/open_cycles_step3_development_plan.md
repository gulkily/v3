> **Feature plan:** [Step 1](./open_cycles_step1_solution_assessment.md) · [Step 2](./open_cycles_step2_feature_description.md) · [Step 3](./open_cycles_step3_development_plan.md)

Status: Step 3 written 2026-12-13; approved 2026-12-13 ("approved step 3")

Effort study: `railspike-effort` / `v3/open_cycles`; [host ledger](../effort_ledger/open_cycles.md). Standing P2 enrollment; extended estimates enabled.

**Cycle estimate: 0.50**

Approved direction: Step 2 (maintainer, 2026-12-13: "approved step 2"; commit `ab5b8cdd`). Planning history on `plans/open-cycles` (draft PR #657): Step 1 approval `49b0b73c`, Step 2 approval `ab5b8cdd`.

# Step 3: Development Plan — Railspike cycles that stall and get lost

## Completion Contract

- **Normal entry:** an agent following Railspike writes a step, commits it to the host's default branch, pushes it, then asks for approval. Anyone runs `./v3 plans open` and sees it.
- **End-to-end outcome:** the step can be found from the repository alone, its approval state is in its `Status:` line, and it appears in the open list until a Step 4 summary or one-shot record closes it.
- **Recovery:** if a push fails, the agent says so and doesn't ask for approval until the push succeeds. A cycle that was parked by mistake is fixed by editing its `Status:` line. If the command misreads a folder, the `Status:` line it prints is still the source of truth.
- **External verification:** a Railspike release tag exists upstream; v3's `RAILSPIKE_SOURCE.md` names it; and the sweep shows the list on a real run.
- **Release condition:** this cycle's PR is merged to `main`, no Step 1 or checklist remains only on a `plans/*` branch, and the maintainer has looked over the open list after cleanup.

## Key Risks

- **High risk: drafts on `main` read as approved.** Impact: an agent builds from an unapproved step. Early validation: in Stage 2, an agent given the new rule and a draft refuses to start the next step. Mitigation: each step's "before" instructions require the approval to be recorded in `Status:`; a draft's `Status:` always ends "awaiting approval".
- **Protected default branches in other hosts.** Impact: commit-on-write can't push. Mitigation: the rule falls back to one standing `plans/drafts` branch with an open PR, and says so.
- **Sync gap.** v3 runs `v0.7.0-beta.2` and upstream is at `v1`. The gap is 8 commits in 9 files (+41/−13 lines), mostly handoff prompts and study closeout, so it's small. Mitigation: sync to `v1` as its own stage.
- **Triage needs the maintainer.** Deciding which of the 17 stalled cycles are parked can't be done by an agent alone. Mitigation: Stage 6 proposes the list and asks once.

## Stage 1 — Sync v3 to Railspike `v1`

**Estimate: 0.04**

- Goal: v3 runs the current Railspike before we change it.
- Dependencies: none.
- Expected changes: `./v3 railspike sync --ref=v1` on this branch; `RAILSPIKE_SOURCE.md`, the CLI default pin and its test; a `railspike_workflow.md` entry.
- Verification approach: the installed files match the `v1` tag byte-for-byte; run the sync and workflow tests.
- Estimate details: driver: first sync since the one-number releases; uncertainty: the version pattern check may still expect `vX.Y.Z`.
- Risks or open questions: if the sync script refuses a one-number tag, fix its pattern in this stage.
- Canonical components/API contracts touched: `scripts/railspike_sync.sh`, `docs/railspike/RAILSPIKE_SOURCE.md` (reused).

## Stage 2 — Commit on write in Railspike upstream

**Estimate: 0.12**

- Goal: Railspike itself says to commit each step when it is written and record its approval in its `Status:` line.
- Dependencies: push access to `rlspk/railspike` (Railspike develops in line on `main`).
- Expected changes:
  - `RAILSPIKE.md`: the approval commit gate becomes "commit on write, approve in Status". Drafts are committed to the default branch with `Status: … awaiting approval`, and the approval commit edits that line. The feature branch is still created at the first approval. Remove "keep drafts uncommitted", the "draft, not approved" handoff exception and the commit-discipline duplicates. Add the plans index entry at cycle start and the `parked` convention. A handoff prompt names the oldest open cycles when the host has a list.
  - Step 1–3 workflow files and `README.md` line 143: matching wording, and each "before" checks the recorded approval.
  - Release `v2`.
- Verification approach: grep shows no remaining "uncommitted until approval" rule; a dry read of Step 1→2 with a draft on `main` refuses to start Step 2.
- Estimate details: driver: the rule appears in 7 places; uncertainty: one-shot's planning commit may need a matching edit.
- Risks or open questions: drafts read as approved (see Key Risks); protected branches use the fallback.
- Canonical components/API contracts touched: Railspike approval commit gate and handoff prompts (extended, not replaced).

## Stage 3 — Sync v3 to Railspike `v2`

**Estimate: 0.03**

- Goal: v3 follows the new rule.
- Dependencies: Stage 2's tag.
- Expected changes: the same sync as Stage 1 to `v2`; a `railspike_workflow.md` entry; `AGENTS.md` gets one line saying to check `./v3 plans open` at the start of a work session (added after Stage 4).
- Verification approach: byte match with `v2`; sync tests.
- Risks or open questions: none beyond Stage 1.
- Canonical components/API contracts touched: same as Stage 1.

## Stage 4 — `./v3 plans open`

**Estimate: 0.12**

- Goal: one command lists every open cycle, oldest first.
- Dependencies: none (it can run in parallel with Stages 1–3).
- Expected changes:
  - `scripts/plans.php` with `plans open [--text] [--branches] [--dir=PATH]`, wired into the `./v3` dispatcher and its usage text.
  - A small class with `scan(string $plansDir): list<OpenCycle>` and `fromBranches(string $repoRoot): list<OpenCycle>`. An `OpenCycle` holds its folder, latest step, approved-or-not, parked flag, last commit date, `Status:` text and branch.
  - Open means no Step 4 summary and no one-shot record. Groups: waiting on approval, approved not built, parked. Flat legacy plans are skipped.
- Verification approach: `tests/PlansOpenTest.php` with fixture folders (Step 1 only, approved Step 3, Step 4, one-shot, parked, flat legacy, no `Status:`). Run against the real repo: it must list the 17 cycles from the Step 1 scan.
- Estimate details: driver: free-text `Status:` lines; uncertainty: last-commit dates for 700+ folders need one `git log` pass, not one per folder.
- Risks or open questions: approval is read from the `Status:` text ("approved"), so a bare "Step 2 proposed" counts as waiting; old cycles without `Status:` are shown as "unknown".
- Canonical components/API contracts touched: `./v3` dispatcher and the `scripts/feedback.php` CLI pattern (reused).

## Stage 5 — Rescue branch-only plans

**Estimate: 0.06**

- Goal: nothing lives only on a `plans/*` branch.
- Dependencies: Stage 4 (`--branches` shows what's left).
- Expected changes: bring `stale_name_keys`, `cockpit_readable_status`, `history_sync_active_keys`, `nostr_bridge`, `session_replacement`, `session_signed_cookie`, `nostr_strengths_checklist.md` and `sign_in_state_checklist.md` to `main` in their folders, each with a `Status:` line; compare the three 2026-11-09 Step 3 branches with `main` and keep whichever copy is newer.
- Verification approach: `./v3 plans open --branches` shows no branch-only cycle.
- Risks or open questions: deleting the old branches is left to the maintainer, not done here.
- Canonical components/API contracts touched: `docs/plans/README.md` index (reused).

## Stage 6 — Triage stalled cycles

**Estimate: 0.08**

- Goal: the open list shows only cycles someone means to finish.
- Dependencies: Stages 4–5.
- Expected changes: one proposed list (live / parked / superseded) for the 17 cycles, asked as a single question; `Status:` lines updated to match; the 5 chat-only cycles (`operator_theme_choice`, `profile_theme`, `linkedin_import`, `post_revision`, `https_nudge`) filed as backlog items in `docs/feedback/items/`.
- Verification approach: `./v3 feedback check` passes; `./v3 plans open` matches the decisions.
- Risks or open questions: the maintainer's time; if there's no answer, everything stays open and nothing is parked by guess.
- Canonical components/API contracts touched: feedback item records (`docs/specs/feedback_item_record_v1.md`, reused).

## Stage 7 — Reminders

**Estimate: 0.03**

- Goal: the list shows up without anyone asking.
- Dependencies: Stage 6.
- Expected changes: the sweep section of `docs/agents/claude_zenmemes_skill.md` runs `./v3 plans open --text` from a clone and mentions the three oldest; the matching account skill is proposed for update in chat (it lives outside the repo).
- Verification approach: one real sweep shows the list.
- Risks or open questions: none.
- Canonical components/API contracts touched: sweep procedure (extended).

## Concepts touched

None of v3's concept docs. `./v3 plans` is tooling, not a site concept.

*— Claude · 2026-12-13 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
