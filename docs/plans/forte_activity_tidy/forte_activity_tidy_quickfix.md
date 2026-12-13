# Forte Activity header and browser-test docs — quickfix

Cycle: `v3/forte_activity_tidy`; Mode: quickfix (plan, changes and done report in one commit); Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./forte_activity_tidy_debug_log.md)
Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/forte_activity_tidy.md)
Extended estimates: disabled (single work unit)

**Cycle estimate: 0.10**

Storage changes: none

Status: locally complete; next permitted action: push, open the PR. Maintainer acceptance pending.

Original request (2026-12-13), after the forte_slim and activity_load_more_position PRs:
- "the activity section still has an extra header above the list with "activity" and "rss" in it, let's get rid of that please, it looks unsightly."
- On running `tests/browser/*.mjs` in a fresh clone: "add this to docs please".
- With the qdb.us timing after deployment (2.37 s, 7.9 MB) and the note that the board's third pane appears only once the page has fully loaded.

Feedback items: none match (PF-20261030-F05 is activity filters, PF-20261030-B20 is Activity speed, done).

Authorization: maintainer in session; small fixes through a PR. Exclusions: the classic `/activity/` page keeps its heading; no change to which views offer a feed.

Pre-code check: one template, a few lines of CSS, one test assertion and a docs section; no server logic, schema or new state. Fits quickfix.

## Plan

Outcome and work type: application change plus docs.

1. Forte Activity shows no header bar above the list. The RSS link moves to the right end of the status bar (which already spreads its items to both ends) and keeps its `data-paned-activity-rss` hook, so the reader's per-view href and hiding still work. Access history (`view=security`) keeps its header: it carries the User Access link, the empty-state text and the policy notice, and `access_history.mjs` looks for its heading.
2. `CONTRIBUTING.md` gets a "Browser tests" subsection: `npm install` for `playwright-core`, `CHROMIUM_PATH`, why a global install alone fails, and which scripts need a running instance.
3. The forte_slim record gets the qdb.us timing after deployment and the late third pane, pointed at the next cycle.

Reuse decisions: the existing status bar and `data-paned-activity-rss` hook; one new class, `.paned-statusbar-link`, for a quiet link color, since the status bar had no links before.

Completion conditions: `/forte/activity/` in any ordinary folder shows the list directly under the toolbar with RSS in the status bar (hidden for Commits); Access history unchanged.

Concepts touched: none.

Verification plan: `LocalAppSmokeTest::testForteActivityOffersDefaultCategoriesAndEligibleRss` (now also checks there is no header and RSS follows the status count), `WriteApiSmokeTest` (Access history), browser scripts `forte_activity_parity`, `forte_activity_load_more_position`, `access_history`, `account_key_approval`, screenshots at 1280 and 390 px; for the docs, follow them in this clone.

Starting revision and branch: `ade2808` on `main`; branch `forte-followups`.
Planning commit: none by design (quickfix).

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Done report

Dated execution history:
- 2026-12-13: `forte_activity.php` renders the header only for Access history; the RSS link sits in the status bar. `forte.css` adds `.paned-statusbar-link`.
- 2026-12-13: `CONTRIBUTING.md` "Browser tests". Correction while writing it: the first draft said `npm ci`, which fails because the repository has no lockfile, and said no script needs a running instance; `docs_landing.mjs` and a few others do. Both fixed before commit.
- 2026-12-13: forte_slim record updated with the qdb.us numbers.
- 2026-12-13: The maintainer reported that the activity_load_more_position fix (#656) didn't work on zenmemes.com. zenmemes.com was still serving commit `1166fd7` (2026-12-12), from before #656 merged, and its `paned_activity_reader` asset (`eb119125dcd5`) is the pre-fix file. No code change; it needs a deploy.

Outcome: delivered as planned.

Verification:
- `./v3 test --smoke LocalAppSmokeTest::testForteActivityOffersDefaultCategoriesAndEligibleRss`: 524 passed; with `WriteApiSmokeTest`: 751 passed.
- Browser scripts `forte_activity_parity`, `forte_activity_load_more_position`, `access_history`, `account_key_approval`: pass.
- Screenshots of `/forte/activity/?view=thread` at 1280 and 390 px on a local site with 300 items: no header, list under the toolbar, RSS at the right of the status bar.
- Docs: `npm install` then `node tests/browser/forte_activity_parity.mjs` passes in this clone.
- Full suite not run.

Final review: template, CSS, one test, CONTRIBUTING, two plan records, plans index, ledger. Storage changes: none.

Debug: log written at `forte_activity_tidy_debug_log.md`.
