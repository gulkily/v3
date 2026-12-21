# Phone tab removal: fixed phone tabs from the nav file

Cycle: `v3/phone_tab_removal`; Mode: one-shot with approval; Record/index: this file, [plans index](../README.md). Pre-cycle of [personal_nav](../personal_nav/personal_nav_step2_feature_description.md) (stable UI idea).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./phone_tab_removal_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/phone_tab_removal.md)

Extended estimates: disabled

**Cycle estimate: 0.40 (intake, written after reading `navigationItems()`, `navSlotCount()`, `nav_slots.js` and the files that refer to them)**

Status: implemented and verified locally; PR open; next permitted action: maintainer review. One pre-existing browser failure found and left for a separate cycle (see Discoveries).

Storage changes: none (one browser local-storage key, `forum_nav_slots`, stops being read and is cleared).

## Original request

2026-12-20, during personal_nav Step 1 review: "I think the phone tabs can be deprecated, period." Then: "Phone tab removal can be a pre-cycle. Period." Asked what a phone should show once earned tabs are gone (A: a fixed short bar from the first bar items in `nav.txt`, plus New post and More; B: the whole bar scrolling sideways; C: the whole bar wrapping), the maintainer answered: "agree with a".

Feedback items: none match (searched `docs/feedback/items/` for phone tab, nav slot, earned tab).

## Authorization

One-shot with approval: this record is the plan, and implementation, the PR and closeout wait for an explicit go. Excluded: personal nav copies (personal_nav), renaming, desktop bar changes, the forum, qdb and members-only navs, icons beyond what removing slot rules needs.

## Outcome and work type

Application change. On phones, the tab bar becomes fixed: **the first three bar destinations in `resources/nav.txt` that the server shows for the site**, then New post, then More. On zenmemes.com today that's Board, Recent and Calendar. Nothing is earned by use, and nothing moves on its own. Every other destination stays in More, as today. Desktop is unchanged.

- The size stays today's: five places with New post and More. A site that can't post (no New post) shows the same three destinations plus More.
- Destinations shown or hidden only in the browser (Messages, Unread, which depend on the remembered key or approval) are skipped when picking the three, so a tab never appears or disappears after paint.
- Removed: `nav_slots.js`, the head script's `forum_nav_slots` read, the `html[data-nav-slots~=…]` rules in `site.css`, the Preferences "Phone tabs" row and its Reset. The old key is cleared once so it doesn't linger.
- Changing which tabs a phone shows is then an edit to `nav.txt` order, checked by `NavDefinitionTest`, like any other nav change.

## Approach and risks

- Keep the server deciding: `navigationItems()` marks the three phone tabs (today it marks everything `phone: more`), and CSS shows them. Server HTML stays the same for every viewer, no script is needed, and the page looks final on first paint. `navSlotCount()` / `navSlotDefaults()` fold into that one rule.
- Risk: **the Messages unread count** shows on the Messages phone tab once earned (`private_message_unread_ui.mjs`). Without that tab, the count shows on the More/You trigger, which already mirrors it (`data-private-message-unread-mirror`). Check this in the browser test and update the test.
- Risk: **themes styling `data-nav-slots`** (27 rules in `site.css`, none in theme files). Replace them with one rule keyed by the server's mark. Take screenshots at 390 px in Gloss, Ochre, Bubblegum, Word97 and Underground (mitrapclub).
- Risk: **sites where the third item is gated** (no events: Calendar is off). The rule takes the next shown bar item. *Correction at implementation:* mitrapclub uses the `forum` navigation slot, which has no phone tabs, so only zenmemes and plain are affected.

## Reuse decisions

`NavDefinition` order (unchanged); `navigationItems()` placement marking (extended); `app_header.php` bar/More markup (unchanged structure); `PreferencesPageTest`, `AppNavigationPlacementTest`, `nav_shot.mjs` (updated rather than new tests). `tests/browser/nav_slots.mjs` is removed along with the feature it tests.

## Completion conditions

On a 390 px phone, zenmemes shows Board, Recent, Calendar, New post and More on the first paint, after reload, signed out and as an approved member, whatever the browser's past use. Desktop nav HTML is identical before and after. Preferences has no Phone tabs row. The Messages unread count is still visible on a phone. Release: PR with the checkout snippet.

Concepts touched: [navigation slots](../../concepts/navigation_slots.md) is retired (marked superseded, pointing at the nav file and personal_nav). Proposed inventory change: rename the entry to "phone tabs" with the fixed rule, or retire it. Decide at closeout.

## Verification and recovery plan

`./v3 test --smoke AppNavigationPlacementTest NavDefinitionTest PreferencesPageTest NavIconSetsTest PlatformDocsPageTest`; browser: `viewer_nav_prepaint.mjs`, `private_message_unread_ui.mjs`, `preferences.mjs`, `recent.mjs`; desktop nav HTML before/after dump; phone screenshots as above. Full suite not run. Recovery: revert the PR (no storage or data change; the cleared local key only held earned-tab counts).

