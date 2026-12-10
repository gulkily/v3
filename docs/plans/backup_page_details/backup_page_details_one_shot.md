# Backup page: drop "(may be out of date)", say what each download holds — one-shot

Cycle: `v3/backup_page_details`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [repository content export](../repository_content_export_one_shot_summary.md), Backup entries in [ui_copy_audit_checklist.md](../ui_copy_audit_checklist.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/backup_page_details.md)

**Cycle estimate: 0.04 (intake; scored after reading the template, controller and archive README)**

Status: implemented and verified locally; PR open; next action: maintainer confirms, then merge and deploy.

## Original request

2026-12-10, in chat: "(may be out of date) should not be displayed on any pages. please remove it from the backup page: https://qdb.us/tools/backup/ also, the page can use a bit more details about what the backup contains, please one-shot with confirmation"

Feedback items: none match (searched `docs/feedback/items/` for backup, out of date).

## Authorization

One-shot carried to an open PR. "With confirmation": merge and deploy wait for the maintainer's yes. Excluded: download behavior, archive contents, the archive README, other Tools pages.

## Outcome and work type

Application change (template + page data). On `/instance/`, `/backup/` and `/tools/backup/`:

- The `(may be out of date)` note next to the SQLite index is gone. It appears nowhere else in templates (grep).
- Each download gets one short line saying what it holds: content archives (plain-text records: posts and replies, identities, public keys, labels, Fastmod scores, a README; current revision only), SQLite index (the site's index built from the content; not needed to restore), images (existing pairing note kept).
- The limit line keeps "Public content only; not a full site backup." and names what is left out: Git history, application code, private settings (matches `resources/repository-archive/README.md`).

This adds back a little of the description the Oct 25 "Backup page reduction" removed; the maintainer asked for it directly.

Storage changes: none.

## Approach and risks

- `InstancePageController::renderBackup()`: add an optional `note` to each download entry.
- `templates/pages/instance.php`: render the note in the existing `<span class="meta">` pattern the images row already uses; drop the SQLite special case.
- Risk: copy drifting from what the archive actually contains. Mitigation: wording taken from the archive README and `ImageBackup::build()`.
- Tests asserting `(may be out of date)` (`BackupPageTest`, `LocalAppSmokeTest::testBackupPagesDescribePortabilityScope`) flip to assert absence.

## Reuse decisions

Reuse the existing Downloads list and `.meta` span; no new component, CSS or route.

## Completion conditions

All three aliases render without `(may be out of date)`, with a note on each download, unique download links and the limits line; downloads unchanged.

## Concepts touched

None in the inventory.

## Verification and recovery plan

- `./v3 test --smoke BackupPageTest LocalAppSmokeTest::testBackupPagesDescribePortabilityScope`.
- Chromium render of `/tools/backup/` at 390px and 1280px in a couple of themes, checking for horizontal overflow, if the local app runs here.
- Full suite not run.

Starting revision and branch: see planning commit parent; branch `fix/backup-page-details`.

Planning commit: `b81d9b1` (on `0d5b5c8`).

*Claude Opus 5.5, 2026-12-10 UTC*

## Execution history

- 2026-12-10: Implemented as planned. Notes live on the download entries in `InstancePageController::renderBackup()`; the template renders any `note` in the existing `.meta` span, replacing the SQLite-only special case. Limits line gains one sentence naming what is excluded.
- 2026-12-10: Tests flipped to assert `(may be out of date)` is absent and the new notes and limits sentence are present.

## Outcome

Delivered as planned on all three aliases. Download behavior, archive contents and the archive README unchanged.

## Verification

- `./v3 test --smoke BackupPageTest LocalAppSmokeTest::testBackupPagesDescribePortabilityScope`: 509 of 509 (the three named tests confirmed in a separate run, 3 of 3).
- Chromium on the local app (`./v3 start`), `/tools/backup/`: Light, Dark, Word97, Midnight at 390px and 1280px. No horizontal overflow, no "may be out of date", three download notes. Inspected the Word97 phone screenshot.
- Full suite not run. Not checked on qdb.us until deployed.

## Final review

Diff holds the controller, template, two test files and this cycle's records. No new components, CSS, dependencies, navigation or storage.

Commit/merge/publication status: completion commit pending at time of writing; PR to follow; not merged or deployed (waits for maintainer confirmation).

## Study closeout

Retrospective scope assessment: 0.04 held. Maintainer comfortable-fit judgment: pending.

Attribution: Claude Opus 5.5, 2026-12-10 UTC.
