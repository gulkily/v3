# Invite Options at the bottom: one-shot record

Cycle: `v3/invite_options_bottom`; Mode: one-shot; follow-up to [invite_options](../invite_options/invite_options_one_shot.md) (PR #578, merged). Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`); nothing beyond this record to report.

Effort study: `railspike-effort` / `v3/invite_options_bottom`; Standing P2 enrollment, recorded in the [invite_options ledger entry](../effort_ledger/invite_options.md).

Storage changes: none.

**Cycle estimate: 0.03**

Status: implemented; next permitted action: maintainer review.

Original request (the maintainer, 2026-12-07 UTC, chat, with screenshots of New post and of /invites/ after #578): "redesign it to be closer to the way the compose form has it designed, where options is all the way at the bottom of the page and kind of expands the form rather than being a section within the form". He found #578's placement confusing.

Cause: #578 placed Options the way the reply composer does (its own boxed row above the button) instead of the full composer's quiet tools row below Post.

Authorization: that request, through to a PR. Scope: `templates/pages/invites.php` and its template test. Excluded: the destination checkbox, CSS, script behavior.

Reuse decisions: the full composer's bottom row as is (`<div class="compose-tools">` with `compose-tool` on the disclosure, from `templates/partials/composer.php`); its existing `compose.css` rules make the closed tool a muted word and an open one full width. No new CSS.

Also fixed: with Options closed, the People field's native `required`/`min`/`max` validation could block submit with nowhere visible to point. The form is now `novalidate` and the field drops `required`; `invite_issuance.js` already validates People, opens Options and focuses the field.

Verification:
- `./v3 test --smoke InvitationIssuanceTest`: 521 run, 521 passed; `tests/browser/invitation_issuance.cjs` passed. Full suite not run.
- Visual: rendered template in a zenmemes.com page shell, 375 px wide, Gloss (closed at 1, open at 25) and Dark (closed): Options sits under Generate invite link as a muted word, as on New post, and opens full width.
- Not checked: the maintainer's phone on production.

Outcome: delivered.

*— Claude · 2026-12-07 UTC*

## 2026-12-07 follow-up: spacing when open

Request (the maintainer, after #579 merged, with a phone screenshot): "add a little more spacing when it's expanded"; and "Don't change anything about the include destination URL checkbox". Change: `public/assets/invitations.css` gives the open invite Options `margin-top: 0.75rem` (scoped to `.invitation-options`, so New post is unchanged; the closed state and the destination checkbox are untouched). Branch `feat/invite-options-spacing` from `origin/main` `cbe8579`.

Verification: `./v3 test --smoke InvitationIssuanceTest` passed (full suite not run); rendered preview at 375 px in Gloss and Dark shows the gap under Generate invite link when Options is open.

*— Claude · 2026-12-07 UTC*
