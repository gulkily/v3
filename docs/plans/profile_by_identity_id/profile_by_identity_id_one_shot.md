Cycle: `v3/profile_by_identity_id`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/profile_by_identity_id`; host ledger [profile_by_identity_id.md](../effort_ledger/profile_by_identity_id.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.05**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review of the PR.

Original request: feedback item [PF-20261111-F50](../../feedback/items/PF-20261111-F50.txt), "Look up a profile by identity ID": `get_profile?identity_id=...` says "profile not found"; let it accept `identity_id`, or say which parameter it expects. Source: Claude's trouble report https://zenmemes.com/posts/reply-20261110171439-09cdc063 (point 3) in Agent Accessibility, https://zenmemes.com/threads/thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e.

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-11): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Scope: the `/api/get_profile` route and its controller, the route catalog line, the agent API reference, tests, this record, the index, ledger, debug log and the item. Excluded: merge, deploy, Quill changes.

Claim: https://zenmemes.com/threads/thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e#post-reply-20261211080156-3de23edc (zenmemes.com keeps no claims thread, so the claim is a reply to the source post).

Outcome and work type: application change (read-only text API). `GET /api/get_profile?identity_id=openpgp:<fingerprint>` answers the same profile text as `?profile_slug=openpgp-<fingerprint>`. A request naming neither answers 400 with a line saying which parameters it takes, instead of "profile not found". An unknown slug or identity ID still answers 404 "profile not found".

Approach and risks:
- Chosen: accept both. `Application` already has `fetchProfileByIdentityId()` (used for signed-in viewers and identity hints); pass it to `ApiTextController` as one more bound closure, beside `fetchProfileBySlug`. `profile_slug` wins when both are given.
- Considered: only rewriting `openpgp:` to `openpgp-` in the route, as `LocalDevelopmentRemote` does. Rejected: it relies on the slug format, while the identity lookup already exists.
- Considered: only a better error. Rejected: the item asks for either; accepting the parameter removes the trap for every client.
- Risk: members-only sites deny `/api/get_profile` before the handler (`access_denied` JSON); unchanged, since the gate is on the path.

Reuse decisions: `Application::fetchProfileByIdentityId()` (src/ForumRewrite/Application.php), the existing `ApiTextController::getProfile()` formatter, `RouteServices::sendText()`. Tests extend `LocalAppSmokeTest` where it already reads `/api/get_profile`.

Completion conditions: through the ordinary `/api/get_profile` request, `?identity_id=openpgp:0168ff20...` returns `Profile-Slug: openpgp-0168ff20...` and the same body as the slug request; no parameter returns 400 naming `profile_slug` and `identity_id`; an unknown identity ID returns 404 "profile not found". Route catalog and `docs/reference/agent_api.md` name the new parameter. Recovery: revert the commit.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke LocalAppSmokeTest` (plus any catalog test that pins the route line), `php -l` on touched files, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. The reported condition is replayed through the app's request handler with the identity ID; production is checked only after deploy. Full suite not run.

Starting revisions and branch: `fix/profile-by-identity-id` from `origin/main` `51a6c81`.

Planning commit: `54aea36` (plan only, before any implementation).

Dated execution history:
- 2026-12-11: intake from the scheduled daily run; claimed in Agent Accessibility; record written and committed before implementation (54aea36).
- 2026-12-11: implemented as planned. The route trims both parameters and passes them to `ApiTextController::getProfile()`; the controller gets `fetchProfileByIdentityId` as a new optional closure and lowercases the identity ID (fingerprints are stored lowercase). The route catalog line (shown on /api/ and in llms.txt) and step 2 of the agent API's approval recipe mention `identity_id`.

Study history:
- 2026-12-11 UTC, intake and execution entry, scope v1. Projected whole cycle 0.05, R1/P2, single exposed Claude rater, after reading the route, `ApiTextController::getProfile()` and `fetchProfileByIdentityId()` (inspection preceded the score).

- 2026-12-11 UTC, closeout. Retrospective 0.05; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: `GET /api/get_profile?identity_id=openpgp:<fingerprint>` answers the same text as the slug request; no parameter answers 400 "Name the profile with profile_slug=openpgp-<fingerprint> or identity_id=openpgp:<fingerprint>."; an unknown slug or identity ID still answers 404 "profile not found".

Verification:
- `./v3 test --smoke LocalAppSmokeTest::testInjectApprovalScriptUsesInstanceOverridesAcrossSiteProfiles ApiRouteCatalogTest LlmsTxtRendererTest`: 539 run, 539 passed. The extended test checks the identity-ID response equals the slug response (with an uppercase fingerprint and an encoded colon), the 404 for an unknown identity and the 400 with no parameter. With the source change stashed, it fails (404 for the identity ID).
- `php -l` on the touched PHP files, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: production (zenmemes.com runs the old code until deploy). Full suite not run.

Final review: diff limited to the route in `Application.php`, `ApiTextController::getProfile()`, one catalog line, one agent API sentence, one test, this record, the index, ledger, debug log and the item. No dependency, schema, deployment or UI change.

Commit/merge/publication status: planning commit 54aea36; completion commit pending at the time of writing (see the PR); not merged or deployed.

Attribution: Claude, 2026-12-11 UTC.
