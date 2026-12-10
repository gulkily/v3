Cycle: `v3/rss_site_links`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/rss_site_links`; host ledger [rss_site_links.md](../effort_ledger/rss_site_links.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (another session), then maintainer review.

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

Planning commit: `54389f7` (plan only, before any implementation).

Dated execution history:
- 2026-12-10: intake; record written and committed before implementation (54389f7).
- 2026-12-10: implemented as planned. `TemplateRenderer::absoluteOrigin()` is the calendar's old `origin()` body (request origin, `http://localhost` for the `{origin}` placeholder); `CalendarPageController::origin()` now returns `$siteUrl ?? TemplateRenderer::absoluteOrigin()`, and `RssFeed` prefixes both its channel and item links with it. The class comment no longer says "pure".
- 2026-12-10: the item names the thread feed; the same builder serves the board, activity, tag and QDB feeds, so all of them get the fix. No separate change.

Study history:
- 2026-12-10 UTC, intake and execution entry, scope v1. Projected whole cycle 0.1, R1/P2, single exposed Claude rater, after reading `RssFeed.php`, its callers and the existing origin helpers (inspection preceded the score).
- 2026-12-10 UTC, closeout. Retrospective 0.1; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: the board, thread, activity, tag and QDB RSS feeds link to the site's own address (`https://<host>/posts/<id>` and so on) instead of `http://localhost`; a render without a request host still uses `http://localhost`. The iCal feed's origin is unchanged in behavior and now comes from the same helper.

Verification:
- `./v3 test --smoke LocalAppSmokeTest CalendarPageTest`: 525 run, 525 passed. `LocalAppSmokeTest::testApplicationRendersTextApisAndRss` now renders the board, thread and activity feeds with `HTTP_HOST=forum.example` and `HTTPS=on` and checks the channel and item links (`https://forum.example/threads/root-001?format=rss`, `https://forum.example/posts/root-001`, `https://forum.example/threads/root-001`, `https://forum.example/activity/?view=all&amp;format=rss`) and that no `localhost` remains, plus `http://localhost/posts/root-001` without a host. With the source change stashed, the test fails; with it, it passes.
- `php -l` on the three source files and the test, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: a real feed reader against zenmemes.com (the site is unreachable from this session). Requests that reach PHP through a proxy that drops `HTTPS` would get `http://` links, as every other `requestOrigin()` user does. Full suite not run.

Final review: diff limited to `RssFeed.php`, the moved helper in `TemplateRenderer.php` and `CalendarPageController.php`, one test, this record, the index, ledger, debug log and the item. No dependency, schema or deployment change; no UI change.

Commit/merge/publication status: planning commit 54389f7; completion commit pending at the time of writing (see the PR); not pushed, merged or deployed.

Attribution: Claude, 2026-12-10 UTC.
