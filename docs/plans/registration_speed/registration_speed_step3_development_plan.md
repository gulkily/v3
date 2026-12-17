> **Feature plan:** [Step 1](./registration_speed_step1_solution_assessment.md) · [Step 2](./registration_speed_step2_feature_description.md) · [Step 3](./registration_speed_step3_development_plan.md) · [Step 4](./registration_speed_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./registration_speed_debug_log.md))
Effort study: `v3/registration_speed` ([ledger](../effort_ledger/registration_speed.md))
Extended estimates: enabled

Status: Step 1 approved 2026-12-16 (`cd5bf83`); Step 2 approved 2026-12-16 (`60728ac`); Step 3 approved 2026-12-16; Step 4 in progress.

**Cycle estimate: 0.50**

# Step 3: Development Plan — save a name in place

Storage changes: none. Uses the existing `posts_author_identity_idx` and `activity_author_identity_idx`.

## Concepts touched

[Initial naming](../../concepts/initial_naming.md): Stage 5 adds one line saying a name save updates in place, with a full rebuild as fallback. No other concept changes.

## Completion Contract

- **Normal entry:** a member presses Continue after typing a name (Account, invitation, pledge, or later the composer field). The browser calls `/api/prepare_profile_name` and `/api/finalize_profile_name`; neither the browser nor the request format changes.
- **End-to-end outcome:** the save returns in about a second on the host, the read model equals a full rebuild, the member's name shows on their profile and posts, and cached pages that don't show the member keep their static files.
- **Recovery:** if the read model was behind before the commit, or the in-place update throws, the save falls back to today's full rebuild and full page clearing, logs the reason, and still succeeds. Retrying a lost response through `recoverProfileName()` follows the same rule.
- **Deployment / external check:** after the maintainer deploys with Deploy now, Claude re-saves the name of its own key (`claude-ilya-agent`, hundreds of posts, so the heavy case) through the API from a machine that can reach zenmemes.com. The response must show the in-place path and under 5 s total, and an unrelated cached page must survive. This leaves no test member behind.
- **Release condition:** Stages 1–4 pass locally and on the zenmemes.com copy; the PR is merged and deployed; the Stage 5 live check passes.

## Key Risks

- **High risk:** **Wrong name owner for a shared name.** The rebuild gives a shared name's route to the first identity in sorted file order. Impact: mentions and `/user/<name>` go to the wrong member. Early validation: Stage 1 equality tests for "take a held name" and "free a name". Mitigation: one shared route rule used by both paths.
- **High risk:** **Missed copy of the name** (approver names, activity author fields, the name-change activity row). Impact: stale names until the next rebuild. Early validation: the whole-database `ReadModelSnapshot::differences` comparison in Stage 1's tests. Mitigation: add each copy to Stage 2's update.
- **Pages left stale.** Impact: a cached page shows the old name. Early validation: Stage 3 test lists the cleared paths for a member with posts in several threads and approvees. Mitigation: start from the full-clear set and remove only families that can't show the member.
- **Host timing differs.** Early validation: timings in the response (Stage 3) and the live check (Stage 5).

## Stage 1

**Estimate: 0.10**

- Goal: failing equality tests that pin the rebuild's result for name saves, and one shared route rule.
- Dependencies: approved Step 3.
- Expected changes: a new `ProfileNameInPlaceTest` with four cases (first name for a new key, rename of a member with posts, replies and approvees, taking a name another key holds, freeing a name that another key then inherits). Each commits a signed name record, runs the save, and compares with a fresh rebuild through `ReadModelSnapshot::differences`. Move the route rule ("first identity in sorted file order wins") out of `ReadModelBuilder` into a small shared helper, e.g. `UsernameRoutes::ownerFor(token, identities): ?string`, and have the rebuild call it. The tests fail until Stage 2.
- Verification approach: `./v3 test --smoke ProfileNameInPlaceTest PrebuildSwitchTest`; the rebuild-only assertions pass after the helper move.
- Estimate details: driver: building four fixtures with signed name records; uncertainty: low.
- Risks or open questions:
  - Impact: a helper move could change rebuild output. Early warning: existing rebuild tests. Mitigation: no logic change in the move.
- Canonical components/API contracts touched: `ReadModelBuilder` profile/route pass (reuse, logic moved not copied); `ReadModelSnapshot` (reuse); `ProfileNames` (reuse unchanged).

## Stage 2

**Estimate: 0.15**

