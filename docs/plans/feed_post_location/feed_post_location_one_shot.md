Cycle: `v3/feed_post_location`; Mode: one-shot; Record/index: [plans index](../README.md); epic: [feeds checklist](../rss_feeds_checklist.md) item 5; follows [atom_feeds](../atom_feeds/atom_feeds_one_shot.md) on the same branch.

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./feed_post_location_debug_log.md)

Effort study: `railspike-effort` / `v3/feed_post_location`; host ledger [feed_post_location.md](../effort_ledger/feed_post_location.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.1**

Storage changes: none.

Status: implemented and committed; next permitted action: PR (with atom_feeds), then maintainer review and deploy.

Original request (Ilya, by voice, 2026-12-12): "please do all the one shots until you get to one that isn't" for the feeds checklist. Item 5: show `Post-Location` as readable text in feeds, not as a raw header line.

Authorization: as for [atom_feeds](../atom_feeds/atom_feeds_one_shot.md): the checklist's one-shots in order, stopping at the first staged item. Excluded: map links or a choice of map service (the page shows none, and picking one is a decision), images and HTML content (items 6–7), merge and deploy.

Outcome and work type: application change. In a thread feed and the board feed, a post's `Post-Location: LAT LON` line reads the way the post shows it on the page: a closing "Location: 42.3675° N, 71.1140° W" line, while the site's post location flag (`FORUM_POST_LOCATION_ENABLED`) is on. With the flag off, the page shows the line as text, and so does the feed. Entry titles never include the location line.

Approach and risks:
- Reuse `PostLocation::fromBody()`/`withoutLine()` (src/ForumRewrite/Support/PostLocation.php), whose display string the page already shows through `MediaEmbedRenderer::renderLocation()`. One new helper, `AtomFeed::postText(string $body, bool $locationShown)`, builds the entry text; `AtomFeed::excerpt()` drops the location line before taking the first words.
- The flag is read from `RouteServices::featureFlags()` in the feed builders, not from `MediaEmbedRenderer::$postLocationEnabled`, because a feed request may not construct the page renderer.
- Risk: other header-like lines (photo details, audio) still show raw. Impact: low; out of this item's scope; noted in the checklist.
- Not done: GeoRSS (`<georss:point>`), which some readers map. Recorded as a possible later item.

Reuse decisions: `PostLocation`, `ImageReference::coordinatesDisplay()` through it, `FeatureFlagRegistry::POST_LOCATION_ENABLED`; the "Location" label matches `renderLocation()`.

Completion conditions: a thread feed entry for a post ending `Post-Location: 42.3675 -71.1140` ends "Location: 42.3675° N, 71.1140° W" with the flag on, and keeps the raw line with it off; its title has no location. Recovery: revert the commit.

Concepts touched: none in the inventory.

Verification and recovery plan: `AtomFeedTest` cases for `postText()` and `excerpt()`; a `LocalAppSmokeTest` thread-feed case with a located reply and the flag on and off; `./v3 test --smoke` plus touched tests; `php -l`; `git diff --check`. Full suite not run.

Starting revisions and branch: `feat/atom-feeds` at `b2e9c47` (atom_feeds completion commit).

Planning commit: `4a37fb7` (plan only, before any implementation). Predecessor atom_feeds completion commit: `b2e9c47`.

Dated execution history:
- 2026-12-12: intake. Read `PostLocation.php`, `MediaEmbedRenderer::render()`/`renderLocation()` and the flag's registry entry before the estimate.

- 2026-12-12: implemented as planned: `AtomFeed::postText()`; `excerpt()` drops the location line; the thread and board feeds read the flag from `RouteServices::featureFlags()`.

Study history:
- 2026-12-12 UTC, intake and execution entry, scope v1. Projected whole cycle 0.1, R1/P2, single exposed Claude rater; inspection preceded the score.
- 2026-12-12 UTC, closeout. Retrospective 0.1; delivered as scoped. Active work time not measured. Maintainer fit judgment pending.

Outcome: with the location flag on, a located post's feed entry ends "Location: 42.3675° N, 71.1140° W" instead of the raw `Post-Location:` line; titles leave the location out; with the flag off, the raw line stays, as on the page. Not done: map links, GeoRSS.

Verification:
- `./v3 test --smoke AtomFeedTest PostLocationTest LocalAppSmokeTest`: 533 run, 533 passed.
- New `PostLocationTest::testFeedsShowTheLocationAsThePageDoes` renders a thread feed from the minimal fixture with a located reply, flag on and off; it fails with the thread feed change stashed and passes with it. New `AtomFeedTest::testPostTextShowsALocationLineAsThePageDoes`.
- `php -l`, `git diff --check`. Full suite not run.

Final review: diff limited to `AtomFeed.php`, the two feed builders, two tests and these records. No dependency, schema or UI change.

Commit/merge/publication status: planning commit `4a37fb7`; completion commit pending at the time of writing; pushed with the PR; not merged or deployed.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
