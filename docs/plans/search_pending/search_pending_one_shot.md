Cycle: `v3/search_pending`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled (small UI fix; no findings)
Effort study: `railspike-effort` / `v3/search_pending`; host ledger [search_pending.md](../effort_ledger/search_pending.md); standing P2 enrollment
**Cycle estimate: 0.05**
Status: implemented; PR open (merge and deploy need the maintainer)

## Original request

Feedback item [PF-20261111-B04](../../feedback/items/PF-20261111-B04.txt), the maintainer's #meta post (https://zenmemes.com/threads/thread-20261104224320-cf567ada): "bug: the search page does not show any response until results come back".

## Authorization and outcome

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-23): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Items ranked above it on `./v3 feedback list` were passed over for the reasons earlier runs recorded: PF-20261104-B08 corrects the maintainer's own cookie notice post (not a code change); PF-20261218-B01 (flaky nav_cached_copy check) has no known cause; PF-20261111-F10 needs a design choice about the Post button; PF-20261111-O03 changes agent guidance whose endorsement is unclear; PF-20261104-B03 is not reproduced; PF-20261123-B01's examples are gone; PF-20261104-B10 is not reproduced; PF-20261104-F08 (optional key-backup passphrase) is a feature needing design. This item has a plain cause (a native GET form gives no feedback until the next page arrives) and a fix that reuses an existing pattern. Claimed in https://zenmemes.com/threads/thread-20261223074835-3be930ef. Excluded: making search itself faster (production `/search?q=` answered in about 0.8 s on 2026-12-23, like other pages), merge, deploy.

Outcome and work type: UI bug fix. On `/search`, pressing Search (button or Enter) changes the button to "Searching…" with `aria-busy="true"` straight away, so a slow results page doesn't look like nothing happened. The form still submits natively; without JavaScript it works as before. Coming back with Back restores "Search". Storage changes: none.

## Reuse decisions

- Canonical form: `templates/pages/board_search.php` is unchanged; the native GET form stays the only search path (no fetch, no in-page results), so there's no new request to time out: a stalled page is the browser's own navigation, with its own error.
- Pending label: the existing button-text pattern ("Saving…" in `public/assets/compose_choose_name.js`, "Signing…" in `public/assets/pending_approvals.js`), not a new spinner or status line. The button stays enabled so a changed term can be sent again.
- Loading: a page script passed through the existing `$scriptPaths` argument of `RouteServices::renderPageTemplate` in `BoardPageController::search`, like `offline_missing.js` in `OfflineReaderController`. New file `public/assets/search_pending.js`, because no shared script handles GET-form submits; it is 20 lines and only touches `.board-search`.
- Back/forward cache: `pageshow` with `persisted` resets the label, the same hook `fast_navigation.js` uses to restore its active item.
- The QDB profile's own search (`templates/pages/qdb_search.php`) and the Users/Agents/Prompts filters (client-side, instant) are not affected.

## Completion and verification plan

`BoardSearchTest::testEmptyAndUnmatchedQueriesRenderTheFormAndEmptyState` asserts `/search` loads `search_pending.js` (fails without the controller change). `tests/browser/board_search.mjs` (every permitted zenmemes theme, 390 and 1280 px) submits with Enter while a later submit listener holds the navigation, and checks the "Searching…" label, `aria-busy`, no page overflow and that the label stays on one line, with a screenshot; then the real results load with a plain "Search" button, and Back after a search gives "Search" again. The no-script flow in the same script still submits natively. Run the smoke set plus `BoardSearchTest`. Full suite not run.

Concepts touched: none.

## Execution history

- 2026-12-23: implemented as planned. The first browser check held the results request with `page.route`, but Playwright's locator calls and screenshots wait for the held navigation and timed out, so the check holds the submit with a later listener instead.

## Verification

- `./v3 test BoardSearchTest`: 7 run, 7 passed; with the controller change reverted, the new assertion fails.
- `node tests/browser/board_search.mjs <shots> all` (Playwright's Chromium): 48 theme/width checks and the no-script flow passed. Screenshots of the pending state looked at in Word97 (390 px) and Gloss (1280 px): the label fits on one line; the wider label takes a few pixels from the search field while pending.
- `./v3 test --smoke BoardSearchTest`: 528 run, 528 passed.
- Not done: a check on a real slow connection or on an iPhone. Full suite not run.

## Outcome

Delivered as planned. PF-20261111-B04 is `blocked`/`locally-verified` until deployed.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-5*
