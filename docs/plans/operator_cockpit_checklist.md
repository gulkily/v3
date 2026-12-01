# Operator cockpit checklist

Tracks the operator cockpit epic: a cockpit-style Tools page that answers "does anything need me?" at a glance. Update it when a step is approved, a PR opens or merges, or the maintainer accepts a cycle. Design: [mockups A–D](https://claude.ai/artifact/BowpWbBvXETEmxNSc7viMi) (D is the target). First cycle: [Step 1](./operator_cockpit/operator_cockpit_step1_solution_assessment.md) (lists the epic), [Step 4](./operator_cockpit/operator_cockpit_step4_implementation_summary.md). Concepts: [status check](../concepts/status_check.md), [status history](../concepts/status_history.md).

Approver: the maintainer approves every step. No delegation.

## Resume here

- Next: finish item 1's prod acceptance (Stage 7), then settle the header audience question in item 1b, then start item 2.
- Waits on: the maintainer turning on Feature Flags → Operator cockpit in prod and checking the iPhone.
- Branch: none open. Each new item starts from a freshly fetched `origin/main`.
- Last session: 2026-12-01.

## Items

MVP line: items 1–3 make the first usable release. Items 4–7 are candidates.

### 1. `operator_cockpit` (staged; estimate 0.80, retrospective 0.85)

Status checks, the two-row annunciator, `/tools/status.txt`, the header status and `state/logs/status_history.txt`, behind `FORUM_OPERATOR_COCKPIT_ENABLED`.

- [x] Steps 1–3 approved (Option B, first slice), 2026-11-30
- [x] Stages 1–6 built; Stage 7 concept entries written
- [x] PR #506 opened and merged
- [ ] Deployed with the flag on in prod
- [ ] Stage 7 checks, recorded in the Step 4 summary: at least 7 modules with a real source; `/tools/` under 300 ms; header pill on the iPhone SE in Safari with `/tools/status.txt` as the fallback; header status on a page served in high-traffic mode; one history block per change
- [ ] Maintainer accepts
- Follow-up one-shot `cockpit_copy_trim` ([record](./cockpit_copy_trim/cockpit_copy_trim_one_shot.md)), from his first look on a local install: shorter text, stale test history unlit after 3 days, softer borders. PR #507 merged 2026-12-01. Not yet seen in prod.

### 1b. Header audience (one-shot; estimate 0.10) — needs the maintainer's choice

The header status shows to every visitor, including visitors without a session, because Step 1's answer was "everyone sees the annunciator". Proposed: keep the annunciator and `/tools/status.txt` public, show the header pill only to approved members, or only to operators. Waiting for his choice; not started.

### 2. `cockpit_telemetry` (staged; estimate unrated)

Four small charts on Tools as in mockup D: visits per hour (anonymous vs signed in), posts per hour, task queue by status, recent test runs. Each shows its query. Read `public/assets/` and any existing chart code first; no new third-party library without the dependency approval in `CONTRIBUTING.md`.

### 3. `cockpit_facts_log` (staged; estimate unrated)

System facts (version, schema, rebuilt at, lock, stale marker, approved profiles), each value next to its label with its command and a Run button for read-only SQL; a flight log that merges deploys, rebuilds, test runs, key approvals and agent posts; the command palette. Reuse System status (`templates/pages/codebase_state.php`, `OperatorStatusCollector`) and the SQLite Viewer's query action.

### 4. `cockpit_guarded_switches` (staged; estimate unrated)

Rollback, Make root and Full import behind a "lift guard" step on Tools. All three exist elsewhere; this is placement and a second step, not new actions. Later candidate from conversation: a two-person rule (a second approved key confirms).

### 5. `cockpit_flight_recorder` (staged; estimate unrated)

A time scrubber over `state/logs/status_history.txt`: drag back and the annunciator and flight log show that moment. Item 1's history has gaps between views; a task worker check may be needed to fill them.

### 6. `cockpit_runbooks` (staged; estimate unrated)

A checklist behind each lit module, read from `docs/runbooks/` (`tests_failing_on_main.md`, `backup_overdue.md`, `deploy.md` first), with tick boxes and each step's command.

### 7. `cockpit_copilot` (staged; estimate unrated)

A diagnosis written before the operator opens a lit module, with the command that found it, and a hand-off prompt plus a claim, built like the backlog Start prompts and the work claim. Needs decisions on where the copilot runs and what it may read.

## Wording

No "master" anywhere: the header is the status, the mode row is Site mode.
