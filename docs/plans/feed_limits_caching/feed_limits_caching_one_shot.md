Cycle: `v3/feed_limits_caching`; Mode: one-shot; Record/index: [plans index](../README.md); epic: [feeds checklist](../rss_feeds_checklist.md) items 9 and 11; follows [feed_post_location](../feed_post_location/feed_post_location_one_shot.md) on the same branch (PR #651, open).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./feed_limits_caching_debug_log.md)

Effort study: `railspike-effort` / `v3/feed_limits_caching`; host ledger [feed_limits_caching.md](../effort_ledger/feed_limits_caching.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Storage changes: none.

Status: planned; next permitted action: implementation after the planning commit.

Original request (Ilya, by voice, 2026-12-12): do the feeds checklist's one-shots; then "skip images for now" (item 6, staged), so the remaining one-shots go ahead. This cycle takes item 9 (feed limits and order) and item 11 (caching) together, since both change how a feed is sent rather than what an entry says.

Authorization: as for [atom_feeds](../atom_feeds/atom_feeds_one_shot.md), plus the instruction to skip images. Excluded: item 8 (member feeds, its own one-shot), images and HTML content, merge and deploy.

Outcome and work type: application change.
- Limits: every feed carries at most its newest 100 entries, newest first. Today on zenmemes.com the board feed carries all 1,959 threads (about 670 KB per poll); a thread feed carries every post, oldest first. Activity already stops at 100 (`ActivityService::ACTIVITY_ITEM_LIMIT`), and 100 matches it.
- Caching: a feed response carries an `ETag` and a `Last-Modified` (the feed's newest entry), and a feed reader that sends back a matching `If-None-Match` or a not-older `If-Modified-Since` gets `304 Not Modified` with no body.

Approach and risks:
- Limits: one constant, `AtomFeed::ENTRY_LIMIT = 100`. The board feed takes the first 100 rows of `ThreadRepository::fetchThreads()`, which already come newest activity first; the thread feed walks `fetchThreadPosts()` from the end. Activity is unchanged.
- Caching: reuse `HtmlResponseCache::etag()`/`requestMatches()` and the headers `RouteServices::sendHtml()` already sends (`private, no-cache, must-revalidate`, `Vary: Cookie`), so members-only sites keep the same privacy rules as their pages; add `Last-Modified` and an `If-Modified-Since` check in `sendFeed()`.
- Risk: a thread with more than 100 posts loses its oldest from the feed. Impact: a new subscriber sees only the latest 100. Accepted; the thread page has them all.
- Risk: the board feed query still reads every thread before taking 100. Impact: server work unchanged; only the response shrinks. Accepted for now; a SQL `LIMIT` would mean a new repository method, noted for later if needed.

Reuse decisions: `HtmlResponseCache` (src/ForumRewrite/Host/HtmlResponseCache.php) and `sendHtml()`'s cache headers; `ActivityService::ACTIVITY_ITEM_LIMIT` as the precedent for 100.

Completion conditions: the board and a thread feed have at most 100 entries, newest first; a second request with the first response's `ETag` gets `304` and no body; one with `If-Modified-Since` at or after the newest entry gets `304`; a changed feed gets `200`. Recovery: revert the commit.

Concepts touched: none in the inventory.

Verification and recovery plan: a `LocalAppSmokeTest` or `AtomFeedTest` case for order and the cap (with a fixture thread of more than 100 posts generated in a temp repository, or the cap made overridable for the test); a local server check with `curl` for `200`, `304` by ETag and by date; `./v3 test --smoke` plus touched tests; `php -l`; `git diff --check`. Full suite not run.

Starting revisions and branch: `feat/atom-feeds` at `d8fd1ef`.

Planning commit: pending.

Dated execution history:
- 2026-12-12: intake. Read `ThreadRepository::fetchThreads()`'s order (newest activity first, confirmed on zenmemes.com's live feed), `ActivityService`'s limit, `HtmlResponseCache` and `sendHtml()`; measured the live board feed (1,959 items, 671,631 bytes).

Study history:
- 2026-12-12 UTC, intake and execution entry, scope v1. Projected whole cycle 0.15, R1/P2, single exposed Claude rater; inspection preceded the score.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
