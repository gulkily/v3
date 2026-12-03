# JetLAG HQ board shows full post text

Cycle: `v3/jetlag_full_text`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows: [board trim](../jetlag_board_trim/jetlag_board_trim_step4_implementation_summary.md) (#543) and [nav trim](../jetlag_nav_trim/jetlag_nav_trim_one_shot.md) (#544), both merged.

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_full_text_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_full_text.md)

Extended estimates: disabled

**Cycle estimate: 0.15 (intake)**

Status: implemented and verified locally; PR pending; next permitted action: maintainer review.

## Original request

2026-12-03, in chat, about JetLAG HQ: "can we also display the full text of the posts on the front page"

Feedback items: none match.

## Authorization

A clear, bounded request on the same site as the two merged trims; one-shot through an open PR (the user asked for PRs on the previous two). Excluded: other profiles, replies on the board, merge and deployment.

## Outcome and work type

Application change. On JetLAG HQ the board's thread cards show the thread's whole first post, formatted as on the thread page (line breaks, links, Markdown posts, images and embeds), instead of the one-line preview. Online and offline. Other sites keep the preview.

Allowed paths: `SiteProfileRegistry`, `BoardPageController`, `templates/partials/thread_card.php`, `templates/pages/offline_reader.php`, `OfflineReaderController`, `public/assets/offline_reader.js`, CSS if the card needs it, their tests, `docs/concepts/site_profile.md`, this folder, the plans index and the ledger.

## Approach and risks

- New optional profile setting `boardFullText` (bool, default false), like the other board settings.
- Card body: reuse `$renderPostBody($thread, root_post_body, 'root_post_body_format')`, the same call the paned board's content article uses, and its `body` / `post-markdown` classes. `root_post_body` is already in the board query; no read-model change.
- Risk: long posts make a long board. Accepted for a small site; the setting is easy to turn off.
- Risk: pledge `goal:` lines or other directive lines showing in the card body. Check what the thread page hides and match it.
- Offline: the snapshot already carries `posts.body`; render it as plain text with line breaks (image reference lines skipped, as offline cards do today), gated by a `data-board-full-text` attribute.

## Reuse decisions

`$renderPostBody` and `$isMarkdownPost` (TemplateRenderer) as in `partials/paned_board_content_article.php`; `ThreadRepository::boardRowsSql()` (`root_post_body`, unchanged); offline `boardRows` (`p.body`, unchanged) and the reader data-attribute pattern from #543.

## Completion conditions

With `FORUM_SITE_ID=jetlag`, `/` shows each thread's full first post in its card, online and offline; chouse cards still show the one-line preview. Release condition: an open PR.

Concepts touched: site profile (one setting; update `docs/concepts/site_profile.md`).

## Verification and recovery plan

`./v3 test --smoke` plus `BoardListTest`, `SiteProfileRegistryTest`, `PresentationProfileMatrixTest`, `tests/browser/offline_board_toolbar.cjs`; browser screenshot of a multi-line and a Markdown post. Full suite not run. Recovery: remove the setting.

Starting revisions and branch: `origin/main` `abdd45676`; branch `feat/jetlag-full-text`.

Planning commit: `0676fb6a4`.

## Dated execution history

- 2026-12-03: record written; planning commit `0676fb6a4`.
- 2026-12-03: `boardFullText` added to `SiteProfileRegistry` (validated with the other board booleans), set on jetlag. `BoardPageController` passes `fullText` to `thread_card.php`, which renders `root_post_body` through `$renderPostBody` in a `body thread-card__body` div (plus `post-markdown` for Markdown posts) in place of the preview. Offline: `data-board-full-text` on the reader; `appendThreadCards` shows the whole body as text lines (image references skipped) instead of the two-line preview.
- 2026-12-03, risk check: pledge-line hiding only applies to a thread page with an active campaign; JetLAG has none, so the card shows the post as written. Untitled posts take their title from the first line, so that line shows twice (title and body), as on the thread page.

## Verification

- New `BoardListTest::testFullTextSiteShowsTheWholeFirstPostOnTheBoard` (jetlag shows every line, no preview, offline attribute on; chouse keeps the one-line preview, attribute off); `SiteProfileRegistryTest` board-settings test covers `boardFullText`.
- `tests/browser/offline_board_toolbar.cjs`: small-site block now checks the whole body and no preview line; passed.
- `./v3 test --smoke BoardListTest SiteProfileRegistryTest PresentationProfileMatrixTest OfflineSnapshotPresentationTest`: 535 run, 535 passed. Full suite not run.
- Browser (Chrome, 390 px, light and dark, local `php -S` with `FORUM_SITE_ID=jetlag`): multi-line post, Markdown list post and a long pinned post render in full; no page errors.

## Outcome

Delivered: JetLAG HQ's board shows each thread's full first post, online and offline; other sites unchanged. Not verified: images/embeds in a card on jetlaghq.com (same renderer as the thread page); offline on jetlaghq.com itself (waits on `private_site_offline`).

## Final review

Diff within the allowed paths; card body reuses the paned board's rendering call; no CSS needed (the card's existing `.body` styles apply). Concept entry updated. `git diff --check` clean.

Commit/merge/publication status: completion commit `587020561`; PR opened from `feat/jetlag-full-text`.

## Study history

- 2026-12-03 UTC, intake: **0.15**. Claude, single exposed rater (intake after reading the card and board query).
- 2026-12-03 UTC, closeout: **0.15**.

Attribution: Claude · 2026-12-03 UTC · Model: claude-opus-5-5