Starting revision and branch: `origin/main` `f7421e1`; branch `fix/phone-tab-removal`.

Planning commit: `ba8516f`.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*

## Dated execution history

- 2026-12-20: plan written; planning commit `ba8516f`.
- 2026-12-20: approved ("approved phone_tab_removal").

- 2026-12-20: implemented; completion commit `0a728ac`; PR #715 opened.

## Changes

- `TemplateRenderer::navigationItems()`: after ordering by `nav.txt`, marks the first `PHONE_TAB_COUNT` (3) bar destinations without `member_only`/`key_only` as `phone: tab`; other bar destinations `phone: more`; menu items get no phone mark. `navSlotCount()`, `navSlotDefaults()`, `PHONE_DEFAULT_SECTIONS` and the layout's slot variables and script path removed.
- `templates/layout.php`: no `data-nav-slots` on `<html>`, no slot head script, no `nav_slots.js`; one line clears the old `forum_nav_slots` key (remove after 2027-03).
- `public/assets/site.css`: the 13 per-section `html[data-nav-slots~=…]` tab rules become one `.nav-link[data-phone="tab"]` rule; the 13 "page holds a slot" More-tab rules are gone (a tab page is no longer listed in More, so `data-current` is never set for it).
- Removed `public/assets/nav_slots.js` and `tests/browser/nav_slots.mjs`; the `forum:nav-refreshed` event (only nav_slots.js listened) is no longer sent from `feature_flags.js`.
- Preferences: Phone tabs row, its Reset and its Reset-all key removed (`preferences.php`, `preferences.js`).
- `app_header.php`, `nav.php`: unchanged; More already lists only `phone: more` destinations, so tab destinations aren't repeated there.
- Concept [navigation slots](../../concepts/navigation_slots.md) rewritten for fixed tabs (kept the name so existing links hold).
- Tests: `AppNavigationPlacementTest` (new `testPhoneTabsAreTheFirstThreeBarDestinationsTheServerAlwaysShows`, others updated), `PreferencesPageTest`, `PlatformDocsPageTest` comment; browser `viewer_nav_prepaint.mjs` (stale slot state ignored and cleared, Messages never a tab, no change after paint), `private_message_unread_ui.mjs` (More tab carries the unread count), `preferences.mjs`, `recent.mjs` (no-JS phone: Recent is a tab, not in More), `tests/Support/nav_shot.mjs` (`slots=` option removed).

## Verification

- Passed: `./v3 test --smoke AppNavigationPlacementTest NavDefinitionTest PreferencesPageTest NavIconSetsTest PlatformDocsPageTest` (552 run, 552 passed).
- Passed: `tests/browser/viewer_nav_prepaint.mjs` (100 page states, 5 themes, 390/1280, keyboard, sign-in/out).
- Passed: `tests/browser/recent.mjs` (23 themes x 2 widths, no-JS paging).
- Passed: `tests/browser/preferences.mjs`, after fixing a pre-existing failure (below).
- Passed: the unread-count check in `tests/browser/private_message_list_browser.mjs` (`checkUnreadIndicators`, two runs); the run then fails later in `checkUnavailable`, which also fails on `main` (below).
- Passed: phone screenshots at 390 px (`nav_shot.mjs`) in Gloss, Ochre, Bubblegum, Word97, Underground: Board, Recent, Calendar, New post, More, five even tabs; on About the More tab reads About. Desktop 1280 px Gloss screenshot is pixel-identical to `main`.
- Passed: `git diff --check`.
- Not run: full suite (the maintainer runs it periodically). Not checked on a real iPhone; the maintainer's prod check is the release condition.

## Discoveries

- **Fixed here (pre-existing):** `tests/browser/preferences.mjs` failed on `main` because the page now records `<namespace>-tap-times` (instant_taps diagnostics shown on /offline/), which Reset all correctly keeps, like the usage log. The test now ignores `*-tap-times` keys in its survivors check.
- **Left for a separate cycle (pre-existing, outside this scope):** `private_message_list_browser.mjs` fails on `main` in `checkUnavailable` (2–4 "Couldn't decrypt" groups instead of 1). Cause found: with 20 undecryptable messages, each foreground read asks history sync for keys; this browser's own pacing (14 requests per 10 s, `private_message_history_sync.js`) refuses some, `findCandidate` retries once, and the second refusal becomes `load-failed` ("History synchronization could not be loaded"), which splits the group. A real user with many unreadable messages sees the same split. Tried: let a pacing-only refusal wait for room (up to 60 s) instead of failing. That fixed the grouping, but later checks in the same file (`checkUnavailable` layout at line 58, `checkUnavailableRecovery` line 182) then failed, so the change was taken back out of this PR. Needs its own cycle.

## Outcome

Phone tabs are fixed: the first three bar destinations in `resources/nav.txt` the server always shows, then New post and More, the same for every viewer from first paint. Desktop is unchanged. Recovery: revert the PR.
