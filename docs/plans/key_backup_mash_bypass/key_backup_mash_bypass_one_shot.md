# Key backup: mash to skip the passphrase — one-shot

Cycle: `v3/key_backup_mash_bypass`; Mode: one-shot; Record/index: this file, [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/key_backup_mash_bypass.md)

**Cycle estimate: 0.05 (intake; scored after reading `key_backup.js` and `key_backup_ui.js`, so not fully prospective)**

Status: plan written; next action: planning commit, then implementation.

## Original request

2026-12-09, in chat: "feature request: when i'm testing, i want to be able to save a key without a passphrase just to test. i want to be able to mash the "download copy" and "use this key" buttons like 10 times to bypass the "Enter a backup passphrase." message"

Feedback items: none match (searched `docs/feedback/items/` for passphrase and mash).

## Authorization

The maintainer asked for the feature directly. Excluded: any change to backups made with a passphrase, the backup file format, other key flows (keychain, private key paste), merge and deployment.

## Outcome and work type

Application change (client script only). On the Account → Key page's backup dialog, pressing "Download copy" or "Use this key" 10 times in quick succession (each press within 1.5 s of the previous one) with the passphrase empty lets that press go through with an empty passphrase. The download saves a backup encrypted with the empty passphrase; "Use this key" reads one. One press, or slow presses, still show "Enter a backup passphrase." The count resets after a bypass, so every passphrase-less copy needs its own mash.

## Approach and risks

- `ForumKeyBackup.createBackup` and `readBackup` take an optional `{ allowEmptyPassphrase }`; without it they reject an empty or blank passphrase as today. Only `key_backup_ui.js` passes it, and only after the mash.
- OpenPGP.js (both bundled builds, `openpgp.min.js` and `openpgp.v5.11.3.min.js`) encrypts and decrypts with `passwords: ['']`; checked with a scratch script before planning.
- Risk: someone saves an unprotected copy by accident. Ten rapid presses on an empty field is deliberate; the status line says the copy has no passphrase. Storage changes: none.
- Presses ignored while the dialog is busy don't count; an empty-passphrase failure clears busy within a tick, so mashing still counts.

## Reuse decisions

Reuse the existing `password()` check, `run()` busy guard and status line in `key_backup_ui.js`. No new component, no markup change, no new copy beyond one status sentence.

## Completion conditions

From the backup dialog: 10 rapid empty presses on Download copy download a working backup; 10 rapid empty presses on Use this key with that file restore it; fewer presses still show the error. `tests/browser/key_backup.cjs` covers the library option in both OpenPGP builds.

## Concepts touched

[Browser keychain](../../concepts/browser_keychain.md): used unchanged.

## Verification and recovery plan

- `node tests/browser/key_backup.cjs` and `node tests/browser/key_backup.cjs openpgp.v5.11.3.min.js` with new empty-passphrase cases.
- `./v3 test --smoke AccountKeyPageHooksTest` plus whatever runs the backup browser test.
- Browser check of the dialog with Playwright on a local instance if one starts here; otherwise reported unverified in a live browser.
- Full suite not run.

Starting revision and branch: `0d5b5c828` on `main`; branch `feat/key-backup-mash-no-passphrase`.

Planning commit: pending.
