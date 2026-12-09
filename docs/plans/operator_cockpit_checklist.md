# Operator cockpit checklist

Tracks the operator cockpit epic: a cockpit-style Tools page that answers "does anything need me?" at a glance. Update it when a step is approved, a PR opens or merges, or the maintainer accepts a cycle. Design: [mockups A–D](https://claude.ai/artifact/BowpWbBvXETEmxNSc7viMi) (D is the target). First cycle: [Step 1](./operator_cockpit/operator_cockpit_step1_solution_assessment.md) (lists the epic), [Step 4](./operator_cockpit/operator_cockpit_step4_implementation_summary.md). Concepts: [status check](../concepts/status_check.md), [status history](../concepts/status_history.md).

Approver: the maintainer approves every step. No delegation.

## Resume here

- Next: the maintainer reviews `cockpit_plain_cards` (PR) and approves Step 1 of `cockpit_readable_status` (item 1a). Item 1's acceptance (history file, iPhone recheck) is still open.
- Waits on: the maintainer (PR review, Step 1 approval, item 1 acceptance).
- Branch: `fix/cockpit_plain_cards` (PR open); Step 1 on `plans/cockpit-readable-status`. Each new item starts from a freshly fetched `origin/main`.
- Last session: 2026-12-09.

## Items

MVP line: items 1–3 make the first usable release. Items 4–7 are candidates.

### 1. `operator_cockpit` (staged; estimate 0.80, retrospective 0.85)

Status checks, the two-row annunciator, `/tools/status.txt`, the header status and `state/logs/status_history.txt`, behind `FORUM_OPERATOR_COCKPIT_ENABLED`.

- [x] Steps 1–3 approved (Option B, first slice), 2026-11-30
- [x] Stages 1–6 built; Stage 7 concept entries written
- [x] PR #506 opened and merged
- [x] Deployed with the flag on in prod (seen 2026-12-01)
- [ ] Stage 7 checks, recorded in the Step 4 summary: at least 7 modules with a real source (9, met); `/tools/` under 300 ms (about 110 ms over static, met); header pill on the iPhone SE in Safari with `/tools/status.txt` as the fallback (pill shown, panel overflowed: recheck after `cockpit_prod_feedback`; fallback not reported); header status on a page served in high-traffic mode (met); one history block per change (not checked)
- [ ] Maintainer accepts
- Follow-up one-shot `cockpit_copy_trim` ([record](./cockpit_copy_trim/cockpit_copy_trim_one_shot.md)), from his first look on a local install: shorter text, stale test history unlit after 3 days, softer borders. PR #507 merged 2026-12-01; seen in prod 2026-12-01 (Tests "15 failing, 5 days ago" unlit).

- Follow-up one-shot `cockpit_prod_feedback` ([record](./cockpit_prod_feedback/cockpit_prod_feedback_one_shot.md)), from his prod check: header status for operators only, "Advisory" instead of "To do", module names link to where to act (Keys drops "In User Access."), the phone panel stays on screen, Traffic lights while high-traffic mode is on, Deploy's limit 1000 ms. PR #510 merged 2026-12-01.
- Follow-up one-shot `cockpit_header_refresh` ([record](./cockpit_header_refresh/cockpit_header_refresh_one_shot.md)): after a deploy the header still said the site was behind until a second reload (it reused the last check for a minute); it now checks fresh on every Tools page. The panel was see-through in themes with a translucent `--panel` (Arena: transparent), so the nav showed through; it now sits on the page colour. PR open.

- Follow-up one-shot `cockpit_plain_cards` ([record](./cockpit_plain_cards/cockpit_plain_cards_one_shot.md), PF-20261208-F06 items 1–3), from his "hard to read and inconsistent" thread (thread-20261208040259-e18e9f49): each module reads as name, plain question and answer; sources behind the card's π; Deploy says "up to date". PR open.

### 1a. `cockpit_readable_status` (staged; estimate unrated)

PF-20261208-F06 items 4–6 plus PF-20261208-F15: lit modules look different from quiet ones and carry one next step; stale results read as stale with a way to run again; a one-line strip of lights across the top that expands to the full board. Tests needs somewhere to link (no page shows test results yet). Step 1 written 2026-12-09, awaiting approval.

### 1b. Header audience — settled 2026-12-01

His choice: operators only; the annunciator and `/tools/status.txt` stay public. Built in `cockpit_prod_feedback` (above), not as its own cycle.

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

### Logged candidates (2026-12-08)

From the maintainer's Tools findability request: the annunciator as one line of lights that expands to today's view (PF-20261208-F15, his ask), and Tools buttons carrying their lit module's light (PF-20261208-F13, Claude's idea). Other items from the same request: PF-20261208-F09 to F12 and F14.

## Wording

No "master" anywhere: the header is the status, the mode row is Site mode. The `todo` level reads "Advisory".
