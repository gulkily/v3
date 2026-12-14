Cycle: `v3/feed_links_markup_only`; Mode: one-shot; Record/index: [plans index](../README.md); epic: [feeds checklist](../rss_feeds_checklist.md) (reverses the visible half of items 1 and 8).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./feed_links_markup_only_debug_log.md)

Storage changes: none.

Status: planned; next permitted action: implement.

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

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*
