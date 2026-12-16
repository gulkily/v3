> **Feature plan:** [Step 1](./registration_speed_step1_solution_assessment.md) · [Step 2](./registration_speed_step2_feature_description.md) · [Step 3](./registration_speed_step3_development_plan.md) · [Step 4](./registration_speed_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./registration_speed_debug_log.md))
Effort study: `v3/registration_speed` ([ledger](../effort_ledger/registration_speed.md))
Extended estimates: enabled

Status: Step 4 complete; merged (PR #686) and deployed (`dfdcbce`). Live check done: name saves run in place; the heavy-rename cost found there is fixed in name_save_evidence. Planning commits verified: Step 1 `4ad0c99` (written) and `cd5bf83` (approved), Step 2 `dec0cd4` / `60728ac`, Step 3 `f93ee4a` / `e1398da`, all on `feat/registration-speed`.

**Cycle estimate: 0.50** (Step 4 entry, Step 3 projection reaffirmed)

# Step 4: Implementation Summary — save a name in place

Storage changes: none.

## Stage 1 - Equality tests and one route rule

**Original estimate: 0.10**
**Retrospective: 0.08**

- Changes:
  - `src/ForumRewrite/ReadModel/UsernameRoutes.php` (new): the shared-name route rule, `rebuildAll(PDO)` and `refresh(PDO, token)`. Owner is the lowest identity ID among holders of the token. Identity files must sit at a path built from their ID (`CanonicalRecordRepository::loadIdentity()`), so this equals "first identity file in sorted path order", the rebuild's old loop.
  - `ReadModelBuilder::indexProfiles()` calls `UsernameRoutes::rebuildAll()` after inserting profiles instead of claiming routes inside the loop. Same result, one rule.
  - `tests/ProfileNameInPlaceTest.php` (new, registered in `tests/run.php`): a four-step scenario (first name for a new key, rename of a member with a thread and an approvee, taking a held name, freeing a name), each compared with a fresh full rebuild via `ReadModelSnapshot::differences`. The first test pins the rebuild's route rule. Later stages reuse the scenario with other save paths.
- Verification:
  - `./v3 test --smoke ProfileNameInPlaceTest SingleRequestPostingTest PrebuildSwitchTest ReadModelCatchUpTest` plus the four `WriteApiSmokeTest` name tests: 568 run, 568 passed. Baseline smoke before the change: 524 passed.
  - Full suite not run (the maintainer runs it).
- Notes:
  - Reuse: `ReadModelSnapshot`, `SignedPostIdentityTest::helper` (the `WriteApiSmokeTest` key/sign/env helpers), `SignedPostTransaction` for committing a name without a refresh.
  - The plan said Stage 1's tests would fail until Stage 2. They pass, because today's save rebuilds; the failing assertions arrive with the in-place modes in Stages 2 and 3.
- Estimate details: original scope as planned; uncertainty low; no revisions.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Stage 2 - In-place name update

**Original estimate: 0.15**
**Retrospective: 0.12**

- Changes:
  - `IncrementalReadModelUpdater::applyProfileName(string $identityId, string $commitSha): array`, one transaction: profile name, token, fallback label and name-history flag; author label on posts (reuses `linkIdentityPosts()`) and activity (reuses `linkIdentityActivity()`); `approved_by_label` on approvees; the "Changed username" activity row (deleted first, so a retry can't add it twice); routes for the old and new token through `UsernameRoutes::refresh()`; metadata. Returns timings plus what Stage 3 needs to clear pages: profile slug, old and new name, approvee slugs, thread IDs.
  - `ProfileNames::activityRow()`: the rebuild and the in-place update build the name-change row in one place.
  - `ensureUsernameRoute()` (identity link) now uses `UsernameRoutes::refresh()`. Before, a newcomer whose ID sorts first never took a shared name's route until the next rebuild; now it matches the rebuild.
  - `ProfileNameInPlaceTest::testTheInPlaceUpdateEqualsARebuild` runs the four-step scenario through `applyProfileName()`.
- Verification:
  - `./v3 test --smoke ProfileNameInPlaceTest SingleRequestPostingTest ActivityProjectionTest ReadModelCatchUpTest PrebuildSwitchTest SignedPostIdentityTest WriteApiSmokeTest::testVerifiedProfileNamesWriteOneOrderedActivityRowEach`: 566 run, 566 passed.
  - Mutation check: with the approver-label update disabled, the equality test fails on bravo's `approved_by_label`; restored.
  - Full suite not run.
- Notes:
  - No other table copies the name: the whole-database snapshot comparison passed for all four steps.
- Estimate details: original scope as planned; uncertainty (activity row commit SHA and order) resolved by the shared row builder; no revisions.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Stage 3 - The name save uses it

**Original estimate: 0.12**
**Retrospective: 0.12**

- Changes:
  - `LocalWriteService::finalizePreparedProfileName()` notes whether the read model was at `HEAD` before the commit, then calls the new `synchronizeProfileNameDerivedState()`. `recoverProfileName()` (lost-response retry) calls it too, replacing its "rebuild if stale, then clear everything".
  - `synchronizeProfileNameDerivedState()`: in place when the read model was current and eligible, then targeted page clearing; otherwise (behind, stale marker, schema, or any error in the update) logs `Read model: profile name update fell back to a full rebuild: <reason>`, rebuilds and clears every page, as before.
  - The result gains `timings` (stage timings, `artifact_invalidate` included) and `derived_path` (`in_place` or `full_rebuild`, with `fallback_reason`). The browser ignores both.
  - `StaticArtifactInvalidator::invalidateRenamedMember()`: starts from the full-clear set and keeps only per-item pages that can't show the member (threads and posts outside the threads they posted in, other members' profiles, unrelated QDB quotes, documentation); also clears the old and new `/user/<name>` pages. The page walk moved into `generatedPresentationPaths()`, shared with `invalidateAllGeneratedPresentation()`.
  - `applyProfileName()` also returns every post ID in the member's threads (post pages), and records the name row's `source_commit_sha` as the commit that last touched the record, as the rebuild does, so a recovery at a later `HEAD` still matches.
  - `WriteApiSmokeTest::testInitialNameRecoversCommittedRefreshFailureAndLostResponse`: its injected rebuild failure now also forces the rebuild path (the save no longer rebuilds when it can update in place).
- Verification:
  - `ProfileNameInPlaceTest`: through the real save, all four steps in place and equal to a rebuild; lost-response retry recovers in place; a rename clears its 10 related pages and keeps 5 unrelated ones; a read model behind `HEAD` falls back with reason "read model behind the repository" and clears every page.
  - `./v3 test --smoke` with `ProfileNameInPlaceTest`, the seven `WriteApiSmokeTest` name tests, `SingleRequestPostingTest`, `PrebuildSwitchTest`, `ReadModelCatchUpTest`, `SignedPostIdentityTest`, `ActivityProjectionTest`: 575 run, 575 passed.
  - Browser: `node tests/browser/account_initial_name.mjs` (public and private), `invite_username.mjs` (five modes), `account_states.mjs`, `pledge_username.mjs`: all pass. `npm install` added the already-pinned `playwright-core` dev dependency locally; no dependency change.
  - Full suite not run.
- Notes:
  - Stage size: about 180 changed lines including tests, over the 50-line guide, as flagged in Step 3.
  - Tag pages, board pages and other list pages are cleared on every rename (they can show the member's rows). Only per-item pages are kept.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Stage 4 - Measured on a zenmemes.com copy

**Original estimate: 0.06**
**Retrospective: 0.06**

- Changes:
  - `scripts/benchmark_profile_registration.php` gains a `name_save` case: a fresh key registers (untimed setup), then the timed part prepares, signs and saves its first name. The report records `derived_path`.
  - `tests/RegistrationBenchmarkTest.php` expects the third case, in place, touching no other author's activity.
- Verification:
  - `php tests/run.php RegistrationBenchmarkTest`: 1 passed.
  - Benchmark on the cloud test machine (4 cores, PHP 8.3) with the zenmemes.com copy downloaded 2026-12-16 (6,733 posts, 389 members, canonical files committed as one Git commit), `--site=zenmemes`, the same script on `main` and on this branch:

    | Run | Code | `name_save` wall | Lock held | Path |
    | --- | --- | --- | --- | --- |
    | main1 | `main` (`e7fb945`) | 21,639 ms | 21,620 ms | full rebuild |
    | new1 | this branch | 503 ms | 485 ms | in place (update 127 ms) |
    | new2 | this branch | 433 ms | 417 ms | in place (update 132 ms) |
    | new3 | this branch | 483 ms | 459 ms | in place (update 117 ms) |

    Registration itself (`fresh_signed`, 1.9–2.1 s) and `historical_link` (0.5–0.7 s) are unchanged, as expected; they are [PF-20261216-F01](../../feedback/items/PF-20261216-F01.txt).
- Notes:
  - `main`'s 21.6 s is higher than the 5.1 s CLI rebuild measured in Step 1: benchmark clones start with an empty signature cache, so the rebuild re-verifies every signature. Production's cache is normally warm; its observed 70 s comes from a slower shared host. Either way the in-place save avoids the rebuild entirely.
  - Of the ~450 ms, the in-place update is ~125 ms, most of it `ProfileNames::history()` (it verifies every name record, cached after the first run per record). The rest is signature verification, the Git commit and page clearing.
  - Plan said "a rename of the busiest member" too; the benchmark can't sign for an existing member without their key, so that case moves to the Stage 5 live check (Claude's own key, hundreds of posts).
  - Success criterion "under 1 s against 5.1 s for the rebuild": met.
- Estimate details: original scope less the busiest-member case (moved to Stage 5); no revisions.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Stage 5 - Records, PR, live check

**Original estimate: 0.07**
**Retrospective: 0.08**

- Changes:
  - [Rebuild triggers checklist](../rebuild_triggers_checklist.md): "Profile-name changes" ticked, live check noted as pending.
  - [Initial naming](../../concepts/initial_naming.md): Recovery line says a save updates in place with full-rebuild fallback; Sources add `IncrementalReadModelUpdater.php` and `UsernameRoutes.php`.
  - `docs/reference/agent_api.md`: the `finalize_profile_name` result's `derived_path`, `fallback_reason` and `timings`.
  - [PF-20261216-B01](../../feedback/items/PF-20261216-B01.txt) filed for this fix, `Workflow: blocked` until deploy and the live check.
  - PR [#686](https://github.com/gulkily/v3/pull/686) opened from `feat/registration-speed`.
- Verification:
  - `./v3 test --smoke ProfileNameInPlaceTest RegistrationBenchmarkTest FeedbackItemCheckTest`: 539 run, 539 passed. `./v3 test LlmsTxtRendererTest PlatformDocsPageTest UsageNamesTest UsagePageKindTest` (read `agent_api.md`): 45 passed. `./v3 feedback check`: 0 problems. `git diff --check`: clean.
  - Final diff review against `main` (`e7fb945`): 11 code/test files, no duplicated logic (route rule and name activity row each live in one place; page walk shared), no storage change, no dependency change.
  - Live check on zenmemes.com, 2026-12-16 ~07:05–07:10 UTC, after the maintainer merged PR #686 and deployed `dfdcbce`, from the cloud test machine:
    - A first attempt to re-save `claude-ilya-agent`'s name was refused before any write: username changes were off. The maintainer turned the flag on for the check, and also allowed a test user.
    - New member (test key `F1CFBC95…F006`, registered then named `registration-speed-check`): name save 1.05 s round trip, server total 710 ms, `derived_path: in_place`. Registration itself: 2.30 s round trip, 1.47 s of it the all-posts approval pass ([PF-20261216-F01](../../feedback/items/PF-20261216-F01.txt)).
    - Busiest member (`claude-ilya-agent`, 1,179 posts in 625 threads): `in_place` both times, 7.26 s and 6.13 s round trip, over the 5 s target. `Server-Timing` showed 5.07 s of 5.88 s in `write_metadata`: the evidence recalculation for every activity row the member wrote. Fixed in the follow-up [name_save_evidence](../name_save_evidence/name_save_evidence_one_shot.md).
    - Unrelated cached page surviving: **unverified** on the live site. A cached page and a regenerated one send the same headers (content-hash ETag, no Last-Modified), and first-hit timing over the network was too noisy to tell. `testARenameClearsOnlyTheMembersPages` covers it locally.
    - `docs/reference/agent_api.md` wrongly said `finalize_profile_name` returns `timings` in the body; they are in `Server-Timing`. Fixed in name_save_evidence.
    - The test user's private key was deleted after the check; the account stays as an unapproved member with only its hidden bootstrap post.
  - Full suite not run.
- Notes:
  - The workspace sandbox can't reach zenmemes.com; the live check runs from the cloud test machine used for Stage 4.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*
