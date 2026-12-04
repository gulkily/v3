# JetLAG HQ group invite links

Cycle: `v3/jetlag_group_invites`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows: [jetlag_full_text](../jetlag_full_text/jetlag_full_text_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_group_invites_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_group_invites.md)

Extended estimates: disabled

**Cycle estimate: 0.15 (intake)**

Status: implemented and verified locally; PR opened; next permitted action: maintainer review.

## Original request

2026-12-03, in chat: "how can we make invites easier to share with everyone?" then "the main issue is the redemption limit of 1". Claude proposed a people-count choice on Generate invite for operators only, 30 days. 2026-12-04, reply: "any approved user can make a link. the link lasts for 30*12 days (1 year). don't add another field, generate the links with 25 redemptions by default. make this a setting just for the jetlag site for now."

Feedback items: none match.

## Authorization

One-shot through an open PR, as for the previous JetLAG cycles. Excluded: other profiles' invites, the agent connect flow, merge and deployment.

## Outcome and work type

Application change. On JetLAG HQ, every link made on Generate invite works for up to 25 people and lasts 360 days. Any approved member can make one (as today). No new field. Other sites keep one person, 30 days.

Allowed paths: `SiteProfileRegistry`, `LobbyController::invitation()`, `templates/pages/invites.php`, `public/assets/invite_issuance.js`, their tests, `docs/concepts/site_profile.md`, `docs/concepts/invitation_lifecycle.md`, this folder, the plans index and the ledger.

## Approach and risks

- Two optional profile settings, `inviteMaxRedemptions` (1–1000, default 1) and `inviteDays` (1–3650, default 30); jetlag sets 25 and 360.
- The page passes them as data attributes; `invite_issuance.js` sends `max_redemptions` to `/api/prepare_invitation` (already accepted and signed into `Max-Redemptions`) and sets `expires_at` from the days. The server already enforces 1–1000 and any future expiry; the ledger already counts distinct keys under the write lock.
- Copy: the "share it only with the intended recipient" line and "valid 30 days" caption come from the settings ("up to 25 people · valid 1 year").
- Risk: a 25-use, one-year bearer link spreads further than meant. Accepted by the maintainer; Revoke closes unused capacity and keeps earlier joins.
- `connect_agent.js` also issues invites; it keeps its own one-person default (not in scope).

## Reuse decisions

Max-Redemptions record field, `prepareInvitation` API, `InvitationLedger` counting and Lobby redemption: all existing (see `docs/concepts/invitation_lifecycle.md`). Only the browser issuance stops hard-coding one person and 30 days.

## Completion conditions

On jetlag, a link from Generate invite carries `Max-Redemptions: 25` and an expiry ~360 days out; the page says so. Other profiles unchanged. Release condition: an open PR.

Concepts touched: site profile (two settings), invitation lifecycle ("browser issuance remains single-use" changes).

## Verification and recovery plan

`./v3 test --smoke` plus `SiteProfileRegistryTest` and the invitation tests that cover browser issuance and multi-use acceptance; browser check of the invites page script sending the fields. Full suite not run. Recovery: remove the settings.

Starting revisions and branch: `origin/main` `86f80b367`; branch `feat/jetlag-group-invites`.

Planning commit: `1803dfc71`.

## Dated execution history

- 2026-12-04: record written; planning commit `1803dfc71`.
- 2026-12-04: `SiteProfileRegistry` gains `inviteMaxRedemptions` (1–1000) and `inviteDays` (1–3650), validated; jetlag sets 25 and 360. `LobbyController::invitation()` passes them; `invites.php` puts them on the page as data attributes and words the intro and QR caption from them ("up to 25 people · valid 1 year"; single-person sites keep today's text). `invite_issuance.js` sends `max_redemptions` when above 1 and the expiry from the days; the "QR unavailable" message names the validity.
- 2026-12-04, correction: the test harness's page root has no `dataset`; the script reads the settings through `root.dataset || {}`.
- 2026-12-04: `InvitationIssuanceTest` had a source check for the literal "Scan to join · valid 30 days"; it now checks the caption start, and a new render test checks both wordings.

## Verification

- `tests/browser/invitation_issuance.cjs`: default page sends no `max_redemptions` and a 30-day expiry (existing); new group case sends `max_redemptions=25` and a 360-day expiry.
- New `InvitationIssuanceTest::testInvitePageStatesTheSiteGroupLinkSettings` (one-person and 25-person wording, data attributes); `SiteProfileRegistryTest` covers the two settings and their validation.
- Server path (prepare with `max_redemptions`, signing, capped acceptance) already covered by `WriteApiSmokeTest` and `tests/browser/invite_multi_redemption.mjs`; unchanged.
- `./v3 test --smoke InvitationIssuanceTest SiteProfileRegistryTest WriteApiSmokeTest ApprovalAcceptanceTest`: 762 run, 761 passed; the one failure was the literal-caption source check above, fixed; `./v3 test InvitationIssuanceTest SiteProfileRegistryTest` then 30 of 30. Full suite not run.
- Not verified: issuing a real link in a browser on jetlaghq.com (needs an approved member key); seeing the "uses left" count, which the page doesn't show today.

## Outcome

Delivered: on JetLAG HQ every Generate invite link admits up to 25 people and lasts 360 days, with the page saying so; any approved member can make one, as before. Other sites unchanged. Revoke still closes a link's unused places.

## Final review

Diff within the allowed paths; no new field or component; the server's existing limits and counting are reused. Concept entries updated. `git diff --check` clean.

Commit/merge/publication status: completion commit and PR from `feat/jetlag-group-invites`.

## Study history

- 2026-12-04 UTC, intake: **0.15**. Claude, single exposed rater (intake after reading issuance and the invitation API).
- 2026-12-04 UTC, closeout: **0.15**.

Attribution: Claude · 2026-12-04 UTC · Model: claude-opus-5-5
