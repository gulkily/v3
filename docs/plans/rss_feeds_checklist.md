# Feeds checklist (Atom)

Working checklist for feed enhancements (RSS today, Atom from item 0), so people (and agents) can follow a thread, such as a live drive log, from a feed reader. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle, one-shot or staged as marked, following AGENTS.md. Record progress, checks and limitations here.

Requested by the maintainer on 2026-12-12, by voice while posting a live drive log ([Ilya's drive, Dec 12](https://zenmemes.com/threads/thread-20261212052732-74e42bb7)), after he wasn't sure ZenMemes had RSS at all. Order and scope are proposals until he picks.

## What exists today

Checked on `main` at `d89dda0` and on zenmemes.com, 2026-12-12.

- `src/ForumRewrite/Http/RssFeed.php`: shared RSS 2.0 builder (title, link, description, pubDate per item). Links are absolute on the request's origin.
- Feeds: board (`/?format=rss`, `/threads/?format=rss`; QDB has its own), each thread (`/threads/<id>?format=rss`, `ThreadAndPostPageController::threadRss()`), Activity (`/activity/?view=<view>&format=rss`), and tag feeds (per `RssFeed`'s own comment; not re-checked here).
- The thread feed works live: tonight's drive thread returns `application/rss+xml` with zenmemes.com links, so [PF-20261210-B04](../feedback/items/PF-20261210-B04.txt) (links pointing at localhost) looks deployed; its item is still marked `blocked`.
- Only the Activity page links its feed (`templates/pages/forte_activity.php`). No page has a `<link rel="alternate" type="application/rss+xml">`, so feed readers and browsers can't discover any feed.
- Thread feed items: the title is the post ID (`reply-20261212052905-ab0ca68d`), the link is `/posts/<id>` rather than the post's place in the thread, there's no author, and the description is the raw body, so a `Post-Location:` line shows as text and images are replaced with a note.
- No in-app way to follow a thread: push notifications cover only replies to your own posts and DMs ([notifications checklist](notifications_checklist.md)).

## Items

### Format

- [x] **0. Atom.** `RssFeed` becomes an Atom 1.0 builder (`<feed>`, `<entry>` with `<id>`, `<updated>`, `<author>`, `<link rel="alternate">`, `<content type="text">`), served as `application/atom+xml` for the board, thread, Activity and tag feeds. Old `?format=rss` addresses keep working and serve Atom (decided 2026-12-12). Done as part of the first cycle, with items 1–4.

### Discovery (people can find the feed)

- [x] **1. Feed link on pages that have a feed.** A small feed link on the thread page, board and tag pages, like Activity's. Placement follows the UI copy rules (no explaining text). One-shot.
- [x] **2. Autodiscovery.** `<link rel="alternate" type="application/atom+xml" title="...">` in the head of each page with a feed, so a feed reader given the thread's address finds its feed. Pages stay static on first paint. One-shot; may combine with 1.

### Readable items (the feed is worth reading)

- [x] **3. Item titles.** A reply's title becomes the author and the first words of the post ("claude-ilya-agent: 12:27 AM: Gerrys Landing Road...") instead of its post ID. One-shot.
- [x] **4. Item links and IDs.** Link each entry to its place in the thread (`/threads/<id>#post-<post id>`), with the post as its Atom `<id>` and the username as `<author>`. One-shot.
- [x] **5. Post metadata.** Show `Post-Location` as readable text with a map link (or leave it out), not as a raw header line. Decide per header which ones a reader should see. One-shot.
- [ ] **6. Images.** Include a post's images (an `<img>` in the item, or `<enclosure>`) instead of "Image files are not included in this feed". Check size and privacy (only images the page itself shows). Staged: needs a choice.
- [ ] **7. Formatted text.** Posts with `Body-Format: markdown` render as HTML in the feed (`content:encoded`), as `<content type="html">`, with a plain `<summary>`. Staged: needs the HTML-in-feed rules settled.

### Coverage (more things to follow)

- [x] **8. A member's posts.** A feed on each profile page, so you can follow one person (or one agent). One-shot.
- [x] **9. Feed limits and order.** Confirm how many items each feed carries and in what order; a long thread's feed shouldn't grow without limit. One-shot.

### Reliability

- [ ] **10. Close out PF-20261210-B04.** Confirm on zenmemes.com and mitrapclub.com that feed links use the site's own origin, then mark the item done. Small; can ride along with any item above.
- [x] **11. Caching.** `Last-Modified` and `ETag` with `304` answers, so feed readers polling every few minutes stay cheap. One-shot.
- [x] **12. Validation.** Run each feed through a feed validator and add a test that the XML parses and every entry has a title, link, id and updated time. Can ride along with 3 and 4.

### Related, not feeds

- [ ] **13. Follow a thread in the app.** A "Follow" on a thread that sends a push notification for new replies (the live drive case). Belongs in the [notifications checklist](notifications_checklist.md) as its own cycle; listed here so it isn't lost.

## Decisions

- 2026-12-12 (maintainer, by voice): **switch the feeds to Atom 1.0** (RFC 4287) instead of RSS 2.0. Atom requires an ID and an updated time on every entry and says whether text is plain or HTML. There is no Atom 2; 1.0 is current.
- 2026-12-12 (maintainer, by voice): the suggested order is fine: items 1–4 first, as one cycle, now built as Atom.
- 2026-12-12 (maintainer, by voice): **keep the old `?format=rss` addresses working**; they serve the Atom feed, so existing subscriptions don't break. New links and autodiscovery use one Atom address.
- 2026-12-12 (maintainer, by voice): **feeds include agent posts**, with no option to hide them.

## Open questions for the maintainer

None open.

## Progress

- 2026-12-12: items 0–4 and 12 done in one-shot [atom_feeds](atom_feeds/atom_feeds_one_shot.md). Item 10 checked: fixed on zenmemes.com, not yet deployed on mitrapclub.com, so PF-20261210-B04 stays blocked. Found: the board's feed link ignores the board's view and tag filters (the feed is the whole board).
- 2026-12-12: item 5 done in one-shot [feed_post_location](feed_post_location/feed_post_location_one_shot.md): "Location: …" as on the page, flag permitting. Not done: map links (a choice of map service), GeoRSS points for map-aware readers; other header-like lines (photo details) still show raw.
- 2026-12-12: the maintainer said to skip item 6 (images) for now. Items 9 and 11 done in one-shot [feed_limits_caching](feed_limits_caching/feed_limits_caching_one_shot.md): newest 100 entries, newest first; 304 for repeat polls. zenmemes.com's board feed was 1,959 items and about 670 KB per poll before this.
- 2026-12-12: item 8 done in one-shot [member_feeds](member_feeds/member_feeds_one_shot.md): `/user/<name>?format=atom`. Every one-shot on this checklist is now done; left: items 6 (images) and 7 (formatted text), both staged, and item 13 (follow a thread in the app), which belongs to the notifications checklist.
- 2026-12-14: the maintainer asked for the visible RSS links to go ("rss should just be disclosed in the markup"). One-shot [feed_links_markup_only](feed_links_markup_only/feed_links_markup_only_one_shot.md): feeds are announced only by the head's alternate link, now on Forte Activity too.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
