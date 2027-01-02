> **Feature plan:** [Step 1](./offline_public_navigation_step1_solution_assessment.md) · [Step 2](./offline_public_navigation_step2_feature_description.md) · [Step 3](./offline_public_navigation_step3_development_plan.md) · [Step 4](./offline_public_navigation_step4_implementation_summary.md)

Status: Step 2 approved 2027-01-01 22:24 Eastern ("approved step 2"), revision 1. Questions 1, 2 and 4 stand as recommended. Step 1 approved 2026-11-29 (Option A).

Debug mode: enabled\
Effort study: railspike-effort / v3/offline_public_navigation · [ledger](../effort_ledger/offline_public_navigation.md)\
Extended estimates: enabled\
Epic: related to [device-first reading](../device_first_checklist.md), items 2c and 4\
Feedback: [PF-20261111-F13](../../feedback/items/PF-20261111-F13.txt) (stays open after this slice)\
**Cycle estimate: 1.00**

Storage changes: none in the read model. The saved archive (`/offline/snapshot.sqlite3`) must carry more per post, so its version changes. Step 3 names the fields.

Feature flag: `FORUM_OFFLINE_RECENT_ENABLED` (new). Off gives today's behavior.

# Step 2: Feature Description — Recent opens offline from the saved archive

## Problem

