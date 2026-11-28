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
