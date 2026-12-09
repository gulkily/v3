> **Feature plan:** [Step 1](./fresh_install_first_page_step1_solution_assessment.md) · [Step 2](./fresh_install_first_page_step2_feature_description.md) · [Step 3](./fresh_install_first_page_step3_development_plan.md) · [Step 4](./fresh_install_first_page_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./fresh_install_first_page_debug_log.md)

Effort study: `railspike-effort` / `v3/fresh_install_first_page`; host ledger [fresh_install_first_page.md](../effort_ledger/fresh_install_first_page.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6**

Approved Step 3 (Ilya, 2026-12-09): "approved step 3", as written.

Epic: item 1 of the [fresh install checklist](../fresh_install_checklist.md). Feedback: PF-20261130-F10. Approved: Step 1 Option B (`82d5bdc`), Step 2 (`82c4c30d`). Branch `feat/fresh-install-first-page` from `main` at `edf2e45`; `main` is now at `bafb0b6` (66 commits, none in the files below). Stage 1 merges current `origin/main` into the branch first, so no force-push is needed.

# Step 3: Development Plan — Fresh install first page

Storage changes: none. The fresh rule reads the import reports under `.git/instance-import/` and the read model's `threads` table; nothing new is written.

## Concepts touched

- [Local development import](../../concepts/local_development_import.md): corrected in Stage 3. The page answers `/local/` only.
- [Local development server](../../concepts/local_development_server.md): corrected in Stage 3. The terminal header names `/local/`.
- [Zen strip](../../concepts/zen_strip.md): corrected in Stage 3. The "open `/?home=1`" note goes.
- [Site profile](../../concepts/site_profile.md): reused. `gettingStarted` off means no welcome.
- New entry `docs/concepts/fresh_install_welcome.md` in Stage 3: scenario, the fresh rule and its sources.

## Completion Contract

- Normal entry: a fresh clone, `./v3 start`, open the printed address in a desktop browser.
- End-to-end outcome: `/` shows the welcome. After one new thread or one finished import, `/` shows the board. `/local/` keeps import, status and message pull.
- Recovery: "Go to the board" and the Board nav work at every moment. A failed or interrupted import keeps the copy fresh, and `/local/` offers Retry and Resume as today. If the rule can't read its inputs, `/` shows the board.
- Deployment: deployed servers keep `/` as today. Only the `/start/` text changes there.
- Release: merged; Ilya opens `/` on a fresh clone and on his existing clone on his laptop.

## Key Risks

- **High risk:** the fresh rule misjudges a copy. Impact: the welcome sticks after use, or never shows. Early validation: Stage 1 tests a failed import, a preview-only import and a deleted seed thread. Mitigation: both conditions are required, and "Go to the board" always works.
- **High risk:** a saved copy of `/` outlives fresh mode. Impact: the offline app or a kept page shows the welcome afterwards. Early validation: Stage 4 checks `/` with the service worker on, before and after fresh ends. Mitigation: the welcome is sent `no-store`, like the development page today.
- Something relies on `/` being the development page. Impact: a failing check or a stale doc. Early validation: Stage 3 searches tests and docs. Mitigation: move each to `/local/` in this cycle. The message-pull handoff uses `/local/remote` and the opener's origin, not `/`.

## Stage 1

**Estimate: 0.2**

- Goal: `/` on the loopback dev server shows the welcome while the copy is fresh, and the ordinary home page after. `/local/` alone answers the development page.
- Dependencies: approved Steps 1–2; merge current `origin/main` first.
- Expected changes: new `ForumRewrite\Support\FreshLocalCopy` with `isFresh(): bool`. It is fresh when `LastImportSummary::read()` is null and no thread exists besides the seed root `root-001`. Any read failure counts as not fresh. `LocalDevelopmentImport::isEntry()` matches `/local/` only. In `Application`, a new branch beside the existing entry: local server, `/` with no query, `gettingStarted` on, and fresh → `renderGettingStarted()` with `no-store`. Otherwise it falls through to the normal home page.
- Verification approach: unit tests for `FreshLocalCopy`: seed only; an extra thread; a finished import; a preview report; a deleted seed thread; a missing read model. In `LocalDevelopmentImportTest`, the existing `/` requests move to `/local/`, and new cases cover the welcome, the board after a new thread, and `gettingStarted` off.
- Estimate details: driver: the rule and its edge cases; uncertainty: what a failed import leaves in `report.json`.
- Risks or open questions:
  - Impact: a failed import that still writes a report ends fresh mode early.
  - Early warning / validation: the failed-import test.
  - Mitigation: count only reports with completed counts, as `LastImportSummary` already does for previews.
- Canonical components/API contracts touched: `LocalDevelopmentImport::isEntry()` (narrowed), `LastImportSummary::read()` (reused), `renderGettingStarted()` (reused), `SiteProfileRegistry::gettingStarted()` (reused). `FreshLocalCopy` is new because nothing combines these checks today.

## Stage 2

**Estimate: 0.15**

- Goal: the Getting started page becomes the welcome, the same page at `/` and `/start/`.
- Dependencies: Stage 1.
- Expected changes: `getting_started.php` opens with one line saying v3 is running, then an ordered list of first steps: start a thread; import content; pick a theme; read the docs; go to the board. On the local server, "Import content" links to `/local/`. Elsewhere, the `./v3 import-instance` lines stay. `renderGettingStarted()` passes a `localServer` flag. The `try` links in `getting_started_links.php` stay shared with `/local/`. No placeholder UI is added for item 2's operator button.
- Verification approach: render tests for local and deployed. Browser check with CSS off: the page reads in order, with nothing hidden. Check 390 and 1280 widths in Gloss and Gloss Dark.
- Estimate details: driver: copy and order; uncertainty: low.
- Risks or open questions:
  - Impact: the deployed `/start/` loses import guidance an operator relies on.
  - Early warning / validation: the deployed render test asserts the CLI lines.
  - Mitigation: the CLI lines stay in place off the local server.
- Canonical components/API contracts touched: `templates/pages/getting_started.php` (extended), `templates/partials/getting_started_links.php` (reused unchanged), `KnownInstances::others()` (reused).

## Stage 3

**Estimate: 0.15**

- Goal: the development page is easy to find, and the docs match.
- Dependencies: Stage 1.
- Expected changes: a "Local development" item in the Tools Developer group, shown only on the local server. The terminal header's stats gain `dev <url>local/`, keeping the header at two lines. `tests/browser/local_development.py` opens `/local/`. Concept entries corrected as listed, plus the new `fresh_install_welcome.md`. The README's `./v3 start` section names `/local/`.
- Verification approach: Tools render test on and off the local server; `DevServerStartTest`; link check on the changed docs; search for other uses of local `/`.
- Estimate details: driver: several small surfaces; uncertainty: how Tools shows a server-dependent item.
- Risks or open questions:
  - Impact: a narrow terminal cuts off the new text.
  - Early warning / validation: header test at 80 columns.
  - Mitigation: the stats already shrink to fit; the URL comes first.
- Canonical components/API contracts touched: `ToolsPageSupport` launcher items (extended), `scripts/dev_server.php` header (extended), concept inventory.

## Stage 4

**Estimate: 0.15**

- Goal: replay the known user's path and close out.
- Dependencies: Stages 1–3.
- Expected changes: none planned, beyond fixes the checks find, and the feedback item PF-20261130-F10 updated with the result.
- Verification approach: on a fresh checkout, run `./v3 start` and open `/` in Chromium: the welcome shows. Then post a thread: the board shows. In a second checkout after an import: the board shows. Replay Ilya's habit: open `/` expecting the development page, then reach `/local/` from the terminal header and from Tools → Developer. With the service worker on, `/` changes after fresh ends. Run the smoke set and the changed tests. Review the final diff for duplication and scope. The laptop check stays pending until Ilya runs it.
- Estimate details: driver: browser replay on two checkouts; uncertainty: service worker behavior.
- Risks or open questions:
  - Impact: the cloud browser passes but Ilya's laptop differs.
  - Early warning / validation: his check at release.
  - Mitigation: report the laptop check as pending, not passed.
- Canonical components/API contracts touched: none new.

## Study checkpoint

2026-12-09 — Step 3 handoff, `v3/fresh_install_first_page`, scope v1 (Option B), R1/P2; R1 hashes not re-verified. Starting revision `edf2e45`. Single exposed Claude rater. Projected total **0.6** reaffirmed. Stage work 0.2, 0.15, 0.15, 0.15 (not additive; the cycle is judged on its own).

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*
