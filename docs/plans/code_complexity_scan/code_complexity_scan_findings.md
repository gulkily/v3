# Code complexity scan: findings

Scan of `main` at `e99985c` (2026-12-10). The cycle record is [the one-shot record](./code_complexity_scan_one_shot.md), and the scan uses the [scanner](./complexity_scan.php).

These lists rank files by how tangled they are, not by how bad they are. Some large files are fine. Use the lists to pick cleanup work, then read the file before deciding.

## How to rerun

```bash
php docs/plans/code_complexity_scan/complexity_scan.php code .        # all PHP outside tests/
php docs/plans/code_complexity_scan/complexity_scan.php templates .   # templates/pages and templates/partials
```

Each command prints a table separated by tabs, worst file first. The scanner uses PHP's own tokenizer and needs nothing else.

## What is measured

- A **decision point** is one of: `if`, `elseif`, `for`, `foreach`, `while`, `case`, `catch`, `&&`, `||`, `and`, `or`, `??`, `match` or `?`. A function's count includes the closures inside it.
- For PHP code, each file gets these measures:
  - its line count
  - its longest function
  - its busiest function, meaning the one with the most decision points
  - its deepest nesting inside a function
  - how many functions run over 80 lines or 25 decision points
  - request data read outside `Http/` and `Host/`
  - `exit` calls in `src/`
- For templates, each file gets these measures:
  - decision points, overall and per 100 lines
  - how deep `if` and `foreach` blocks nest
  - assignments, `new` and static calls
  - functions defined in the template
  - its longest plain-PHP block
  - inline `<script>`, `<style>`, `on…=` or `style=` attributes
- The score is a weighted sum used only for ranking. The weights are at the top of each scan function in the scanner.

## PHP code: the 20 most tangled files

876 files were scanned. Decision points are shortened to "DP" in the table.

| # | File | Lines | Longest function (lines) | Busiest function (DP) | Functions >80 lines / >25 DP |
|---|---|---|---|---|---|
| 1 | `src/ForumRewrite/Application.php` | 3,806 | `handle` (1,656) | `handle` (549) | 1 / 3 |
| 2 | `src/ForumRewrite/Write/LocalWriteService.php` | 6,251 | `createPreparedPost` (150) | a closure (47) | **25 / 26** |
| 3 | `public/quill.php` | 2,118 | `parseArguments` (98) | `parseArguments` (56) | 2 / 9 |
| 4 | `src/ForumRewrite/ReadModel/ReadModelBuilder.php` | 2,088 | `indexPosts` (197) | `indexPosts` (53) | 5 / 4 |
| 5 | `src/ForumRewrite/View/TemplateRenderer.php` | 1,323 | `renderLayout` (250) | `renderLayout` (65) | 3 / 3 |
| 6 | `src/ForumRewrite/Host/FrontController.php` | 998 | `handleRequest` (241) | `handleRequest` (109) | 2 / 2 |
| 7 | `scripts/task_queue.php` | 814 | a closure (302) | a closure (82) | 2 / 2 |
| 8 | `src/ForumRewrite/ReadModel/IncrementalReadModelUpdater.php` | 2,453 | `applyPostRemovals` (96) | `deriveApprovalState` (26) | 2 / 1 |
| 9 | `src/ForumRewrite/Import/ContentImportPlanner.php` | 374 | `plan` (192) | `plan` (77) | 2 / 2 |
| 10 | `src/ForumRewrite/Import/ContentImportRunner.php` | 381 | `run` (175) | a closure (56) | 3 / 3 |
| 11 | `src/ForumRewrite/Checkouts/CheckoutManager.php` | 911 | `apply` (107) | `apply` (37) | 1 / 3 |
| 12 | `src/ForumRewrite/SiteProfileRegistry.php` | 486 | `validate` (137) | `validate` (85) | 2 / 1 |
| 13 | `scripts/import_instance.php` | 310 | `importInstanceMain` (170) | `importInstanceMain` (87) | 1 / 1 |
| 14 | `src/ForumRewrite/Import/RepositoryArchive.php` | 251 | `extract` (185) | `extract` (61) | 1 / 1 |
| 15 | `scripts/stress_probe.php` | 538 | `run_step` (133) | `run_step` (43) | 2 / 2 |
| 16 | `src/ForumRewrite/Http/ForteActivityController.php` | 506 | `board` (164) | `board` (34) | 2 / 2 |
| 17 | `src/ForumRewrite/Docs/PublicMarkdownRenderer.php` | 485 | `convert` (135) | `convert` (38) | 1 / 2 |
| 18 | `src/ForumRewrite/Support/Tagsets.php` | 456 | `inspect` (135) | `inspect` (43) | 1 / 2 |
| 19 | `src/ForumRewrite/Import/InstanceArchiveDownloader.php` | 200 | `download` (123) | `download` (47) | 1 / 1 |
| 20 | `src/ForumRewrite/Agent/AgentReplyFulfillmentService.php` | 416 | `publishForPost` (169) | `publishForPost` (63) | 1 / 1 |

