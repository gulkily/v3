> **Feature plan:** [Step 1](./registration_speed_step1_solution_assessment.md) · [Step 2](./registration_speed_step2_feature_description.md) · [Step 3](./registration_speed_step3_development_plan.md) · [Step 4](./registration_speed_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./registration_speed_debug_log.md))
Effort study: `v3/registration_speed` ([ledger](../effort_ledger/registration_speed.md))
Extended estimates: enabled

Status: Step 1 approved 2026-12-16 (Option A, commit `cd5bf83`); Step 2 approved 2026-12-16 (`60728ac`); Step 3 written, awaiting approval.

**Cycle estimate: 0.50** (revised from 0.45; see the effort snapshot)

# Step 2: Feature Description — save a name in place

## Problem

Choosing a name rebuilds the whole read model inside the request and then clears every cached page. On zenmemes.com that took about 70 seconds tonight, every other write waited behind it, and the next visitor to every page paid for a fresh render. Every new member goes through this.

## Concepts touched

[Initial naming](../../concepts/initial_naming.md): the rule is unchanged; the entry gains a line that a name save updates in place, with a full rebuild as fallback.

## User Stories

- As a newcomer choosing a name (Account, the composer's "Choose a name", a pledge or an invitation), I want the save to finish in a second or two so that I can carry on with what I came to do.
- As a member renaming, I want my posts to show the new name right away, the same as after a rebuild.
- As anyone else on the site, I want pages and my own writes to stay fast while someone else picks a name.
- As the operator, I want the name save to report its stage timings, the way identity creation does, so that I can see it is fast on the host.

## Core Requirements

- **In-place update.** After the name commit, the read model is updated for that member only: their profile (name, name token, fallback label, name-history flag), the author name on their posts and activity, the "approved by" name on profiles they approved, a "Changed username" activity row, and the username routes for the old and new name.
- **Same result as a full rebuild.** For every case the in-place path handles, the read model afterwards equals a fresh full rebuild, including which member a shared name routes to.
- **Targeted page clearing.** Only pages that show the member's name are cleared: their profile and user pages, the members list, recent and activity pages, pages listing their posts, and pages of members they approved. Other cached pages stay.
- **Safe fallback.** When the read model was behind before the commit, or the in-place update fails, the save does what it does today: full rebuild and full page clearing. Retrying a lost response (the recovery path) follows the same rule.
- **Timings in the result.** The save returns its stage timings and which path it took.

## Delivery Scope and Completion Boundary

Work type: application change, plus this cycle's records, the [rebuild triggers checklist](../rebuild_triggers_checklist.md) item "Profile-name changes", touched concept entries and study-ledger bookkeeping. No new dependencies. Storage changes: none. Out of scope: the identity step's all-posts pass (REG-10/11, next cycle), the composer's inline name field ([choose_name_inline](../choose_name_inline/choose_name_inline_step1_solution_assessment.md)), and other rebuild triggers.

Completion boundary: on zenmemes.com, choosing a name for a fresh key from Account returns in a few seconds, the response shows the in-place path, the new name appears on the key's first post, and a cached page unrelated to the member keeps its static file. Release condition: local equality and timing tests on a zenmemes.com copy, then the live check.

Known environment: zenmemes.com on DreamHost shared hosting, deployed with Deploy now. Signup happens in browsers, often on an iPhone during an in-person demo. If the in-place update fails on the host, the save still succeeds through the full rebuild, slowly, as today; the response names the fallback reason and the PHP log has the existing "fell back to a full rebuild" line. Evidence for the live check is the response timings and page state on zenmemes.com; the test machine does not satisfy it.

## Shared Component Inventory

- **Name save** (`LocalWriteService::finalizePreparedProfileName()`, `recoverProfileName()`): replace the unconditional rebuild and full clearing; commit, signature checks and result fields stay.
- **Targeted updater** (`IncrementalReadModelUpdater`): add the name update beside `applyIdentityLink()` and `applyPostRemoval()`, reusing its profile, route and activity helpers and the existing author indexes.
- **Rebuild rules** (`ReadModelBuilder` profile and route pass, name activity rows): the oracle; shared logic moves to one place rather than being copied.
- **Name history** (`ProfileNames`): reuse unchanged.
- **Page clearing** (`StaticArtifactInvalidator::invalidateAccountHistory()`, `invalidateIdentityLink()`): reuse and extend for pages listing the member's posts.
- **Fallback and logging** (`refreshDerivedStateAfterCommit()`, `logRebuildFallback()`, `canIncrementallyUpdateReadModel()`): reuse unchanged.
- **Browser** (`saveRegisteredName` in `browser_signing.js`): no change; the result shape stays compatible.

## Risks

- **Route ownership differs from the rebuild.** A rebuild gives a shared name to the first matching identity in file order, not the first to claim it. Validate first with equality tests for a first name, a rename, taking a name another key holds, and freeing a name; mitigate by sharing the rebuild's rule.
- **Missed copies of the name** (approver names, activity rows, the offline snapshot). Validate with a full equality comparison across tables; mitigate by adding each copy to the update.
- **Pages the targeted clearing misses**, for a member with many posts. Compare with a full page build in a test; mitigate by clearing every page when the member has posts on many threads.
- **Host timing.** The fix is measured locally; production may differ. Mitigate with the timings in the result and the live check.

## Simple User Flow

1. A newcomer opens Account on zenmemes.com and types a name.
2. They press Continue; the browser signs the name and sends it.
3. The response comes back in a few seconds; the page shows the name.
4. Their first post and their profile show the name; the rest of the site loads from cache as before.

## Success Criteria

- On the zenmemes.com copy, a name save takes under 1 s on the test machine (against 5.1 s for the rebuild alone) and touches no other member's profile.
- Equality tests pass for every case in the risks above.
- On zenmemes.com, a fresh key's name save returns in under 5 s with the in-place path, and an unrelated cached page survives it.
- "Profile-name changes" is ticked in the rebuild triggers checklist.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/registration_speed` | Step 2 handoff | 2026-12-16 | Claude | 0.50 | v1: Option A | R1 | Single exposed rater | Revised from 0.45: the name is also copied into approver names and activity rows, and route ownership follows file order |

## Enhancement Requests

- 2026-12-16, with the Step 2 approval: save a task to do Option C later. Filed as [PF-20261216-F01](../../feedback/items/PF-20261216-F01.txt) (lighter identity step for brand-new members); out of this cycle's scope.
