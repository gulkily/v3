# Full suite baseline, 2026-12-02

Ilya asked on 2026-12-02 for a fresh clone, a run of every test, and one Railspike one-shot with one commit per broken test. This page records that run and links each fix. It is a run log, not a cycle record.

## Run

- Revision: `ac0b76e7c` (`main`, after PR #513). Branch for fixes: `fix/full_suite_baseline`.
- Environment: a fresh cloud sandbox, Ubuntu 26.04, PHP 8.5.4 (distribution packages, with pdo_sqlite, mbstring, intl, curl, zip, gd), Git 2.53.0, Node 20. No private settings file, so `FORUM_SITE_ID` falls back to `plain`.
- Command: `./v3 fulltest` (406 units, 2 workers, 1252 s). 33 tests failed.
- The 33 were rerun after installing the zip and GD extensions, then again with the real Git binary and without the sandbox's `GIT_AUTHOR_*`/`GIT_COMMITTER_*` variables. 20 still failed; those are fixed below.

## Fixed: the test or the code was wrong

| Cycle | Tests | Cause |
| --- | --- | --- |
| [calendar_test_month_query](calendar_test_month_query/calendar_test_month_query_one_shot.md) | 6 in `CalendarPageTest` | The test helper put `month` in `$_GET`; the app reads the request URI. Passed only while November 2026 was the current month. |
| [calendar_test_zenmemes_zone](calendar_test_zenmemes_zone/calendar_test_zenmemes_zone_one_shot.md) | 2 in `CalendarPageTest` | ZenMemes time zone tests ran under the new `plain` default, which has no calendar time zone. |
| [guestbook_test_site_profile](guestbook_test_site_profile/guestbook_test_site_profile_one_shot.md) | `GuestbookPageTest::testBookThreadAndAboutLinkToEachOther` | Same default change: plain's short About page has no guestbook link. |
| [image_validator_php85](image_validator_php85/image_validator_php85_one_shot.md) | `ImageUploadValidatorTest`, `QuillClientTest`, `WriteApiSmokeTest` (one each) | `imagedestroy()` is deprecated in PHP 8.5; the validator's error handler turned the notice into "Image is damaged". |
| [legacy_timestamp_utc_z](legacy_timestamp_utc_z/legacy_timestamp_utc_z_one_shot.md) | 3 in `LegacyTimestampImportTest` | Git 2.53 prints `%aI` in UTC as `...Z`; recovery accepted only `+00:00` offsets. |
| [retraction_script_test_harness](retraction_script_test_harness/retraction_script_test_harness_one_shot.md) | `PostRetractionScriptTest::testRetractButtonConfirmsSubmitsAndReportsEachOutcome` | The DOM stub lacked `querySelectorAll` and fired only the first click handler, which is now the outside-click menu closer. |
| [busy_page_test_backoff](busy_page_test_backoff/busy_page_test_backoff_one_shot.md) | 2 in `ReadModelBusyPageTest` | Wait pages moved to backoff reloads with `Retry-After: 30` on 2026-11-11; the test still expected 10. |
| [retraction_sweep_test_git](retraction_sweep_test_git/retraction_sweep_test_git_one_shot.md) | `RetractionSweepTest::testCronCommandDiscoversAndExecutesMissedRetractionCleanup` | The worker skips discovery without `.git` since 2026-11-17; the fixture had none. |
| [retire_test_file_registration](retire_test_file_registration/retire_test_file_registration_one_shot.md) | `TestFileRegistrationTest::testEveryTestFileIsListedInTheRunner` | Since 2026-11-22 unlisted test files run automatically, so the guard that every file be listed contradicts the documented rule. |

## Not fixed: caused by the sandbox

| Tests | Cause | Evidence |
| --- | --- | --- |
| `WriteApiSmokeTest` ×5 (retraction, archive round trip, quote/reply notices, likes), `BoardListTest` ×3, `BoundedProcessTest` ×1 | The PHP zip and GD extensions were missing for the first run (`ZipArchive` not found, GD unavailable); the rest failed only under full-suite load. | All passed on the rerun after installing the extensions. |
| `AppUpdateTest::testInspectListsIncomingCommitsAndSizeAfterACheck`, `DeployPageTest::testPageListsIncomingCommitsWithSourceLinks` | The sandbox exports `GIT_AUTHOR_NAME` and related variables, which override the test's `-c user.name=Test`. | Pass with those variables unset. A developer who exports them would see the same failure; `tests/run.php` could clear them next to `GIT_CONFIG_GLOBAL` if wanted. |
| `ArchiveExportTest::testCleanupProtectsReadersAndRecoversAbandonedBuildsAndCapacity` | The sandbox's `git` is a wrapper that leaves a background process holding inherited file descriptors for about a second, so the cached archive's lock looks held. | Passes with the real Git binary first on `PATH`. |
| `CheckoutsCommandTest::testRealGitOperatorAcceptance` | Same Git wrapper. | Passes with the real Git binary. |

The full suite was not rerun after the fixes; each cycle lists the tests it ran.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
