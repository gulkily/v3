> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 4: Implementation Summary — Three Taps

Cycle: `v3/three_taps`, item 1 of the [Three Taps checklist](../three_taps_checklist.md). Step 3 approved 2026-12-09 with its default answers: AI answers "Into it / Mixed feelings / Not for me", no offer for Lookers, rooms posted by the site's anonymous author. Branch `three-taps`, with `origin/main` merged in at Step 4 entry. Debug mode: off. Extended estimates: off.

Storage changes: none.

**Cycle estimate: 0.75** (Step 4 entry; Step 3 projection reaffirmed)

## Stage 1 - Room definitions and assignment

- Changes:
  - `resources/three_taps.txt`: the three questions with their answer labels and the twelve rooms (name, AI group, purpose, offer, starter posts, opening text), in `Key: value` blocks with schema `three-taps-v1`.
  - `src/ForumRewrite/Support/ThreeTapsRooms.php`: `shipped()`, `parse()`, `normalize()`, `assign()` and `alsoFits()`. Parsing rejects a missing schema, a missing or invalid room, reordered answers, and any AI × purpose cell without a room.
  - `tests/ThreeTapsRoomsTest.php`.
- Verification:
  - `./v3 test --smoke ThreeTapsRoomsTest`: 512 run, 512 passed. The new test maps all 245 answer sets and matches the Step 1 counts per room (28/28/28/14, 14/14/14/7, 28/28/28/14), checks the "into" + "not" rejection, neighbor rooms, and that only "Into it" rooms are marked for starter posts. Full suite not run.
- Notes:
  - Reuse: modeled on `Support/Tagsets.php` (shipped `Key: value` resource, parse-and-check); no site override record yet, since replacing the package is item 2.

## Stage 2 - Create the rooms

- Changes:
  - `FORUM_THREE_TAPS_ENABLED` in `FeatureFlagRegistry` (Experience group, site-mutable, off by default).
  - `src/ForumRewrite/Support/ThreeTapsRoomSeeder.php`: `existing()` finds each room's thread by its `room-<key>` tag in the read model (oldest wins), `missing()`, `seedMissing()` creates missing rooms through `LocalWriteService::createThread` as plain unsigned threads (subject = room name, body = its opening text), and `reconcile()` does this for a deployment when the flag is on.
  - `scripts/three_taps.php` with `./v3 three-taps rooms|seed`; listed in `v3` help and `scripts/README.md`.
  - `scripts/task_queue.php`: the per-minute cron worker calls `reconcile()` in its discovery phase, next to retraction discovery; a failure is logged as `three_taps_rooms_failed` with the CLI as the fix.
- Verification:
  - `ThreeTapsRoomSeederTest`: twelve rooms created once, a rerun creates nothing, the room thread carries its subject and only its room tag, and a deleted room is created again.
  - `./v3 test --smoke ThreeTapsRoomsTest ThreeTapsRoomSeederTest ScriptsIndexTest`: one failure, `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags`, from the new flag; its expected list now includes it and it passes. Full suite not run.
  - `./v3 three-taps --help` prints the usage.
- Notes:
  - Deviation from Step 3 wording, same outcome: Step 3 said "deploy runs it". Deploy only pulls code (`scripts/deploy.php`: "Pull only"), so the rooms are created by the cron worker within a minute of the flag being on, after any deploy. No SSH needed; `./v3 three-taps seed` remains for a site without the cron.
  - Reuse: `LocalWriteService::createThread` (anonymous thread path, write lock, commit, read-model sync); tag matching copies `ReadModel/TagPage.php`'s `json_each` test.
