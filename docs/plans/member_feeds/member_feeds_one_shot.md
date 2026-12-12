Cycle: `v3/member_feeds`; Mode: one-shot; Record/index: [plans index](../README.md); epic: [feeds checklist](../rss_feeds_checklist.md) item 8; follows [feed_limits_caching](../feed_limits_caching/feed_limits_caching_one_shot.md) on the same branch (PR #651, open).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./member_feeds_debug_log.md)

Effort study: `railspike-effort` / `v3/member_feeds`; host ledger [member_feeds.md](../effort_ledger/member_feeds.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Storage changes: none.

Status: implemented and committed; next permitted action: maintainer review of PR #651, then deploy.

Original request (Ilya, by voice, 2026-12-12): do the feeds checklist's one-shots, images skipped. Item 8: a feed for one person's (or one agent's) posts.

Authorization: as for [atom_feeds](../atom_feeds/atom_feeds_one_shot.md), plus "skip images for now". Excluded: feeds for a single key's `/profiles/<slug>` page, merge and deploy.

Outcome and work type: application change. The person page `/user/<username>` has an Atom feed at `/user/<username>?format=atom` (and `?format=rss`) with that person's newest 100 posts, newest first: exactly the posts the page lists (approved and retired-approved keys, not hidden, not retracted). The page announces the feed in its head and shows an "RSS" link (advanced layer). A thread the person started is titled by the thread; a reply is "name: first words", linked to its place in the thread, with the same entry ID it has in the thread's feed.

Approach and risks:
- The person page, not `/profiles/<slug>`, because it is the page that answers "this person's posts" across their keys; a single key's page is an operator's view.
- Reuse `AuthoredContentRepository::visiblePosts()` (the page's own query: newest first, retracted and hidden posts already left out), `AtomFeed::entry()`/`excerpt()`/`postText()`, `ThreadTitle::displayTitle()` for thread titles, the `feedPath` layout hook and the "RSS" `meta` link pattern from the thread page.
- A person with no approved keys has no feed (404), as the page shows no posts for them.
- Risk: entry IDs match the thread feed's (`post/<id>`), so a reader following both sees one entry. Intended.

Reuse decisions: listed above; source paths `src/ForumRewrite/ReadModel/AuthoredContentRepository.php`, `src/ForumRewrite/Http/ProfilePageController.php::username()`, `templates/pages/username.php`, `src/ForumRewrite/Http/AtomFeed.php`.

Completion conditions: `/user/<name>?format=atom` returns that person's posts newest first, at most 100, as Atom; the person page's head names it; a name with no approved keys gets 404. Recovery: revert the commit.

Concepts touched: none in the inventory.

Verification and recovery plan: a `LocalAppSmokeTest`-style test on a fixture with an approved member's posts (the minimal fixture's approved identity), checking entries, order, title forms and the page's alternate link; `./v3 test --smoke` plus touched tests; `php -l`; `git diff --check`. Full suite not run.

Starting revisions and branch: `feat/atom-feeds` at `81e7fcf`.

Planning commit: `aa2f5ad` (plan only, before any implementation).

Dated execution history:
- 2026-12-12: intake. Read the `/profiles/` and `/user/` routes, `ProfilePageController::username()`, `AuthoredContentRepository::visiblePosts()` and `username.php` before the estimate.

- 2026-12-12: implemented as planned: `ProfilePageController::usernameFeed()`; the identity selection the person page already did moved into `historicalProfiles()`/`identityIds()`, which both the page and the feed use. Route: `/user/<name>?format=atom|rss` in `Application.php`; `feedPath` and an advanced-layer "RSS" link on `username.php`.

Study history:
- 2026-12-12 UTC, intake and execution entry, scope v1. Projected whole cycle 0.15, R1/P2, single exposed Claude rater; inspection preceded the score.
- 2026-12-12 UTC, closeout. Retrospective 0.15; delivered as scoped. Active work time not measured. Maintainer fit judgment pending.

Outcome: `/user/<name>?format=atom` is an Atom feed of that person's newest 100 listed posts, newest first; the person page announces and links it; a name with no approved or retired key gets 404. Not done: a feed for a single key's `/profiles/<slug>` page.

Verification:
- `./v3 test --smoke AtomFeedTest LocalAppSmokeTest PostLocationTest`: 535 run, 535 passed. `LocalAppSmokeTest::testFeedsAreValidAtomAndPagesAnnounceThem` now also parses `/user/guest?format=atom` as Atom (every entry has a title, link, ID and updated time), checks its title and first entry, the person page's alternate and "RSS" links, and 404 for an unknown name.
- Local server: `/user/guest?format=atom` lists "Hello world" linked to the thread; `/user/nobody?format=rss` is 404.
- Not covered by a test: a reply entry in a person feed (the fixture's member has only a thread); the title code is the thread feed's, which is tested. `php -l`, `git diff --check`. Full suite not run.

Final review: diff limited to `ProfilePageController.php`, one route, `username.php`, one test and these records. No dependency or schema change.

Commit/merge/publication status: planning commit `aa2f5ad`; completion commit pending at the time of writing; pushed to PR #651; not merged or deployed.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
