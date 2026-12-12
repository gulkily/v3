Cycle: `v3/removed_key_notice`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

**Cycle estimate: 0.05**

Storage changes: none (one optional field, `activeAfter`, added to the browser's own `forum_pki_removed` localStorage record; no server or read-model change)

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261211-B02](../../feedback/items/PF-20261211-B02.txt). The maintainer: "Whenever I remove a key, that message appears on the account page, which is correct, but then once I go to another page and I write something and it creates an account in the background for me, that message should no longer appear on the account page, but it still does. Can you please log an issue and then take it to a PR?"

Authorization: the maintainer asked for the issue to be logged and taken to a PR (2026-12-11). Scope: when Account shows the removal message and Undo after a reload; the browser keychain test. Excluded: the Undo window length, how keys are made or removed, merge, deploy.

Outcome and work type: application change (browser script). A removal stays news only while the key in use is the one that was in use right after it. Once a different key is in use (made in the background by a first post, imported, or switched to), Account no longer shows "Removed this key from this browser." or its Undo.

Approach and risks:
- `saveClearedKeypairBackup` also records `activeAfter`: the fingerprint in use once the removal is done (empty when the key in use was removed). A new `pendingRemovalNotice()` returns the record only while the key in use still matches; the reload message and `renderUndoState` use it. Undo itself (`restoreClearedKeypairBackup`) keeps reading the record directly.
- Records written before this change have no `activeAfter`; for those, a removal of the key in use counts `""` as the expected value, which covers the reported case.
- Considered: deleting the record when a new key is made. Rejected: it changes every key-making path and drops the record early; hiding it is enough and the record still expires on its own after five minutes.
- Considered: keeping Undo visible without the message. Rejected: the page already avoids showing Undo alone.
- Risk: after a background key appears, the removed key can no longer be brought back with Undo on Account. It was going to expire within five minutes anyway; Restore from a saved copy still works.

Reuse decisions: existing `loadClearedKeypairBackup`, `keychainFingerprint`, `storageKeys`; existing `tests/browser/browser_keychain.mjs` Stage 5 flow.

Completion conditions: remove the key in use, reload Account: message and Undo show (unchanged). Put a different key in use, reload Account: neither shows. Removing a non-active key and reloading still shows "Removed bob key from this browser." with Undo.

Verification and recovery plan: `node tests/browser/browser_keychain.mjs`, `./v3 test --smoke AccountKeyPageHooksTest BrowserSigningNormalizationTest`, `node --check`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/removed-key-notice` from `origin/main` `31ddb54`.

Dated execution history:
- 2026-12-11: intake; item filed; record written and committed before implementation (9e5580d).
- 2026-12-11: implemented as planned in `public/assets/browser_signing.js`: `activeAfter` in the Undo record, `pendingRemovalNotice()`, used by the reload message and `renderUndoState`. New block at the end of `tests/browser/browser_keychain.mjs`: remove the key in use, reload (message and Undo show), put a new key in use, reload (neither shows), take it away, reload (Undo is back).

Outcome: after a new key takes the removed key's place, Account no longer says "Removed this key from this browser." or offers Undo. Removing a key that isn't in use, and the five-minute expiry, behave as before.

Verification:
- `node tests/browser/browser_keychain.mjs` with the new block: failed before the fix (removal message still shown after the new key, count 1), passes after it, along with the existing Stage 5 and Step 2 flows.
- `./v3 test --smoke AccountKeyPageHooksTest BrowserSigningNormalizationTest`: 623 run, 623 passed.
- `node --check public/assets/browser_signing.js`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: the real background key path on a phone; the test puts the new key in place the way that path leaves localStorage. Full suite not run.

Commit/merge/publication status: planning commit 9e5580d; completion commit and PR follow; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-11.*
