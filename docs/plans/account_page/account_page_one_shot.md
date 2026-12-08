Cycle: `v3/account_page`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/account_page`; host ledger [account_page.md](../effort_ledger/account_page.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.05**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: the maintainer on merged PR #588 (2026-12-08, https://github.com/gulkily/v3/pull/588#issuecomment-7527348828): "this is better than a 404, but it is not ideal that we're redirecting it instead of displaying something on the page. please come up with a better solution". Follow-up to [account_redirect](../account_redirect/account_redirect_one_shot.md).

Feedback item: [PF-20261206-B02](../../feedback/items/PF-20261206-B02.txt).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-08) carried PF-20261206-B02 to PR #588; AGENTS.md "Follow-up changes after a PR" sends his feedback on a merged PR to a new branch from `origin/main` and a new PR. Scope: the `/account` routes, the sign-in recovery exemption in `auth_navigation.js`, the usage-log page name, the test, this record and the item. Excluded: merge, deploy; moving links, nav and icons from `/account/key/` to `/account/`; a separate account overview page.

Outcome and work type: route fix. `/account` and `/account/` show the Account page itself (200), the same page as `/account/key/`, instead of redirecting. POST works there too, because the page's "Link a public key" form posts to its own address. `/account/key/` keeps working and stays the address the nav links to.

Approach and risks:
- Chose: serve the existing Account page at `/account/`. It is what the redirect led to, so nothing new to design or explain.
- Considered: making `/account/` the one address and pointing the nav, links, scripts and nav icon CSS (every icon set) at it, with `/account/key/` kept as an alias. Left as a follow-up: it touches the nav icons in seven themes and several scripts for no visible change.
- Considered: a small account overview page linking Key, Sign-in and Invites. Rejected: a new page and new copy nobody asked for.
- Risk: two addresses serve the same page. Acceptable; both are the same controller call.

Reuse decisions: `ComposeAndAccountKeyController::accountKey()` and `submitAccountKey()` unchanged; the routes in `Application::handle` and the existing allowlist entries from account_redirect; `isRecoveryExempt` in `auth_navigation.js` gets `/account` beside `/account/key`; `UsageNames::PAGES` gets `/account`.

Completion conditions: in a browser, `/account/` shows the Account page at that address with Account active in the nav, signed out and on a members-only site; POST from its form is handled like `/account/key/`. Recovery: revert the commit.

Concepts touched: none.

Verification and recovery plan: `AccountPathTest` (rewritten), the smoke set, and a headless Chromium look at `/account/` on a local `php -S` server. Full suite not run.

Starting revisions and branch: `fix/account-page` from `origin/main` `ee9bef9`.

Planning commit: none separate; the change is small and the plan is written with it.

Dated execution history:
- 2026-12-08: implemented after the maintainer's comment on #588. Correction during testing: the page's "Link a public key" form has no action, so POST `/account/` needed the POST route too.

Study history:
- 2026-12-08 UTC, intake and closeout, scope v1. Projected 0.05, retrospective 0.05, R1/P2, single exposed Claude rater. Active work time not measured. Maintainer fit judgment pending.

Outcome: `/account` and `/account/` answer 200 with the Account page, GET and POST, members-only sites included. No redirect.

Verification:
- `./v3 test AccountPathTest`: 2 passed; both fail on `origin/main` (302).
- `./v3 test --smoke AccountPathTest UsageNamesTest`: 509 run, 509 passed.
- Headless Chromium at 390 px on a local `php -S` server: `/account/` answers 200 at that address, title "Account", Account active in the bottom bar, no console errors; `/account/key/` unchanged.
- `php -l`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: production, until merged and deployed; other themes (no markup or CSS changed). Full suite not run.

Commit/merge/publication status: completion commit pending at the time of writing (see the PR); not merged or deployed.

Attribution: Claude, 2026-12-08 UTC.
