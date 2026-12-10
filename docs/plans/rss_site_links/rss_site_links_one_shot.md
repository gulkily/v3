Cycle: `v3/rss_site_links`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/rss_site_links`; host ledger [rss_site_links.md](../effort_ledger/rss_site_links.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.1**

Storage changes: none

Status: planned; next permitted action: implement on `fix/rss-site-links`.

Original request: feedback item [PF-20261210-B04](../../feedback/items/PF-20261210-B04.txt), "Thread RSS feed links point at localhost": a thread's `?format=rss` feed works, but every item link is `http://localhost/...` because `RssFeed.php` hardcodes the host, so clicking an item in a feed reader goes nowhere. Sources: https://zenmemes.com/posts/reply-20261209152337-8cd33c37, https://zenmemes.com/threads/thread-20261209033028-2d66ccd6.

Authorization: the maintainer (Ilya) picked this item from a ranked backlog list on 2026-12-10 and asked for each pick to be taken to a PR. Scope: the RSS link builder, the shared origin helper it reuses, tests, this record, the index, ledger, debug log and the item. Excluded: merge, deploy, pushing and opening the PR (another session does that), the thread reply.

Claim: not posted; zenmemes.com unreachable from this session.

Outcome and work type: application change. Every RSS feed (board, thread, activity, tag, and QDB's board feed, which all go through `RssFeed`) gives its channel and item links on the site's own address, the same origin the request came in on (`https://zenmemes.com/posts/<id>` on zenmemes.com). With no request host (a CLI render), links fall back to `http://localhost`, as today.

Approach and risks:
- The site already builds absolute links from the request for copy that names the site: `TemplateRenderer::requestOrigin()` (agent prompt, llms.txt setup guide, bookmarklets, backlog claims link). The iCal feed, a document with no script to fill the `{origin}` placeholder, wraps it in `CalendarPageController::origin()`, which falls back to `http://localhost`. RSS is the same kind of document.
- Chosen: move that wrapper to `TemplateRenderer::absoluteOrigin()` and use it from both the calendar feed and `RssFeed`. One rule for both feeds.
- Considered: passing the origin into `RssFeed::feed()`/`item()` from each of the five callers. Rejected: more churn for the same value; the calendar feed already reads the request in the controller.
- Considered: a configured site URL. None exists in `SiteConfig` or private config; inventing one is out of scope.
- Risk: a feed cached and served for another host would carry the first host. RSS responses are not saved as page copies (`sendXml` sets no caching), so the risk does not apply today.

Reuse decisions: `TemplateRenderer::requestOrigin()` (src/ForumRewrite/View/TemplateRenderer.php) and the `{origin}` fallback in `CalendarPageController::origin()` (src/ForumRewrite/Http/CalendarPageController.php), moved into one shared helper. Tests extend `LocalAppSmokeTest::testApplicationRendersTextApisAndRss`, which already renders the board, thread and activity feeds.

Completion conditions: through the ordinary `/threads/<id>?format=rss` request with a host of `forum.example` over HTTPS, the channel link is `https://forum.example/threads/<id>?format=rss` and each item link is `https://forum.example/posts/<id>`; the board and activity feeds follow the same origin; with no host, `http://localhost` as before. The calendar feed keeps its output. Recovery: revert the commit.

Concepts touched: none (no inventory entry covers RSS feeds).

Verification and recovery plan: `./v3 test --smoke LocalAppSmokeTest CalendarPageTest` (CalendarPageTest renders the iCal feeds through the moved helper), `php -l` on touched files, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. The reported condition (a feed reader following an item link on zenmemes.com) is replayed by rendering the feed with the site's host; a real feed reader against production is not available here. Full suite not run.

Starting revisions and branch: `fix/rss-site-links` from `origin/main` `756ed5a`.

Planning commit: pending.

Dated execution history:
- 2026-12-10: intake; record written before implementation.

Study history:
- 2026-12-10 UTC, intake and execution entry, scope v1. Projected whole cycle 0.1, R1/P2, single exposed Claude rater, after reading `RssFeed.php`, its callers and the existing origin helpers (inspection preceded the score).

Outcome: pending.

Verification: pending.

Final review: pending.

Commit/merge/publication status: not committed beyond the planning commit; not pushed, merged or deployed.

Attribution: Claude, 2026-12-10 UTC.
