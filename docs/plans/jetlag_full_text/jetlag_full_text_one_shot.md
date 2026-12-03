# JetLAG HQ board shows full post text

Cycle: `v3/jetlag_full_text`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows: [board trim](../jetlag_board_trim/jetlag_board_trim_step4_implementation_summary.md) (#543) and [nav trim](../jetlag_nav_trim/jetlag_nav_trim_one_shot.md) (#544), both merged.

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_full_text_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_full_text.md)

Extended estimates: disabled

**Cycle estimate: 0.15 (intake)**

Status: planned; next permitted action: implementation.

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

Planning commit: pending.

## Dated execution history

- 2026-12-03: record written.

## Study history

- 2026-12-03 UTC, intake: **0.15**. Claude, single exposed rater (intake after reading the card and board query).

Attribution: Claude · 2026-12-03 UTC · Model: claude-opus-5-5
