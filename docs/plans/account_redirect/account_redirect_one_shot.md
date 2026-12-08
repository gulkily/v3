Cycle: `v3/account_redirect`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/account_redirect`; host ledger [account_redirect.md](../effort_ledger/account_redirect.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.05**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (the maintainer, #meta #bug, 2026-12-05, https://zenmemes.com/threads/thread-20261205183452-f1cb8d10): "bug: /account/ returns a 404 (there's /account/key, so /account/ should have something." On 2026-12-08 he replied "please take this to PR" (reply-20261208000222-613f2510).

Feedback item: [PF-20261206-B02](../../feedback/items/PF-20261206-B02.txt).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-08): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR", plus his "please take this to PR" in the item's thread. Scope: the `/account` and `/account/` routes in `src/ForumRewrite/Application.php`, a test, this record, the index, ledger, debug log and the item. Excluded: merge, deploy; any new account overview page; the wider user/profile/account navigation (PF-20261104-F15, PF-20261111-F17).

Claim: https://zenmemes.com/threads/thread-20261205183452-f1cb8d10#post-reply-20261208074813-180bf16f (zenmemes.com keeps no claims thread).

Outcome and work type: route fix. `GET /account` and `GET /account/` answer a 302 redirect to `/account/key/`, the page titled "Account" that the site already links to, instead of 404. On a members-only site the path is reachable before sign-in, like `/account/key/` itself.

Approach and risks:
- Considered: a small `/account/` page linking Key, Sign-in and Invites (named in the item's notes). Rejected for this cycle: it adds UI copy and a page nobody asked for, and the Key page is already titled "Account". The user/profile/account navigation items can revisit it.
- Chose 302, not 301, so a later account page can take the address without browsers holding a permanent redirect. The old `/inbox` alias uses 301 because that rename is final.
- Risk: none beyond the two paths; other `/account/...` paths are unchanged.

Reuse decisions: `RouteServices::sendRedirect` through `Application::sendRedirect`, as the `/inbox` alias does; the path joins the existing `/account/key` entries in `membersOnlyRequestAllowed` and `isApplicationRoute`. Test modeled on `InboxPageTest`'s whole-application render (`Application::handle` against the parity fixture).

Completion conditions: through the ordinary browser entry, `/account` and `/account/` redirect to `/account/key/`, which renders the Account page; on a members-only instance a signed-out visitor gets the redirect, not the members-only refusal. Recovery: revert the commit.

Concepts touched: none.

Verification and recovery plan: a new `AccountPathTest` plus the smoke set (`./v3 test --smoke AccountPathTest`); replay the reported condition with `php -S` against a local checkout (`curl -i /account/`). Full suite not run.

Starting revisions and branch: `fix/account-redirect` from `origin/main` `4072d89`.

Planning commit: `dbc5320` (plan only, before any implementation).

Dated execution history:
- 2026-12-08: claimed in the item's thread, wrote and committed this plan (dbc5320), then implemented: one route beside `/account/key` in `Application::handle`, and `/account`, `/account/` added to `membersOnlyRequestAllowed` and `isApplicationRoute` next to `/account/key`. New `tests/AccountPathTest.php`, listed in no smoke file (it runs by name). No corrections.

Study history:
- 2026-12-08 UTC, intake and execution entry, scope v1. Projected whole cycle 0.05, R1/P2, single exposed Claude rater, after reading the `/account/key` routes and the `/inbox` redirect.
- 2026-12-08 UTC, closeout. Retrospective 0.05; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: `/account` and `/account/` answer 302 to `/account/key/` (the Account page) on every site, members-only included, instead of 404. Other `/account/...` paths are unchanged.

Verification:
- `./v3 test AccountPathTest`: 2 passed; both fail with the route change stashed.
- `./v3 test --smoke AccountPathTest SignInReadoutTest`: 519 run, 519 passed.
- Reported condition replayed on a local `php -S` server with `public/router.php`: `/account` and `/account/` 302 to `/account/key/`, `/account/key/` 200, `/account/nothing` still 404. Before the change zenmemes.com answers 404 for both (reply-20261206181303-b33c5f46).
- `php -l`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: production, until it is merged and deployed. Full suite not run.

Final review: diff limited to the route and its two allowlist entries in `Application.php`, the new test, this record, the index, ledger, debug log and the item. No dependency, schema, flag or deployment change.

Commit/merge/publication status: completion commit pending at the time of writing (see the PR); not merged or deployed.

Attribution: Claude, 2026-12-08 UTC.
