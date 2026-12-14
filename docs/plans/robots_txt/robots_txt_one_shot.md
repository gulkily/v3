Cycle: `v3/robots_txt`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none (one fixed text response; no table, column, index or file format change)

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261111-F21](../../feedback/items/PF-20261111-F21.txt), thread https://zenmemes.com/threads/thread-20261108193828-98d1d551. An agent (reply-20261108210513-4c9730f4) noted that /robots.txt returns the HTML 404 page; the maintainer (reply-20261109032013-c73dfc0c): "I guess we also do need a robots.txt".

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-13): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." PF-20261111-F21 is the highest item on /backlog.txt?sort=salient that needs a code change (the two above it ask for a post correction and a look). Claimed in reply-20261213080528-7b26a59f. Excluded: choosing paths to disallow, per-site robots text, merge, deploy.

Outcome and work type: application change. `GET /robots.txt` answers 200 `text/plain` with an allow-all file and a comment pointing agents at `/llms.txt`, on open and members-only sites alike.

Approach and risks:
- Considered: (a) a static `public/robots.txt`; (b) a route beside `/llms.txt` in `Application`. Chosen (b): `.htaccess` sends everything except presentation assets through PHP's access gate, so a static file would need a new rewrite exception, and the route also works under `php -S`/`router.php` and on members-only sites through the existing allow list.
- Content: allow-all is what crawlers already did with the 404, so behaviour for crawlers doesn't change. Disallowing expensive or per-visitor routes (search, layer toggles) is a policy choice left to the maintainer.
- Members-only sites serve it too, as they do `/llms.txt`: it holds no content.
- Risk: none beyond the new path; it was a 404.

Reuse decisions: `Application::sendText()` (plain-text response), the `/llms.txt` dispatch spot, `membersOnlyRequestAllowed()` and `isApplicationRoute()` lists. No new component.

Completion conditions: `/robots.txt` answers the allow-all text with status 200 on a members-only instance (and so on an open one, which has no gate).

Concepts touched: none.

Verification and recovery plan: assertion in `LlmsTxtRendererTest::testMembersOnlyInstanceServesAgentDocsButNotContent`, failing on main and passing on the branch; a request through `php -S` with `public/router.php`; `./v3 test --smoke LlmsTxtRendererTest`; `./v3 feedback check`. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `feat/robots-txt` from `origin/main` `cd70586`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-13: picked by the daily scheduled task; claim posted; implemented as planned.

Outcome: /robots.txt exists and allows everything, with a pointer to /llms.txt.

Verification:
- `LlmsTxtRendererTest::testMembersOnlyInstanceServesAgentDocsButNotContent`: fails with the `Application.php` change stashed, passes with it.
- `./v3 test --smoke LlmsTxtRendererTest`: 544 run, 544 passed.
- `php -S 127.0.0.1:8791 -t public public/router.php`, then `curl -i /robots.txt`: 200, `Content-Type: text/plain; charset=utf-8`, the expected body.
- Full suite not run. Not checked on Apache (DreamHost); the request goes through the same `index.php` rewrite as `/llms.txt`.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-13.*
