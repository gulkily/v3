# private_site_offline — debug log

## 2026-12-02T19:10Z — Step 1

*— Claude Opus 5.5 · 2026-12-02 UTC*

- Instructions used: AGENTS.md (staged cycle: approach needs the maintainer's choice), RAILSPIKE.md, step1_solution_assessment.md; `.railspike_debug_on` present.
- Essential: `templates/layout.php` omits `pwa_registration.js` when approved-members-only is on; `FrontController` skips snapshot and update serving on private sites; the worker's install fetches `/offline/reader/` with `credentials: "omit"` (401 on jetlaghq.com, confirmed with curl).
- Useful: the maintainer's `/offline/` health page output showed 0 registrations, which ruled out a slow install.
- Friction: the first diagnosis assumed zenmemes.com; the report's Page line has no host. Details should include the host.
- Missing: no feedback item matched in `docs/feedback/items/`.
