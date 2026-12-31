# Forte Users: show the key history link once

Cycle: v3/forte_user_key_link
Debug mode: enabled by the checkout marker
Effort study: railspike-effort, R1, P2. [Ledger](../effort_ledger/forte_user_key_link.md)
Extended estimates: enabled (no separate stages or options in this cycle)
**Cycle estimate at intake: 0.02** (single exposed Claude rater; the detail pane template and `paned_users_reader.js` were read before this estimate).
Storage changes: none

## Request and authorization

On 2026-12-31 the maintainer sent two screenshots of `/forte/users/` and asked for improvements. Two of the reported defects: "Account key history" shows twice at the bottom of the user preview, and those links sit against the pane edge with no padding. He replied "please do the bugs as 4 one-shots". This record covers those two defects, because one cause produces both. No matching item surfaced in `docs/feedback/items/`.

## Cause

`templates/partials/paned_user_detail_pane.php` ends with a `<p>` holding the link, outside the `<article>`. `renderDetail()` in `public/assets/paned_users_reader.js` replaces only the article (`article.outerHTML = html`), so each render leaves the previous paragraph behind and adds another. Being outside `.body`, the paragraph also gets no padding.

## Outcome

Selecting any number of users in turn shows one "Account key history" link, inside the padded body, under "View full profile".

## Reuse

Move the existing link into the article's `.body`; reuse the existing `paned-standalone-back` paragraph that holds "View full profile". No new markup classes, CSS or script. `renderDetail()` stays as it is: with the fragment being one element again, replacing the article is correct.

## Out of scope

Thread order and list length in the same pane (separate one-shots). Toolbar, filters and keyboard changes.

## Risks and verification

- Risk: another consumer of the fragment expects the trailing paragraph. Check: the fragment is rendered only by `ForteContentAndUserDetailApiController::userDetail()`.
- `UserAccessTest`: the detail fragment for an approved user holds the link exactly once and ends with `</article>`.
- `./v3 test --smoke UserAccessTest`. Full suite not run.
- Browser check of `/forte/users/` if a local runtime is available.

Concepts touched: Forte users view (user detail pane). No inventory change proposed.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

Planning commit: 4258970eba4b2a201024c4fac21dafeb7778b4c1

## Verification and outcome (2026-12-31)

- Changed: the link moved inside the article body in `templates/partials/paned_user_detail_pane.php`; one assertion block added to `UserAccessTest::testToolsAccountHistoryAndForteDefaults`.
- Passed: `./v3 test --smoke UserAccessTest`, 541 run, 541 passed. The full suite was not run.
- Passed: the fragment has one renderer (`ForteContentAndUserDetailApiController::userDetail()`); the pending-user fragment never had the link.
- Pending: no browser check was made in this workspace. The reported condition (select several users in turn at `/forte/users/`) needs a look on zenmemes.com after deploy.
- Execution entry estimate reaffirmed at 0.02. Closeout retrospective: **0.02**. No scope changes. Maintainer judgment pending.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*
