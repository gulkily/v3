# private_site_offline — debug log

## 2026-12-02T19:10Z — Step 1

*— Claude Opus 5.5 · 2026-12-02 UTC*

- Instructions used: AGENTS.md (staged cycle: approach needs the maintainer's choice), RAILSPIKE.md, step1_solution_assessment.md; `.railspike_debug_on` present.
- Essential: `templates/layout.php` omits `pwa_registration.js` when approved-members-only is on; `FrontController` skips snapshot and update serving on private sites; the worker's install fetches `/offline/reader/` with `credentials: "omit"` (401 on jetlaghq.com, confirmed with curl).
- Useful: the maintainer's `/offline/` health page output showed 0 registrations, which ruled out a slow install.
- Friction: the first diagnosis assumed zenmemes.com; the report's Page line has no host. Details should include the host.
- Missing: no feedback item matched in `docs/feedback/items/`.

## 2026-12-02T19:14Z — Step 2

*— Claude Opus 5.5 · 2026-12-02 UTC*

- Instructions used: step2_feature_description.md, implementation_standards (via AGENTS.md summary), approval commit gate (Step 1 committed as `f207d5b` on `plans/private-site-offline`).
- Essential: `Application.php` already allow-lists `/offline/`, `/offline/reader/` and `/offline/snapshot.sqlite3` for the private-site gate, but `FrontController` skips snapshot serving when approved-members-only is on.
- Useful: `PublicOfflineSnapshotBuilder` documents itself as public-only, which became a Step 2 risk.
- Friction: the sign-out question from Step 1 was approved without an answer; Step 2 assumes the recommended answer and says so.
