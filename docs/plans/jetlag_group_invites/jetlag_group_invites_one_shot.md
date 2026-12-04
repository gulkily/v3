# JetLAG HQ group invite links

Cycle: `v3/jetlag_group_invites`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows: [jetlag_full_text](../jetlag_full_text/jetlag_full_text_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_group_invites_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_group_invites.md)

Extended estimates: disabled

**Cycle estimate: 0.15 (intake)**

Status: planned; next permitted action: implementation.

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

Planning commit: pending.

## Dated execution history

- 2026-12-04: record written.

## Study history

- 2026-12-04 UTC, intake: **0.15**. Claude, single exposed rater (intake after reading issuance and the invitation API).

Attribution: Claude · 2026-12-04 UTC · Model: claude-opus-5-5