What stands out:

- **`Application::handle` is in a class of its own.** It runs 1,656 lines with 549 decision points. The next busiest function has 109. It is one long chain of route checks, about 190 of them. [The cleanup audit plan](../codebase_cleanup_audit_plan_v1.md) records `Application.php` at 2,066 lines after Phase 2; it is now 3,806. A route table or more route-group controllers would do more than any other single change.
- **`LocalWriteService.php` is big in a different way.** No one function is extreme, but 25 functions run past 80 lines. Splitting it into a few classes would fix most of it without rewriting logic.
- **The importer is a cluster.** Four of the top 20 import instance content:
  - `ContentImportPlanner.php`
  - `ContentImportRunner.php`
  - `RepositoryArchive.php`
  - `scripts/import_instance.php`

  Each has long functions that nest 4 or 5 levels deep.
- **Request data and SQL stay where they belong.** Direct reads of request data such as `$_POST` or `$_SERVER` are almost all in `Application.php`, which has 28, and `FrontController.php`, which has 20. Raw SQL stays in the store classes. No template reads request data or queries the database.
- **One false positive.** `FeatureFlagRegistry.php` ranks 8th only because `all()` is an 838-line list of flag definitions, not logic.

## Templates

192 templates were scanned in `templates/pages/` and `templates/partials/`.

### Partials, the worst overall

| File | Lines | Decision points (per 100 lines) | Problem |
|---|---|---|---|
| `partials/post_card.php` | 311 | 222 (71) | It opens with about 75 lines of plain PHP that work out agent-reply state, tag unlocks, fold state and pledge data before any HTML. |
| `partials/thread_root_card.php` | 291 | 215 (74) | It opens with almost the same block as `post_card.php`. |
| `partials/pledge_amount.php` | 135 | 94 (70) | |
| `partials/composer.php` | 170 | 81 (48) | |

These partials draw on almost every page. Moving the shared setup in `post_card.php` and `thread_root_card.php` into one `View/` class would do the most for template readability.

### Pages

| # | Page | Lines | Decision points (per 100 lines) | Deepest nesting | Functions | Problem |
|---|---|---|---|---|---|---|
| 1 | `pages/deploy.php` | 271 | 149 (55) | 4 | 7 | Small functions inside the template return HTML strings, and it has an inline `onclick` handler. |
| 2 | `pages/thread.php` | 141 | 66 (47) | 4 | 2 | It does the controller's work at the top: date math, the retracted and withdrawn reply filters, `ThreadActivity::partition` and `ReplyTree::flatten`. |
| 3 | `pages/llm_exchange.php` | 140 | 68 (49) | 3 | 4 | An 82-line plain-PHP block comes before any HTML. |
| 4 | `pages/platform_docs_index.php` | 196 | 56 (29) | 3 | 6 | It has 10 loops. |
| 5 | `pages/calendar.php` | 155 | 28 (18) | **7** | 0 | There is little logic, but `if` and `foreach` blocks nest 7 deep through the markup. |
| 6 | `pages/tools_import.php` | 126 | 62 (49) | 4 | 1 | |
| 7 | `pages/visitor_statistics.php` | 95 | 19 (20) | 3 | 3 | It parses dates with `new DateTimeImmutable` inside the markup. |
| 8 | `pages/tag_unlocks.php` | 107 | 26 (24) | 4 | 2 | |
| 9 | `pages/account_key.php` | 715 | 31 (4) | 1 | 0 | The PHP is clean, but lines 231–714 are a single 483-line inline `<script>`. |
| 10 | `pages/backlog.php` | 97 | 19 (20) | 4 | 3 | |

The scan's measures miss one kind of problem. `pages/about.php` ranked 71st of 192, yet it was hard to read. It mixed two page variants in one file and checked which variant to show twice. The `v3/about_template_readability` cycle split it into one partial per variant, in [PR #623](https://github.com/gulkily/v3/pull/623).

A false positive: `pages/codebase_state.php` shows SQL text, but the text is labels displayed on the page, not queries.

## Suggested order

1. Move `Application::handle` routes into a route table or controllers.
2. Move the shared setup in `post_card.php` and `thread_root_card.php` into one `View/` class.
3. Split `LocalWriteService.php`.
4. Shorten the importer's long functions.
5. Move the controller work at the top of `thread.php` into its controller.
6. Turn `deploy.php`'s inline functions into a partial or a helper.
7. Move the inline script in `account_key.php` to `public/assets/`.

Each is its own Railspike cycle.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*
