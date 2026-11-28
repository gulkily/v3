> **Feature plan:** [Step 1](./browser_keychain_step1_solution_assessment.md) · [Step 2](./browser_keychain_step2_feature_description.md) · [Step 3](./browser_keychain_step3_development_plan.md) · [Step 4](./browser_keychain_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/browser_keychain`; [cycle ledger](../effort_ledger/browser_keychain.md). Standing P2 enrollment; parent `v3/local_pull_simple`.

Extended estimates: enabled

**Cycle estimate: 0.80**

Branch `feature/browser-keychain` from `origin/main` at `1d98d94b`. Planning commit `5390712`. Feedback: [PF-20261104-F19](../../feedback/items/PF-20261104-F19.txt).

Step 4 entry projection (2026-11-28T19:05Z, Claude, single exposed rater): **0.80**, reaffirmed from Step 3. Stage estimates below are copied from Step 3, not new ratings.

## Stage 1 - Every active key joins the keychain

**Original estimate: 0.12**

- Changes:
  - `public/assets/browser_signing.js`: `forum_pki_keychain` with `keychainEntries`, `writeKeychain` (checks the write reads back), `addToKeychain`, `keepActiveKeyBeforeReplacing`, `rememberActiveKey` and `keychainSummary`.
  - The three places that write the active key now keep the current key before replacing it and add the new one after: `generateBrowserKey`, `saveImportedBrowserIdentity` and `restoreClearedKeypairBackup`. Key bootstrap and Connect reach these through `window.__forumBrowserIdentity`.
  - A key that was active before the keychain existed joins it when `browser_signing.js` loads.
  - A failed `importAccountPrivateKey` puts the keychain back as it was.
  - `window.__forumBrowserIdentity.keychain()` lists entries without private keys.
- Verification:
  - Passed: `node tests/browser/browser_keychain.mjs` (new). It covers the on-load add, replacement keeping the old key, and no duplicates.
  - Passed: `./v3 test --smoke AccountKeyPageHooksTest` (504 passed).
  - Passed: `node tests/browser/key_backup_ui.mjs`, `key_handoff.mjs`, `key_bootstrap.mjs`. `key_backup_ui.mjs` first failed only because this workspace had no Playwright Firefox. Installing it with `npx playwright-core install firefox` fixed that; it was not a test defect.
  - Not run: the full suite.
- Notes:
  - Deviation from the plan, same scope: if the current key can't be saved before a replacement, the change is refused with a short message and Details. The plan said the change would still happen. Refusing keeps "nothing is lost" true.
  - The keychain is JSON in `localStorage`, like compose drafts.
- Estimate details: original scope as planned; uncertainty low; no revision.

**Retrospective stage work: 0.12**

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*

## Stage 2 - Retire `forum_pki_previous_*`

**Original estimate: 0.08**

- Changes:
  - `public/assets/browser_signing.js`: `migratePreviousKey()` runs on load. It moves a `forum_pki_previous_*` key into the keychain, and deletes the slot only once the keychain holds that exact private key.
  - `public/assets/local_message_pull.js`: `setAsideCurrentKey` becomes `replacesCurrentKey`. It no longer writes the slot, because `saveImportedBrowserIdentity` now keeps the old key. The final status says the old key "is still in this browser; switch back on Account."
  - `docs/concepts/local_development_import.md`: names the keychain instead of the slot. The link to `browser_keychain.md` resolves once Stage 6 adds that entry.
  - `tests/browser/key_handoff.mjs`: case 7 checks the old and new keys in the keychain and no slot.
- Verification:
  - Passed: `node tests/browser/browser_keychain.mjs`, now with the migration case.
  - Passed: `node tests/browser/key_handoff.mjs`.
  - Unverified: the new status note. Case 7 stops before Connect's whole pass ends, so the final status never shows; the old test didn't check it either. Stage 6 checks it with the full replay or reports it unverified.
- Notes:
  - Stage 1's commit carries a `Feedback: PF-20261104-F19` trailer, but the item file wasn't updated in that commit as `AGENTS.md` asks. Stages 2–5 leave the trailer off. Stage 6 carries it and updates the item.
- Estimate details: original scope as planned; uncertainty low; no revision.

**Retrospective stage work: 0.08**

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*

## Stage 3 - Restore a different key

**Original estimate: 0.10**

- Changes:
  - `importAccountPrivateKey` no longer refuses a backup of a different key, and no longer refuses when the session names another key. It still refuses a backup whose key doesn't match its own fingerprint, with a plainer message.
  - When the new key differs from the active key or the session's key, it calls `clearAuthenticatedIdentity` before saving. It then signs in with `PrivateSiteAuth.authenticateInPlace({ force: true })`, so the member stays on Account. A failure restores the old key and keychain, then signs the old key back in, best effort.
  - The clipboard restore and Connect take the same path. Key bootstrap only installs a key into a browser that has none, so it never switches.
  - `docs/reference/key_backups.md`: the "separate browser profile" sentence now describes the switch.
- Verification:
  - Passed: `node tests/browser/key_backup_ui.mjs` on a public site and with `MEMBERS_ONLY=true`. New cases: a different backup whose publish fails leaves alice active with no new keychain entry; a successful one makes the other key active, keeps alice in the keychain, and `/api/auth_status` no longer names alice.
  - Passed: `browser_keychain.mjs`, `key_handoff.mjs`, `key_bootstrap.mjs`.
- Notes:
  - Found while testing, same scope: a new session made the default `authenticate()` reload the page. A switch now signs in in place, so the Account status stays visible.
- Estimate details: original scope as planned; uncertainty medium, as planned; no revision.

**Retrospective stage work: 0.12**

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*

## Stage 4 - Keychain list and Use this key

**Original estimate: 0.15**

- Changes:
  - `templates/pages/account_key.php`: a `data-role="keychain"` `account-group` holds a `<template>` row: name, short fingerprint, "In use" or **Use this key**. `syncKeychain` in the page script draws it from `forum_pki_keychain` before paint, hidden with fewer than two keys. It redraws on `storage` and `forum:identity-changed`, which `syncSimpleUI` already listens for.
  - `public/assets/browser_signing.js`: `useKeychainKey(root, fingerprint)` runs `importAccountPrivateKey` with the entry's key and fingerprint, so a switch takes the Stage 3 path. A delegated click handler on Account shows "Switching keys…", then "Now using <name>’s key." or the error with Details.
  - `tests/AccountKeyPageHooksTest.php`: three new hooks.
- Verification:
  - Passed: `node tests/browser/browser_keychain.mjs`. It checks the rows and active mark, then a switch from bob to alice. The server session is read from Account's HTML (`data-authenticated-identity-id`), and a second open tab marks alice without a reload.
  - Passed: `./v3 test AccountKeyPageHooksTest` (7 passed).
  - Passed: `node tests/browser/key_backup_ui.mjs`. Its Stage 3 session check was wrong, because `/api/auth_status` only says `status=authenticated`. It now reads Account's HTML and names the restored key.
  - Passed by eye: the rows in Word97, Gloss and Ochre (`SCREENSHOTS=<dir> node tests/browser/browser_keychain.mjs`).
  - Inapplicable: navigation icons, since there is no new navigation destination.
- Notes:
  - Only the Account page draws the keychain. The header label follows the switch through its existing listeners; the test checks it when the toolbar is present.
- Estimate details: original scope as planned; uncertainty medium; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*
