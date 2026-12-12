Cycle: `v3/atom_feeds`; Mode: one-shot; Record/index: [plans index](../README.md); epic: [feeds checklist](../rss_feeds_checklist.md) items 0–4, with 10 and 12 riding along.

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./atom_feeds_debug_log.md)

Effort study: `railspike-effort` / `v3/atom_feeds`; host ledger [atom_feeds.md](../effort_ledger/atom_feeds.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.35**

Storage changes: none. No read-model table, column or index changes; feeds are built from existing rows (`posts.author_label`, `posts.retracted_at`, `activity.action_key`).

Status: implemented and committed; next permitted action: push and PR, then maintainer review and deploy.

Original request (Ilya, by voice, 2026-12-12, while driving and posting a live drive log): "it sounds like we need to talk through RSS feeds and make like a checklist of enhancements", then "let's switch to Atom", "keep the old addresses working", feeds "include" agent posts, and "please do all the one shots until you get to one that isn't."

Authorization: the maintainer authorized executing the checklist's one-shot items in order, stopping at the first staged one (item 6, images). This cycle is the first: items 0–4 as one one-shot, as he accepted ("that sounds great") for the suggested first cycle, plus the two ride-along items 10 and 12. Excluded: merge and deploy (the maintainer merges), item 5 onward (their own one-shots), images and HTML content (staged).

Outcome and work type: application change. Every feed (board, thread, Activity, and QDB's board feed) is Atom 1.0 (RFC 4287) served as `application/atom+xml`. New address `?format=atom`; the old `?format=rss` addresses keep working and serve the same Atom feed. The thread page and the board link their feed, and every page with a feed announces it with `<link rel="alternate" type="application/atom+xml">`. A thread feed's entries are titled with the thread title (first post) or "author: first words" (replies), link to the post's place in the thread, and carry a stable ID and the author.

Approach and risks:
- Replace `src/ForumRewrite/Http/RssFeed.php` with `AtomFeed.php` (same role: string building, absolute links on `TemplateRenderer::absoluteOrigin()`). Entry IDs are tag URIs (`tag:<host>,2026-12-12:post/<post id>`, `activity/<action key>`), so they stay put if a link format changes later; the feed ID is its own absolute address. Feed-level `<author>` is the site's display name, so entries without one stay valid.
- One check for "is this a feed request" (`AtomFeed::requested($query)`: `format` is `atom` or `rss`) replaces the five `=== 'rss'` checks in `Application.php` and one in `QdbExperience.php`, so the old address and the new one can't drift apart.
- `RouteServices::sendXml()` becomes `sendFeed()` with the Atom content type; its only callers are the feeds.
- Visible links reuse the existing pattern and label: Activity's "RSS" nav link stays "RSS" (people know the word; the checklist decision records Atom as the format, not the label) and now points at `?format=atom`. The board gets the same link in its advanced controls row beside Tags; the thread page gets one small `meta` link after the posts, in the advanced layer. With autodiscovery, a feed reader given the thread's ordinary address finds the feed without the visible link.
- Autodiscovery: `renderLayout()` takes an optional feed link from page data (`feedLink`), and `layout.php` prints it next to the existing `llms.txt` alternate link. Server HTML stays static (the link is the same for every viewer).
- Retracted posts are left out of a thread feed (today they appear as empty items).
- Risk: tests pin RSS markup (`<rss`, `<item>` counts, `<link>…</link>`). Impact: false failures. Mitigation: update those assertions to the Atom form in the same commit; they test the same behavior.
- Risk: a feed reader treats the format change as new entries once. Impact: subscribers may see old posts again one time. Accepted; IDs are stable from now on.

Reuse decisions: `TemplateRenderer::absoluteOrigin()` (origin rule, from `rss_site_links`); the five feed builders keep their queries (`ThreadRepository::fetchThreads`, `fetchThreadPosts`, `ActivityService::fetchActivity`, QDB's `eligibleQuotes`); the excerpt rule copies `post_card.php`'s fold excerpt (whitespace collapsed, cut with an ellipsis); `nav-link` and `meta` classes and `LayerSetting::cls('advanced')` for the visible links; `layout.php`'s existing `<link rel="alternate">` spot for autodiscovery.

Completion conditions:
- Normal entry: open a thread, board or Activity page; the page head names an Atom feed; the thread page and board show an "RSS" link; a feed reader given `https://zenmemes.com/threads/<id>` or `…?format=rss` gets the Atom feed.
- End-to-end: `/threads/<id>?format=atom` returns `application/atom+xml`; entries titled "Thread title" and "author: first words…", linked to `/threads/<id>#post-<post id>`, with tag-URI IDs, authors and `updated` times; the board and Activity feeds parse as Atom too.
- Recovery: revert the commit; the old addresses keep working throughout.
- Deployment: none beyond a normal deploy; no schema change. Item 10 (PF-20261210-B04) is checked against zenmemes.com and closed.

Concepts touched: none in the inventory (no entry covers feeds). Proposed later: a "Feeds" concept entry once items 5–9 settle the format.

Verification and recovery plan: `./v3 test --smoke` plus every test that renders a feed (`LocalAppSmokeTest`, `StandardActivityPaginationTest`, `FeatureFlagChangePageTest`, `QuoteCardDisplayNumberTest`, `ThreadTitleWithdrawalAndConsumersTest`, `WriteApiSmokeTest`, `LocalDevelopmentImportTest`, `CalendarPageTest`); a new `AtomFeedTest` that parses each feed with `SimpleXML` and checks every entry has a title, link, ID and updated time (item 12); `php -l`; a local server render of the thread page and board in two themes to see the link placement; `git diff --check`; `./v3 feedback check`. Browser tests under `tests/browser/` that read the Activity RSS link are updated, not run (Playwright suite not run here). Full suite not run.

Starting revisions and branch: `feat/atom-feeds` from `plans/rss-feeds` `4ba36a0` (checklist), itself from `origin/main` `d89dda0`.

Planning commit: `37a9e32` (plan only, before any implementation).

Dated execution history:
- 2026-12-12: intake. Read `RssFeed.php`, its five callers, `RouteServices::sendXml()`, the feed checks in `Application.php` and `QdbExperience.php`, `layout.php`'s head, `TemplateRenderer::renderLayout()`, `thread.php`, `board.php`, `post_card.php` and the tests that render feeds, before the estimate.

- 2026-12-12: planning commit `37a9e32`; implemented as planned.
  - `AtomFeed` replaces `RssFeed` (deleted): `requested()`, `address()`, `feed()`, `entry()`, `excerpt()`. Feed `updated` is the newest entry's time (epoch when empty), feed author the site's app or display name.
  - Five `=== 'rss'` checks in `Application.php` and one in `QdbExperience.php` now call `AtomFeed::requested()`. `sendXml()` is `sendFeed()` in `Application` and `RouteServices`, with the Atom content type; `threadRss()` is `threadFeed()`.
  - Thread feed: retracted posts left out; first post titled by the thread; replies "author: first words" (`author_label`, `guest` when empty), linked to `/threads/<id>#post-<id>`, IDs `tag:<host>,2026-12-12:post/<id>`. Board entries `thread/<id>` with the thread's author; Activity entries `activity/<action key>`.
  - Visible links (all labelled "RSS", matching Activity's existing link): board controls row (`board.php`) and board toolbar (`board_toolbar.php`, list board only, not `/tags/`), and a `meta` line after the posts on the thread page, in the advanced layer. Activity's link and `paned_activity_reader.js` now point at `?format=atom`.
  - Autodiscovery: `renderLayout()` takes `feedPath` from page data; `layout.php` prints the Atom alternate link beside `llms.txt`'s. Set for the thread page, both board templates and Activity (not for access history or commits, which have no feed).
- 2026-12-12: discovery: the board's RSS link ignores the board's view and tag filters (the board feed is the whole board, as before). Not changed here; a filtered feed would be a new item.
- 2026-12-12: item 10 checked live: zenmemes.com's feeds already link to `https://zenmemes.com/...`; mitrapclub.com's still link to `http://localhost/...` (not yet deployed there). PF-20261210-B04 stays `blocked` with a dated note.

Study history:
- 2026-12-12 UTC, intake and execution entry, scope v1. Projected whole cycle 0.35, R1/P2, single exposed Claude rater; inspection preceded the score.
- 2026-12-12 UTC, closeout. Retrospective 0.35; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: every feed (board, thread, Activity, QDB board) is Atom 1.0 at `?format=atom`, and the old `?format=rss` addresses serve the same feed. Thread pages and the board link their feed and announce it to feed readers. Thread entries read "Hello world" / "guest: Reply body. Second line for context.", link to the post in the thread, and carry stable tag-URI IDs and authors. Limitations: entry content is still the raw post text (a `Post-Location:` line shows as text; images replaced by a note), items 5–7; feed readers that already follow a feed may show its entries again once because the IDs changed.

Verification:
- `./v3 test --smoke AtomFeedTest LocalAppSmokeTest StandardActivityPaginationTest FeatureFlagChangePageTest QuoteCardDisplayNumberTest ThreadTitleWithdrawalAndConsumersTest CalendarPageTest LocalDevelopmentImportTest`: 590 run, 590 passed. Before the test updates, the four tests that pinned RSS markup failed as expected (`LocalAppSmokeTest` ×2, `StandardActivityPaginationTest`, `LocalDevelopmentImportTest`), and passed after.
- `WriteApiSmokeTest`, the six methods that render feeds: 6 passed (one board-title assertion updated to `<title type="text">`).
- New `AtomFeedTest` (addresses, excerpt, escaping, tag-URI IDs) and `LocalAppSmokeTest::testFeedsAreValidAtomAndPagesAnnounceThem` (item 12): each of `/?format=atom`, `/threads/?format=rss`, a thread feed and Activity parses with SimpleXML as an Atom `feed`, and every entry has a title, link, ID and parseable `updated`, with unique IDs; the thread page, board and Activity carry the alternate link; `/tags/` doesn't.
- Local server (`./v3 start`, fixture data): `?format=rss` and `?format=atom` both return `200 application/atom+xml`; the thread page head carries the alternate link. Screenshots of the thread page and board at 1280px and 390px: the thread's "RSS" sits under the last post above the reply box; the board's sits after Newest ▾ (wraps to a second row at 390px). Only the default (plain) look was captured; setting another theme in the screenshot script didn't take, so other themes are unverified.
- Browser tests under `tests/browser/` that read the Activity link or the feed body were updated (`account_key_approval`, `forte_activity_parity`, `standard_activity_pagination`), `node --check` only; the Playwright suite was not run.
- `php -l` on every touched PHP file, `git diff --check`, `./v3 feedback check`. Full suite not run.
- Not verified: a real feed reader against a deployed site.

Final review: diff limited to the feed builder, its callers and routes, the layout head, three templates and one partial, one script, tests, this record, the index, ledger, debug log, checklist and PF-20261210-B04. No dependency, schema or deployment change.

Commit/merge/publication status: planning commit `37a9e32`; completion commit pending at the time of writing (see the PR); pushed with the PR; not merged or deployed.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