- Goal: the read model updates for one member's name and equals a rebuild.
- Dependencies: Stage 1.
- Expected changes: `IncrementalReadModelUpdater::applyProfileName(string $identityId, string $commitSha): array` (timings), in one transaction beside `applyIdentityLink()`. It sets the profile's name, token, fallback label and name-history flag; updates `author_label` and `author_username_token` on the member's posts and activity; updates `approved_by_label` on profiles they approved; inserts the "Changed username" activity row the rebuild writes; reassigns routes for the old and new token with the Stage 1 rule; records the commit. Shared row-building with the rebuild's name activity goes through one function, not a copy.
- Verification approach: Stage 1's four tests pass; `SingleRequestPostingTest` and `ActivityProjectionTest` still pass.
- Estimate details: driver: the number of places the name is copied; uncertainty: the activity row's `source_commit_sha` and ordering.
- Risks or open questions:
  - Impact: an activity row differs from the rebuild's. Early warning: snapshot differences. Mitigation: reuse the rebuild's row builder.
- Canonical components/API contracts touched: `IncrementalReadModelUpdater` (extend; reuses `linkIdentityActivity`-style author updates); `ReadModelBuilder` name activity rows (shared).

## Stage 3

**Estimate: 0.12**

- Goal: the name save uses the in-place path, clears only the member's pages, and reports timings.
- Dependencies: Stage 2.
- Expected changes: `finalizePreparedProfileName()` and `recoverProfileName()` call a new `synchronizeProfileNameDerivedState()` shaped like `synchronizeIdentityDerivedState()`: in place when `canIncrementallyUpdateReadModel()`, else (or on any error) `refreshDerivedStateAfterCommit()` with `logRebuildFallback()` and full clearing. New `StaticArtifactInvalidator::invalidateRenamedMember(profileSlug, oldName, newName, threadIds, approveeSlugs)`, composed from `invalidateAccountHistory()`, the thread paths and the top-level pages and offline snapshot that `invalidateRemovedPost()` clears. The result gains `timings` and `derived_path` (`in_place` or `full_rebuild` with a reason); `saveRegisteredName` ignores unknown fields, so the browser is unchanged.
- Verification approach: `WriteApiSmokeTest`, a cleared-paths test (unrelated cached page survives), a fallback test with a stale marker, and the browser `account_initial_name.mjs` and `invite_username.mjs` checks.
- Estimate details: driver: page families that show names; uncertainty: QDB quote pages.
- Risks or open questions:
  - Impact: stale pages. Early warning: cleared-paths test. Mitigation: start from the full set.
- Canonical components/API contracts touched: `LocalWriteService` name save and recovery (change refresh and clearing only); `StaticArtifactInvalidator` (one composed method); `/api/finalize_profile_name` result (two added fields).

## Stage 4

**Estimate: 0.06**

- Goal: measured speed on a zenmemes.com copy.
- Dependencies: Stage 3.
- Expected changes: add a `name_save` case to `scripts/benchmark_profile_registration.php` (fresh key's first name, and a rename of the busiest member). Run it on the copy downloaded on 2026-12-16 (6,733 posts, 389 members) on the cloud test machine; record results beside this plan.
- Verification approach: name save under 1 s against 5.1 s for the rebuild; `profile_rows_updated` limited to the member and their approvees; `RegistrationBenchmarkTest` passes.
- Estimate details: driver: setup reuse from Step 1; uncertainty: low.
- Risks or open questions: none beyond host differences, covered in Stage 5.
- Canonical components/API contracts touched: benchmark runner (extend).

## Stage 5

**Estimate: 0.07**

- Goal: confirm on zenmemes.com, close the records, open the PR.
- Dependencies: Stages 1–4; the maintainer merges and deploys.
- Expected changes: tick "Profile-name changes" in the [rebuild triggers checklist](../rebuild_triggers_checklist.md); the concept line; feedback item for this cycle with `Feedback:` trailers; Step 4 summary. Open the PR from `feat/registration-speed` with a checkout snippet. After deploy, Claude prepares and signs a same-name save for `claude-ilya-agent` through the API from the cloud test machine, then checks the result's `derived_path` and timings, the profile page, and that a cached page of an unrelated thread still has its file. If it falls back, record the reason and stop.
- Verification approach: the live response and page checks above; the maintainer may also name a fresh key from his phone.
- Estimate details: driver: waiting on deploy; uncertainty: low; same-name saves are accepted while username changes are on, as on zenmemes.com.
- Risks or open questions:
  - Impact: a failed live save would rebuild once (today's behavior). Mitigation: fallback keeps it safe.
- Canonical components/API contracts touched: none new.

Out of scope, kept as is: the deploy prebuild catch-up still falls back for name records (`PrebuildSwitchTest` stays valid); the identity step's all-posts pass is [PF-20261216-F01](../../feedback/items/PF-20261216-F01.txt).

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/registration_speed` | Step 3 handoff | 2026-12-16 | Claude | 0.50 | v1: Option A, five stages | R1 | Single exposed rater | Reaffirmed; stage estimates are not summed |

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*
