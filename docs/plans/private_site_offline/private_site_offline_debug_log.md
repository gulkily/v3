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

## 2026-12-02T21:05Z — Step 3

*— Claude Opus 5.5 · 2026-12-02 UTC*

- Instructions used: step3 before/do/after; Step 2 committed as `3037f8c`.
- Essential: `PublicOfflineSnapshotBuilder` reads only listed, unhidden board posts, so a private site can reuse it; the static root is `state/static_html_*`, outside `public/`.
- Useful: `Application::membersOnlyRequestAllowed()` already lists `/offline/snapshot.sqlite3`, but no Application route serves it; that explains the 403 the phone saw.
- Friction: the worker and `offline_health.js` both fetch the reader with `credentials: "omit"`, so the health page's 401 was the cookie being dropped, not the member being unapproved.
