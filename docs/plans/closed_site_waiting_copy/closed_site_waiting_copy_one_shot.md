Cycle: `v3/closed_site_waiting_copy`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/closed_site_waiting_copy`; host ledger [closed_site_waiting_copy.md](../effort_ledger/closed_site_waiting_copy.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.03**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: the maintainer, https://zenmemes.com/threads/thread-20261209021911-e33f2859 (2026-12-09): signing in to jetlaghq, a closed invite-only site, lands on the Account page, which says "You can post now. Posts from this key show as pending until a member approves it." — "this is currently incorrect, i can't post anywhere, because this site is closed and invite-only, and someone has to approve me first."

Feedback item: [PF-20261209-B02](../../feedback/items/PF-20261209-B02.txt). Claimed in the item's thread (reply-20261209075710-c9a84b9f); zenmemes.com has no claims thread configured.

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-09): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Scope: the waiting line in `templates/pages/account_key.php`, the flag passed to it from `ComposeAndAccountKeyController::renderAccountKeyPage()`, tests, this record, the ledger, the index link and the item. Excluded: merge, deploy; the post's second wish, a place where a waiting key can write something (PF-20261209-F01); the Lobby page's wording.

Outcome and work type: copy fix. On a site with `FORUM_APPROVED_MEMBERS_ONLY` on, the Account page's waiting card says a member has to approve the key before it can post. Open sites keep today's line, which is true there.

Approach and risks:
- Chose: pass the flag into the template and pick the line on the server. The flag is site configuration, not viewer state, so the HTML stays static per site and the page still looks final on first paint.
- Considered: also linking `/lobby/` from the line (Claude's reply in the thread). Rejected: the Lobby says only "Approval pending.", which the card's "Waiting for approval" badge already says, and AGENTS.md prefers less text.
- Risk: none beyond the copy; the `data-account-when="waiting"` hook stays, so the state script is unchanged.

Reuse decisions: `FeatureFlagRegistry::APPROVED_MEMBERS_ONLY` through `routeServices->featureFlags()`, as `keyLossTestEnabled` already does in the same method; the existing waiting paragraph and its hook. No new component.

Completion conditions: on a closed site, a signed-in waiting key's Account page no longer says "You can post now" and says a member must approve the key first; on an open site the line is unchanged. Recovery: revert the commit.

Concepts touched: none.

Verification and recovery plan: a template test rendering both flag values, the smoke set, and a headless Chromium look at the waiting card on a local server with the flag on, at phone width. Full suite not run.

Starting revisions and branch: `fix/closed-site-waiting-copy` from `origin/main` `edf2e45`.

Planning commit: `75a50f9`.

Dated execution history:
- 2026-12-09: claimed in the item's thread (reply-20261209075710-c9a84b9f), planned, implemented. `./v3 feedback check` failed on `origin/main` because PF-20261208-B01 had free-text `Evidence`; this branch carries the same corrected file as the 2026-12-09 triage PR, byte for byte, so the two merge cleanly there.

Study history:
- 2026-12-09 UTC, intake and closeout, scope v1. Projected 0.03, retrospective 0.03, R1/P2, single exposed Claude rater. Active work time not measured. Maintainer fit judgment pending.

Outcome: with `FORUM_APPROVED_MEMBERS_ONLY` on, a waiting key's Account card reads "A member needs to approve this key before you can post." next to its "Waiting for approval" badge. Open sites are unchanged.

Verification:
- `./v3 test --smoke AccountKeyPageHooksTest AccountPathTest`: 517 run, 517 passed, including the new `testWaitingLineFollowsTheMembersOnlyFlag` (flag unset, off and on).
- Replay of the report: a scratch copy of `tests/browser/account_states.mjs` with the flag on, headless Chromium at 390 px. The waiting key shows the new line, "You can post now" is absent, no page errors. Scratch script not committed.
- `tests/browser/account_states.mjs` (open site) passes unchanged.
- `php -l`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: production (jetlaghq) until merged and deployed; other themes (no markup structure or CSS changed). Full suite not run.

Follow-ups: PF-20261209-F01 (a waiting key can leave a note for approvers).

Debug: [debug log](closed_site_waiting_copy_debug_log.md).

Commit/merge/publication status: completion commit pending at the time of writing (see the PR); not merged or deployed.

*Claude, 2026-12-09 UTC*
