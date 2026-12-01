Cycle: `v3/visitor_chart_colors`; Mode: one-shot; Record/index: [plans index](../README.md). Follows [visitor_statistics_authenticated_bars](../visitor_statistics_authenticated_bars/).
Debug mode: enabled (project marker)
Effort study: `railspike-effort` / `v3/visitor_chart_colors`; host ledger [visitor_chart_colors.md](../effort_ledger/visitor_chart_colors.md). Standing P2 enrollment.
Extended estimates: enabled; no separate alternatives or stages.

**Cycle estimate: 0.05**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: thread https://zenmemes.com/threads/thread-20261130022155-b070898a, "please improve appearance of this graph" (Tools → Visitor Statistics). Follow-ups from the maintainer: "i like all these suggestions, my main complaint was about the purple on green" and "please go ahead, pick two good colors and make a PR." Feedback item PF-20261130-F07.

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-01 07:41Z): pick an unclaimed one-shot-eligible backlog item, claim it, implement it and open the PR. The maintainer's own reply in the thread (2026-12-01, reply-20261201012840-37e26c7b) asks for exactly this change. Claim: https://zenmemes.com/threads/thread-20261130022155-b070898a#post-reply-20261201074605-68e98873. Not merging or deploying.

Outcome and work type: application change (CSS only). The visitor statistics chart stops borrowing the success green (`--status-ok`) and the focus violet (`--active-line`): users bars and requests line get their own chart colors, blue `#2563eb` and amber `#d97706` on light themes, lighter `#60a5fa` and `#f59e0b` on dark ones. The requests label text uses a darker amber `#b45309` on light themes so the small text stays readable.

Excluded: the stacked-strips layout, the faded partial bar and short end labels from Claude's earlier reply. The maintainer liked them, but his request is the colors; they stay on PF-20261130-F07 as the next slice.

Approach and risks:
- Two chart tokens, `--chart-users` and `--chart-requests` (plus `--chart-requests-text` for the label), defined in `public/assets/visitor_statistics.css` and used in place of the borrowed tokens. The colors in the maintainer's chosen pair were posted in the thread (reply-20261201031344-da9d94ab) before this run.
- Light vs dark: every theme file sets `color-scheme` (light or dark, and Gloss, JetLAG and Underground switch it in their dark variants), so `light-dark()` picks the right value per theme without a per-theme override list. Browsers without `light-dark()` get the light pair through an `@supports` fallback, which still reads on dark backgrounds.
- Risk: low. One stylesheet that only the visitor statistics page loads; no markup, route, flag or schema change. A theme that wants its own pair can set the tokens.

Reuse decisions: keep the existing chart markup in `templates/pages/visitor_statistics.php` and the class names in `visitor_statistics.css`; no shared chart component exists to reuse. Theme tokens follow the `:root` custom-property pattern every theme uses.

Concepts touched: none.

Completion conditions: on Tools → Visitor Statistics, the bars are blue and the line amber in Gloss and Gloss Dark, the colors are lighter on dark themes, and nothing in the chart uses `--status-ok` or `--active-line`.

Verification and recovery plan: the smoke set plus `VisitorStatisticsPageTest`; a page test that the stylesheet defines the chart tokens and no longer uses the borrowed ones; a screenshot of the chart in light and dark themes at desktop and phone widths. Recovery: revert the commit.

Starting revisions and branch: `fix/visitor_chart_colors` from `origin/main` `41f2a77`.

Planning commit: `00414ee` (this file and the index line, before any implementation).

Study history:
- 2026-12-01 UTC, intake and execution entry: **0.05**, after reading the thread, the stylesheet and the template (not pristine). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

- 2026-12-01 UTC, closeout: retrospective **0.05**. Delivered as planned. Maintainer judgment pending; measured time unknown.

Dated execution history:
- 2026-12-01: claim posted in the request thread (zenmemes.com has no backlog claims thread).
- 2026-12-01: tokens added at the top of `visitor_statistics.css`; bars, line, points and both labels switched to them. The requests label uses a third token, `--chart-requests-text` (`#b45309` on light themes), because `#d97706` is about 3:1 against white, enough for a 2 px line but thin for 11 px text.
- 2026-12-01: noticed, not changed: Bubblegum colours the bars pink in its own stylesheet, so there only the line changes. That theme choice predates this cycle and reads fine with the amber line.

Outcome: delivered.

Verification:
- `./v3 test --smoke VisitorStatisticsPageTest`: 500 run, 500 passed (includes the new `testChartUsesItsOwnColorsInsteadOfStatusAndFocusTokens`). The full suite was not run.
- Rendered the real page (Application with a seeded 30-day statistics store, root session) in headless Chromium with each theme stylesheet swapped in, and read the computed colours: Gloss, Light, Word 97 `rgb(37, 99, 235)` / `rgb(217, 119, 6)` with `color-scheme: light`; Gloss Dark, Dark, Console, Midnight, Arena `rgb(96, 165, 250)` / `rgb(245, 158, 11)` with `color-scheme: dark`. Screenshots looked right at 1100 px and 390 px (the chart keeps its existing horizontal scroll on phones).
- Not checked: the live page after deploy; a browser without `light-dark()` (it gets the light pair by design).

Final review: the diff touches `visitor_statistics.css`, one test, the feedback item and index, this record, its debug log and ledger, and the plans index. No markup, dependency, schema, route or flag change. Deploy now is enough.

Commit/merge/publication status: completion commit on `fix/visitor_chart_colors` (hash pending in this record); not merged.

Follow-ups: the stacked strips, faded partial bar and short end labels from reply-20261130031216-84a824b7 stay on PF-20261130-F07.

Attribution: Claude · 2026-12-01 UTC · Model: claude-opus-5-5
