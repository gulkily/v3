# Members-only posts: #members-only

Cycle: `v3/members_only_posts`; Mode: one-shot with approval; Record/index: [plans index](../README.md)

Debug mode: enabled (project marker); the completed-cycle report goes in `members_only_posts_debug_log.md` at closeout.

Effort study: `railspike-effort` / `v3/members_only_posts`, standing P2 enrollment; extended estimates enabled (one option carried, so no option table)

**Cycle estimate: 0.40**

Storage changes: none. No read-model table, column, index or schema version changes. The tag is an ordinary thread label (`threads.thread_labels_json`, `viewer_tags`). Hiding uses temporary views that live only on the request's database connection.

Status: plan written 2026-12-24; **awaiting approval**. Nothing is implemented.

## Request and authorization

- Maintainer, 2026-12-24: "can you please one-shot a feature for marking something not public via a hashtag and then it's only visible to approved users (at least on frontend ui for now, add a task for thinking about backups/etc)"
- Maintainer, 2026-12-24: "stop for approval after plan is done, please"

Authorized now: this plan and the follow-up task. Implementation waits for an explicit approval.

## Outcome

A post tagged `#members-only` makes its thread visible only to signed-in, approved members, and to its signed-in author. For everyone else the thread is missing from the site's pages, lists, feeds and text APIs.

This hides content on the site. It is **not confidential**: the text is still in Git, and the source file pages, repository downloads and read-model download still serve it. [PF-20261224-F01](../../feedback/items/PF-20261224-F01.txt) tracks those.

## How it behaves

1. **Tag.** `#members-only`, following the existing tag rules: on a line of hashtags, or in the hashtags that end the post. With `FORUM_HASHTAG_SELF_TAGS_ENABLED` on, a mention mid-sentence is only a reference.
2. **Unit.** The whole thread, because a reply's hashtags already label its thread.
3. **Who can apply it.** The opening post's author, whoever they are (guests included), or any approved member through a reply or the tag control. A guest or pending key's reply cannot hide someone else's thread. Approved members can already unlist a thread by flagging it.
4. **Who can see it.** A viewer with a real session whose key is approved (`RouteServices::signedInApproved`), plus the thread's author when signed in. The identity hint cookie does not count, because anyone can set it.
5. **Direct link.** Others get a short "For approved members" page with a sign-in link and status 403. It shows no title, author or text. This also covers a member whose session dropped. Text APIs answer 403 with `code=members_only`.
6. **Marker.** The `#members-only` tag on the thread is the marker; there is no new badge.
7. **Composer.** When the Tags line includes `#members-only`, it adds: "Hidden from non-members on this site. Still in public backups and source files."
8. **Undo.** v3 cannot take a label off a thread by itself; a label goes away when the post that gave it is removed. So a tag added by a reply is undone by removing that reply. A tag in the opening post stays for good in this version.
9. **Switch.** A new flag, `FORUM_MEMBERS_ONLY_POSTS_ENABLED`, on by default. Turning it off makes tagged threads public again, and its description says so.

## Approach

Hide in one place, on the read connection, rather than in each query. About 40 readers query `posts`, `threads` or `activity`, and one missed reader would leak.

- New `ReadModel/MembersOnlyThreads` works out the hidden thread IDs for the viewer. When there are any, it puts temporary views named `posts`, `threads` and `activity` over the real tables, leaving those threads out. When there are none, it does nothing.
- `Scoring/FastmodMetaRead` already lays a temporary `threads` view over the table this way, so the pattern is proven here. The two overlays must combine: whichever runs second builds on the first.
- `RouteServices` applies it as each connection opens, so `pdo()` and `pdoWithoutTagSetup()` are both covered.
- The default viewer is the public. Static pages, high-traffic pages, tour snapshots and the offline snapshot have no viewer, so they leave these threads out.
- Checked on SQLite 3.45 with a small table: lookups by post, by thread and by date still use their indexes through such a view.

Considered and not chosen:

- **`ScoreVisibility::listedSql()`**, the rule that unlists flagged posts. It covers the main lists but not Activity, thread pages or the APIs.
- **Hiding in the browser.** The text would still be in the page source and would not work without JavaScript.

## Work

