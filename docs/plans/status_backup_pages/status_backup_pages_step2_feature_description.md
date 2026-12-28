> **Feature plan:** [Step 1](./status_backup_pages_step1_solution_assessment.md) · [Step 2](./status_backup_pages_step2_feature_description.md) · [Step 3](./status_backup_pages_step3_development_plan.md) · [Step 4](./status_backup_pages_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/status_backup_pages` (standing P2 enrollment) · [ledger](../effort_ledger/status_backup_pages.md)
Extended estimates: enabled

Status: Step 2 written 2026-12-28; awaiting approval. Step 1 approved 2026-12-28 (Option B), commit `96ac514`.

Feedback item: PF-20261104-F03

**Cycle estimate: 0.85**

# Step 2: Feature Description: System status and Backup pages

Storage changes: none. Saved measurements are a cache file under `state/cache/`, not the read model.

Mockups: [picture](./status_backup_pages_mockups.png), [all six](https://claude.ai/artifact/LWzChTsWjePPwiFfT6g1ZY).

## Problem

System status lists facts but not what to do about them, and it loads slowly. Backup explains its contents in long sentences.

## User stories

- As an operator, I want a list of actions, each with a button, so that I know what to do and where.
- As an operator, I want recent logs on the same page, so that I can find a cause or give the log to an agent.
- As an advanced user, I want every value with its source, so that I can check it myself.
- As anyone who wants a copy of the site, I want to see what each download holds and what is not included.

## Core requirements

1. **READY means the site can serve its content.** The read model is current, readable and unlocked. Slow page loads never change it.
2. **Slow page loads show directly under READY** while they are an action: "Slow page loads: 20". Otherwise that line is absent.
3. **Actions lists what needs the operator, most serious first.** Each item has one line and one button to the page where you act.
4. **"No actions necessary" appears only when every check ran.** A check that fails says "Check failed", with Details.
5. **System status never waits for a slow measurement.** Sizes and the working tree check show their last saved result and its time.
6. **Nothing is lost.** Every value, source command and download link on both pages today stays.

## What becomes an action

| Action | When | Button |
| --- | --- | --- |
| Updates not deployed | The site is behind the last update check | Open Deploy |
| Update check is old | The last check was over 1 day ago | Open Deploy |
| Slow page loads | 5 or more in 10 minutes, without Tools pages | Copy log |
| Images missing | The last content backup listed missing images | Open Backup |
| Any other lit cockpit check | As on Tools today | Open its page |

High-traffic mode is a state, not an action. It stays in its own tile. Failing tests have no page yet, so that item has no button.

## Carried forward from Step 1

Everyone sees the Actions list; only operators can act. One line under READY says what it means. The list in `cockpit_readable_status` moves here, and that plan keeps only its operator logs.

## Delivery scope

Work type: application change, in v3 only. Not included: operator-only logs, Actions on the Tools page, open pull requests, contacting GitHub from either page, a page of failing tests, any change to backup files.

## Completion boundary

- **Normal entry:** Tools, then System status or Backup.
- **End-to-end outcome:** on zenmemes.com an operator opens System status, reads READY, follows an action, and sees it leave the list once it is done.
- **Recovery:** with no saved measurement, the page says "Not measured" and measures in the background. If that fails, the old value stays with its time, and Details names the failure.
- **Release condition:** merged and deployed, with both pages checked on zenmemes.com.

## Known user or environment

Ilya uses an iPhone in Safari as well as a desktop.

- **Failure to handle:** the log table is wider than the screen.
- **Next action:** the table scrolls sideways inside its card; time and duration come first.
- **Evidence:** both pages opened on his iPhone. A desktop browser at phone size doesn't count.

## Risks

1. **The page stays slow for another reason.** The evidence is one load. Check first in Step 3: time each part again on zenmemes.com. Mitigation: save any other part that is slow.
2. **Two pages disagree.** Mitigation: Actions reads the cockpit's results and adds no second rule for the same thing.
3. **A saved value looks current when it is old.** Mitigation: its time always shows beside it.
4. **Themes.** v3 has over 20. Check both pages in every permitted theme at desktop and phone width.

## Shared component inventory

- **System status:** extend [`codebase_state.php`](../../../templates/pages/codebase_state.php) and [`CodebaseStateController`](../../../src/ForumRewrite/Http/CodebaseStateController.php). READY keeps its style in [`tool-details.css`](../../../public/assets/tool-details.css).
- **Backup:** extend [`instance.php`](../../../templates/pages/instance.php) and [`InstancePageController`](../../../src/ForumRewrite/Http/InstancePageController.php).
- **Checks:** reuse [`StatusBoard`](../../../src/ForumRewrite/Cockpit/StatusBoard.php) and the links in [`StatusModules`](../../../src/ForumRewrite/Cockpit/StatusModules.php).
- **Slow page loads:** reuse the log in [`RequestTiming`](../../../src/ForumRewrite/Support/RequestTiming.php).
- **Rebuilds:** reuse [`RebuildLog`](../../../src/ForumRewrite/ReadModel/RebuildLog.php).
- **Missing images:** reuse the notice in [`ImageBackup`](../../../src/ForumRewrite/Images/ImageBackup.php).
- **Source queries:** reuse [`query_action.php`](../../../templates/partials/query_action.php).
- **Errors:** the [failure details](../../concepts/failure_details.md) disclosure.
- **New:** the Actions list and the saved measurements. The cockpit shows results as a board, not a list, and nothing saves these measurements today.

## Concepts touched

Extended: [status check](../../concepts/status_check.md) (a second page reads it). Read only: [page timing](../../concepts/page_timing.md), [application update](../../concepts/application_update.md), [high-traffic mode](../../concepts/high_traffic_mode.md). None new.

## User flow

1. An operator opens System status. It says READY and lists three actions.
2. They press Open Deploy, and deploy.
3. They return. The updates item is gone.
4. They press Copy log and give the slow page log to an agent.
5. Later the list is empty. The page says READY and "No actions necessary".

## Success criteria

- With 20 slow page loads in the log, the page says READY and shows the slow page line under it.
- With a stale, locked or unreadable read model, the page does not say READY.
- With one check made to fail, "No actions necessary" does not appear.
- Three loads of System status on zenmemes.com, one minute apart, each take under 1 second on the server.
- Every value, source command and download link from before is still on its page. A test compares the lists.
- Neither page scrolls sideways at 375 px in any permitted theme.
- Both pages show all their content with JavaScript off. Only the Copy buttons need it.

## Questions

1. "Slow page loads show directly under READY, and READY stays." Is this the refinement you meant?
2. "An update check older than 1 day is an action." Or another age?

## Study checkpoint

Step 2 handoff, 2026-12-28 UTC, single exposed Claude rater. Scope v1/B. Starting revision `96ac514`; R1/P2. Projected total 0.80 → **0.85** (new understanding: failed checks must block "No actions necessary", and every theme needs a check).

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*
