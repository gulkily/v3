> **Feature plan:** [Step 1](./status_backup_pages_step1_solution_assessment.md) · [Step 2](./status_backup_pages_step2_feature_description.md) · [Step 3](./status_backup_pages_step3_development_plan.md) · [Step 4](./status_backup_pages_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/status_backup_pages` (standing P2 enrollment) · [ledger](../effort_ledger/status_backup_pages.md)
Extended estimates: enabled

Status: Step 1 approved 2026-12-28 (Option B)

Feedback item: PF-20261104-F03 (Explain System State READY)

**Cycle estimate: 0.80**

# Step 1: Solution Assessment: System status and Backup pages

## Original Query

Ilya, 2026-12-28:

> let's pick one or two pages for v3/zenmemes that would be helped by this, target audience advanced user, either the backup page, or maybe the system status page (this would take several). can you make one trial mockup, please?

On the Backup mockup:

> this is great. it just needs a way to discover/know that the app code and git history are also available

On the System status mockups:

> these are good mockups. we are injecting a lot of new language in them that gives them a conversational/casual personality, and this is wrong. the language should be plain and easy to understand. consider STE or similar. also, the word READY was chosen for a reason, and even when system has performance issues, it should still report READY if it is ready within reason.

> i am attached to the original green text rectangular "READY" with no checkbox, please.

Then, after mockups in six themes: "write step 1 please".

## Understood Intent

Build the two mocked-up pages, `/tools/codebase/` (System status) and `/tools/backup/`, for advanced users. An operator sees what to do. Everyone can still read every value and its source.

Mockups: [picture](./status_backup_pages_mockups.png) (Word 97, LCD and Ochre), [all six](https://claude.ai/artifact/LWzChTsWjePPwiFfT6g1ZY).

## Problem

System status lists facts but not what to do about them, and it is itself one of the slowest pages; Backup explains its contents in long sentences.

## Evidence

- One logged load of `/tools/codebase` took 10,149 ms (2026-12-28 08:59:20 UTC). Download sizes took 5,006 ms, storage sizes 2,147 ms and the working tree check 956 ms. This is one sample, taken while other pages were slow too.
- Deploy said "up to date" from a check on 2026-12-27 08:32 UTC. Four pull requests had merged since (#770 to #773).

## The same in every option

- READY keeps its box, its style and its rule: the read model is current, readable and unlocked. Slow pages never change it.
- Text is plain and short, in the style of Simplified Technical English. It uses the site's existing terms.
- Every value and source command on System status today stays, under "System values".
- Backup keeps its download links. Its drawings take their colors from the active theme.
- Both pages work without JavaScript and use the site's normal cards. No theme needs its own rules.

## Option A: New layout only

**Estimate: 0.45**

Rebuild both pages to the mockups with the data they load today. System status gets the summary tiles, the slow page chart and folding logs. It has no Actions list.

Storage changes: none

- Pro: smallest, with no new rules to agree on.
- Con: the page still says what is wrong but not what to do.
- Con: it stays slow.
- Driver: two templates checked in many themes. Range 0.35 to 0.60.

## Option B: Layout, Actions and a fast page

**Estimate: 0.80**

Option A, plus an Actions list built from the checks the cockpit already runs, missing images and recent slow pages. Each action has one button that opens the page where you act. The three slow measurements come from a small saved file with their time shown, and refresh in the background.

Storage changes: none (the saved file is a cache under `state/cache/`, not the read model)

- Pro: it answers "what do I do?" and removes most of the measured delay.
- Pro: it reuses the cockpit checks, so the two pages can't disagree.
- Con: saved sizes can be out of date, so the page must show their age.
- Con: the page never contacts GitHub. An old update check becomes an action, "Update check is 1 day old".
- Driver: the refresh and its failure cases. Range 0.65 to 1.00.

## Option C: Option B plus the operator logs

**Estimate: 1.20**

Option B, plus logs of deploys, failed background tasks and failing tests, for operators only. The same Actions list also appears on Tools.

Storage changes: none

- Pro: one place for everything an operator checks. It would complete the open [cockpit_readable_status](../cockpit_readable_status/cockpit_readable_status_step1_solution_assessment.md) Step 1.
- Con: above 1.0, so it should be split.
- Con: error text can hold private paths, so it needs its own access rules.
- Driver: operator-only logs. Range 0.95 to 1.40.

## Recommendation

**Option B**, built in this order: Backup, then a fast System status, then Actions. Each part is useful alone.

`cockpit_readable_status` has waited for approval since 2026-12-09 and plans a similar list, "Next up", on Tools. Build the list once, here. That plan then keeps only its operator logs and reuses this list.

## Questions

Each states what Step 2 will assume.

1. "READY never depends on speed." Or is there a limit?
2. "Slow pages become an action at 5 slow loads in 10 minutes, not counting Tools pages." Or another number?
3. "Everyone sees the Actions list; only operators can act." The cockpit works this way now. Or operators only?
4. "One line under READY says what it means: Read model is current, readable and unlocked." Or leave it out?
5. "The Actions list in cockpit_readable_status moves here." Or keep the two plans apart?

## Concepts touched

[Status check](../../concepts/status_check.md) (reused by a second page), [page timing](../../concepts/page_timing.md) (read), [application update](../../concepts/application_update.md) (read), [high-traffic mode](../../concepts/high_traffic_mode.md) (read), [content snapshot export](../../concepts/content_snapshot_export.md) (presentation only).

## Study checkpoint

Step 1 handoff, 2026-12-28 UTC, single exposed Claude rater. Scope v1, recommended Option B. Starting revision `56bd29a`; reference R1, protocol P2. Pristine intake missing: the mockups were made and both pages' code was read before rating. Options A 0.45, B 0.80, C 1.20, non-additive.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

## Approval

2026-12-28: Ilya replied "approved step 1", with two answers:

- On "READY never depends on speed": "let's refine this, but should still be ready". Step 2 proposes the refined rule.
- On "Slow pages become an action at 5 slow loads in 10 minutes, not counting Tools pages": "sounds good".

He didn't change questions 3 to 5. Step 2 carries them forward.