1. `MembersOnlyThreads`: the authority rule, the overlay and the viewer; combine with the Fastmod overlay.
2. Apply it in `RouteServices`, `StaticArtifactBuilder` and `PublicOfflineSnapshotBuilder`. In the offline snapshot, add the threads to `excluded_posts`, so a device's next update drops them.
3. The 403 page and API answer for `/threads/`, `/posts/`, `/records/`, the thread's `.ics`, `/api/get_thread`, `/api/get_post` and the Forte detail APIs.
4. High-traffic mode: a request with a session that gets "not found" from the shared cache falls through to the application, so members can open the thread.
5. The composer line and the feature flag, with its registry entry.
6. Tests, a concept entry and this record.

## Reuse

- Tag parsing: `Support/ThreadLabels`, mirrored in `public/assets/hashtag_tags.js`
- "Whose tag counts" rule: based on `ReadModel/ApprovedThreadTags`
- Viewer check: `RouteServices::signedInApproved`
- Overlay pattern: `Scoring/FastmodMetaRead`
- Sign-in part of the 403 page: `partials/access_history_auth.php`
- Composer line: the existing `data-role="compose-tags"` element
- New: one class and one small page. No existing page covers "sign in to read this thread".

## Risks

- **A leak through a reader that opens its own connection.** List every `new PDO` and `ReadModelConnection` used for output before building. The main test puts a unique phrase in a tagged thread and looks for it across the public routes.
- **Writes seeing the filtered view.** The write service has its own connection and must stay unfiltered. Test replying to a hidden thread and removing the reply that tagged it.
- **Pages built before the tag was added.** Reuse the label write's `invalidateBoardThread`, and check that Recent, Gallery, tag and profile pages also refresh.
- **Speed.** Measure `/`, `/threads/` and `/recent/` with and without a hidden thread.

## Known limits in this version

- A thread whose opening post carries the tag cannot be made public again, short of turning the flag off for the whole site or posting it anew.
- In high-traffic mode the shared front page and board leave these threads out for members too. Recent and the direct link work.
- Copies already on a visitor's device, in a search engine or on another instance are not recalled. A device drops the thread at its next offline update.
- The offline snapshot leaves these threads out for members too.
- Totals such as post counts may still include hidden posts.
- A single reply cannot be hidden by itself. If a guest or pending key tags a reply, the thread and that reply stay public.
- Agents must send a signed-in session to read these threads.

## Verification

- New `MembersOnlyPostsTest`: guest, forged hint cookie, pending key, author and approved member, each against the lists, thread, post, feed, search, tag, calendar, Activity, Forte and text API routes. Also tagging by reply, removing that reply, flag off, a guest reply that must not hide a thread, and the Fastmod overlay together with this one.
- Static build, offline snapshot and high-traffic render do not contain the phrase.
- `./v3 test --smoke` plus the tests for the files changed. The full suite is left to the maintainer.
- In a browser on a local server: composer line, thread and 403 page, at phone and desktop widths, with JavaScript on and off.
- Recovery: turn the flag off, or revert. No stored data changes format.

## Completion

A signed-in approved member posts with `#members-only`, sees the thread on the board and opens it. In a private window the thread is absent from the lists, and its link shows the sign-in page. When a reply added the tag, removing that reply brings the thread back. The PR is open and says that backups and source files still expose the text.

Concepts touched: [thread labels](../../concepts/thread_labels.md) and [effective tags](../../concepts/effective_tags.md) (changed), [viewer session](../../concepts/viewer_session.md) (used). Proposed new entry: `members_only_thread.md`.

## Choices to confirm

Approving the plan accepts these defaults:

1. Tag name: `#members-only`. `#notpublic` would clash with the planned `#notX` tags that cancel a tag.
2. Any approved member can make a thread members-only, not only its author and operators.
3. A direct link shows a sign-in page rather than "not found", which reveals that a thread exists there.
4. The flag is on by default.
5. No way to undo a tag in the opening post yet. A `#public` reply from the author or an operator could do it, as a small addition to this plan (cycle estimate would become 0.45).

## Study history

- 2026-12-24, intake after code inspection (no pristine intake): projected total **0.40**; scope v1, starting revision `ec2b0ce`, R1/P2, single exposed Claude rater, R1 hashes not re-verified. Driver: checking every reader and cached output.

## Execution history

- 2026-12-24: plan and follow-up task written on `feat/members-only-posts`. Planning commit: the commit that adds this file; its hash is recorded at the next update.

*— Claude · 2026-12-24 UTC · Model: Claude Opus 5.6*