Offline, Recent opens only if the phone kept a copy from an earlier visit (`instant_taps`, PR #601). With no earlier visit, the reader gets the not-on-device page, although the saved archive holds the posts.

## What changed since Step 1

- `instant_taps` now keeps a copy of Recent after a visit. This cycle covers the case with no kept copy.
- Render definitions exist (`templates/definitions/`, PR #628). Board rows compile to PHP and JavaScript from one file.
- The Recent row is not a render definition yet. It is `templates/partials/recent_entry.php`. Item 2c (`device_lists_more`) planned to convert it.

## Relation to item 2c and item 4

This cycle converts the Recent row to a render definition, `recent_entry`. The server page and the offline reader both draw rows from it. `offline_reader.js` gets no Recent row markup of its own.

That conversion is the Recent half of item 2c. After this cycle, 2c keeps two jobs: Music rows, and drawing Recent on the device while online. This cycle does not change Recent online.

Item 4 (`device_pages`) adds Calendar, Gallery and Users. This cycle builds three things once so item 4 can reuse them: the list of addresses the reader can draw, the old-archive rule, and the archive date line.

## User stories

- As a reader offline, I want Recent to open without an earlier visit so that I can catch up.
- As a reader, I want a Recent row to open the saved thread at that post.
- As a reader, I want offline Recent to show only posts the live Recent would show.
- As Ilya, I want one Recent row definition so that a row change lands online and offline together.

## Core requirements

1. Offline, `/recent/` shows every eligible post and reply in the archive, newest first, with the archive date. Pages hold 50 rows, as online, and every page opens offline.
2. The server decides which posts are eligible, with the same rule as `RecentPostRepository`. The archive carries the result. The device never works out eligibility itself.
3. The current archive (version 5) lacks three things the rule needs: each post's score, the ported-post mark, and the QDB listing state. An archive without the result never draws Recent.
4. With an old archive, the reader gets the kept copy if there is one, else the not-on-device page. The next archive download fixes it.
5. Rows come from the `recent_entry` definition. Recent and Unread look unchanged online.

## Delivery scope

Work type: application change. Out of scope: Recent drawn on the device online, Music, Calendar, Gallery, Users, search, and file attachments.

## Completion boundary

- Normal entry: the Recent link in the navbar, offline, in the browser and the installed app.
- Outcome: the list shows; a row opens the saved thread at that post; after reconnecting, Recent is the live page again.
- Recovery: an old or missing archive follows requirement 4.
- Release: merged, deployed, flag on, and the archive rebuilt at the new version.

## Known user and environment

Ilya, iPhone, installed app, airplane mode, no earlier Recent visit since the last archive download. He taps Recent and sees the list. If he sees the not-on-device page, Offline Reading shows the archive version and a download action. A desktop pass does not count as this check; his replay does.

## Risks

- **The definition changes Recent or Unread online.** Validate first: parity test of old partial against the definition on fixture rows. Mitigation: convert first, ship unchanged, then add the offline page.
- **Archive rows lack pieces the server adds** (thumbnail files, member name style). Validate in Step 3 by listing each piece. Mitigation: the archive carries row pieces as item 2b plans (`Runtime::recordPieces()`); rows omit thumbnails offline.
- **Old archives stay on phones.** Validate: replay with a version 5 archive. Mitigation: requirement 4.
- **The installed app behaves differently from the browser.** Step 1 kept this in the matrix. Validate: Ilya's replay above.

## Shared component inventory

- `templates/definitions/*.html`, `./v3 render-definitions`, `public/assets/render/definitions.js`, `helpers.js`: extend with `recent_entry`. `rowMeta` and `heat` already have JavaScript twins. `row_thumbnail` is already a definition.
- `templates/partials/recent_entry.php`: becomes generated. Consumers: Recent, Unread.
- `RecentPostRepository` (eligibility) and `RecentPageController::present()` (row text and links): reuse on the server when the archive is built. No JavaScript copy.
- `PublicOfflineSnapshotBuilder.php`: extend; raise `SNAPSHOT_VERSION`.
- `public/service_worker.js` (`supportsOfflineNavigation`, `offlineFallback`, `notOnDevicePage`) and `public/assets/offline_reader.js`: add the Recent address and a page that calls the definition. Reuse the reader's thread view and archive date.
- `paned_board_reader.js` already draws `forte_row` in the browser; follow its loading pattern.

## Simple user flow

1. The phone downloads the archive as it does today.
2. Offline, the reader taps Recent.
3. The list shows with the archive date.
4. The reader taps a row. The saved thread opens at that post.
5. Online again, Recent is the live page.

## Success criteria

- Offline with no kept copy and a new archive: Recent shows rows; none is a post the live Recent excludes (test with a negative-score reply, a ported comment and an identity post).
- Offline, Next on Recent works until the oldest post in the archive.
- Offline with a version 5 archive: no archive-drawn Recent.
- Row markup for the same post matches between server and device, apart from thumbnails.
- `offline_reader.js` contains no Recent row markup.
- Flag off: behavior equals today's.

## Concepts touched

Recent (row source changes; look unchanged); *offline reader* (gains Recent); *kept page copies* (used unchanged); *render definitions* (gains `recent_entry`); *not-on-device page* (used unchanged).

## Questions

1. "This cycle converts the Recent row, and 2c keeps Music and online drawing." Recommended. The other choice is to build 2c first and this cycle after it.
2. "Offline, a kept copy of Recent wins over the archive." Recommended: the kept copy is the exact server page. The other choice is whichever is newer.
3. ~~"Offline, page 2 of Recent shows the not-on-device page."~~ Answered 2027-01-01: no. Every page opens offline (requirement 1).
4. "The archive holds every public thread, not the newest 200." Recommended. Today `PublicOfflineSnapshotBuilder.php` keeps pinned threads plus the 200 newest, so offline Recent ends where those threads end. Text only, no attachments. Step 3 measures the archive size on zenmemes.com (1.4 MB on 2026-12-08 at 200 threads) and stops to ask if it passes 10 MB.

## Enhancement requests

- **Request** (Ilya, 2027-01-01, comment on question 3): "ideally, all the content the user will reasonably browse should be available offline. there is not that much of it, if we do not count file attachments?" **Disposition:** changed scope during planning; requirement 1 now covers every page of Recent, and question 4 asks whether the archive holds every public thread. **Approval status:** awaiting approval with this revision. **Outcome:** —

## Study history

2027-01-02 UTC · Claude · v3/offline_public_navigation · Step 2 · R1/P2 · scope v3/A · 0.95. Base revision `314c2f1`. Up from 0.85: the Recent row must first become a render definition, with Unread as a second consumer. Down-pressure: `instant_taps` and the render-definition compiler already exist. Single exposed rater (saw the Step 1 score and ledger); R1 hashes not re-verified.

2027-01-02 UTC · Claude · v3/offline_public_navigation · Step 2 revision 1 · R1/P2 · scope v4/A · 1.00. Changed scope, not new understanding: every page of Recent opens offline, and the archive may hold every public thread (question 4). Same exposed rater.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
