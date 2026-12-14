Cycle: `v3/feed_links_markup_only`; Mode: one-shot; Record/index: [plans index](../README.md); epic: [feeds checklist](../rss_feeds_checklist.md) (reverses the visible half of items 1 and 8).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./feed_links_markup_only_debug_log.md)

Storage changes: none.

Status: implemented and committed; next permitted action: PR, then maintainer review and deploy.

Original request (Ilya, 2026-12-14): "we recently added rss buttons all over the ui, can you please remove them? rss should just be disclosed in the markup"

Authorization: the request names the change and its scope; one-shot because there's no approach to choose. Excluded: the feeds themselves, their addresses, and the head autodiscovery link, which stay.

Outcome: no visible "RSS" link anywhere (board controls row, board toolbar, thread page, person page, classic Activity nav, Forte Activity status bar). Every page that has a feed still announces it with `<link rel="alternate" type="application/atom+xml">` in the head.

Approach and risks:
- Delete the five template links and the classic Activity "RSS" view option (and the template's skip for it).
- Forte Activity switches views in the client (`paned_activity_reader.js` `selectFilter`, with `history.pushState`). It used to retarget the visible link; it now retargets the head's alternate link instead (remove it for Access history and Commits, which have no feed), so the head stays right after a client-side switch. Reuses the same rule and address.
- Drop the now-unused `.paned-statusbar-link` CSS and `board_toolbar.php`'s `$feedPath` parameter.
- Risk: tests pin the visible links. Update them to check the head link is still there and no visible link is.

Completion conditions: thread, board, person and Activity pages have the head alternate link and no "RSS" text link; Forte Activity's head link follows a client-side view switch.

Verification plan: `./v3 test --smoke` plus `LocalAppSmokeTest`, `WriteApiSmokeTest` (security Activity method), `StandardActivityPaginationTest`; `php -l`; `node --check` on changed JS/browser tests (Playwright suite not run); `git diff --check`. Full suite not run.

Dated execution history:
- 2026-12-14: planning commit `3f9484d`; implemented as planned. Removed the visible links from `board.php`, `board_toolbar.php` (and its `$feedPath` parameter in `board_list.php`), `thread.php`, `username.php`, `forte_activity.php`, and the classic Activity "RSS" view option (`ActivityPageController`, `activity.php`); dropped `.paned-statusbar-link` from `forte.css`.
- 2026-12-14: discovery: Forte Activity is a standalone page whose head never announced its feed; the status-bar link was its only disclosure. Added the same alternate link to `standalone_layout.php` (via `TemplateRenderer::renderStandalonePage()`, `feedPath` from page data) and set it in `ForteActivityController` (no feed for Access history or Commits). `paned_activity_reader.js` now keeps that head link in step with client-side view switches.

Outcome: no visible "RSS" link anywhere; thread, board, person, classic and Forte Activity pages announce their Atom feed in the head only. Feed addresses unchanged.

Verification:
- `./v3 test --smoke LocalAppSmokeTest StandardActivityPaginationTest AtomFeedTest`: 542 run, 542 passed (tests now assert the head link is present and no `>RSS</a>` appears; Forte Commits and Access history have no feed link).
- `WriteApiSmokeTest::testOperatorSecurityReviewRequiresAuthenticatedRootAndCorrelatesPolicyChanges`: passed.
- `tests/browser/forte_activity_parity.mjs` run with Playwright: passed (head link follows approval → security → all). `tests/browser/account_key_approval.mjs` updated, `node --check` only (needs a real HTTP server; not run).
- `php -l` on touched PHP, `node --check` on touched JS, `git diff --check`. Full suite not run. No visual check: the change only removes elements.

Final review: diff limited to the templates, two controllers, the renderer's standalone layout, one script, one stylesheet rule, tests and this record. No dependency, schema or deployment change.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*
