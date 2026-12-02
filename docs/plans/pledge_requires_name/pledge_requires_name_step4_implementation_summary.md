> **Feature plan:** [Step 1](./pledge_requires_name_step1_solution_assessment.md) · [Step 2](./pledge_requires_name_step2_feature_description.md) · [Step 3](./pledge_requires_name_step3_development_plan.md) · [Step 4](./pledge_requires_name_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./pledge_requires_name_debug_log.md)), inherited from Step 3.

Effort study: `railspike-effort` / `v3/pledge_requires_name`; ledger `../effort_ledger/pledge_requires_name.md` (written at closeout). Standing P2 enrollment.

Extended estimates: enabled

Status: three stages complete on `feat/pledge-requires-name` from `5c3d875`. Planning commit `b8fcc52`. Release check pending.

**Cycle estimate: 0.30**

Step 4 entry: the Step 3 projection of 0.30 is reaffirmed, unchanged, before implementation. Claude, 2026-12-02 UTC.

# Step 4: Implementation Summary — Pledging needs a username

## Stage 1 - The Username field and claim-then-post

**Original estimate: 0.15**

**Retrospective: 0.18**

- Changes:
  - `reply_form.php` (pledge placement): a `Username` field (`name="pledge_username"`, `autocomplete="username"`, `data-role="pledge-username"`) after the amount, and the line "Pledging needs JavaScript." Both are only in pledge forms.
  - `site.css`: the field is hidden before paint for a named browser (`:root[data-viewer-named]`, the guest note's existing marker). The pledge form drops "Posting as guest". Without script the form shows the line and hides Post pledge and the field.
  - `layout.php`: the head script marks `data-script` on the root before paint. Step 3 planned a `<noscript>` style instead, but browser automation with script turned off still parses `<noscript>` as text, so it could not be verified; a marker set by the head script is checkable and paints final either way.
  - `browser_signing.js`: `saveRegisteredName` on `window.__forumBrowserIdentity`.
  - `pledge_field.js`: a capture-phase submit listener on the document runs before the composer's own. For an unnamed browser it holds the post, claims the typed username (`saveRegisteredName`, which makes a key if there is none), marks `data-viewer-named`, and resubmits with the same button. Empty: "Type a username first." A username the rules don't allow: their message. Any other failure: "Couldn't save your username. Your pledge is still here; press Post pledge to try again." with a closed Details disclosure (step, error, wait, online state, browser) and Copy, per CONTRIBUTING's error messages. The claim times out at 30 s with a named message.
- Verification:
  - `SupportPageTest::testPledgeFormsAskForAUsernameAndTheReplyFormDoesNot`: the field and the line are in the pledge form on `/support/` and on the thread, and not in the thread's reply form.
  - The Key Risk (the pledge sent before the claim) was checked first in a fresh browser: the pledge landed under the new username, not "guest" (Stage 2's first case).
  - `./v3 test --smoke SupportPageTest SupportWallTest PledgeCampaignTest`: 535 of 535 pass. `AppNavigationPlacementTest BrowserSigningNormalizationTest LocalAppSmokeTest UserAccessTest` (head-script readers): 282 of 282 pass. The full suite was not run.
- Notes:
  - **Usernames aren't unique on v3.** `prepareProfileName` checks only the pattern, so "a taken username" (Step 2 and 3) cannot happen. The browser check covers a username the rules reject and a claim the server fails instead.
- Estimate details: original scope plus the Details disclosure (required by CONTRIBUTING, missed in Step 3) and the `data-script` marker; slightly over.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*

## Stage 2 - In a real browser

**Original estimate: 0.10**

**Retrospective: 0.12**

- Changes: new `tests/browser/pledge_username.mjs`, reusing the support wall fixture and router.
- Verification: `node tests/browser/pledge_username.mjs` passes:
  - At 375 by 667 in a fresh browser on `/support/`, Username shows and the guest note doesn't. Pressing "3", typing "zoe" and Post pledge once lands on `/support/?created_post_id=` with one pending 3-square block under "zoe", nothing under "guest", and one profile-name record. On reload there's no field, and on the thread it's hidden at first paint.
  - An empty username: "Type a username first.", nothing sent, amount kept. A username the rules reject ("!!!"): their message, no Details, draft kept.
  - The claim failed at the server (`prepare_profile_name` 500): the plain message, Details closed and naming the step and "Server busy", nothing posted, no record. The next press claims and posts (5 squares under "ana").
  - The claim worked and the post failed (`prepare_reply`/`create_*_post` 500): one record, still on the page. The next press posts with no second claim.
  - Without script: "Pledging needs JavaScript.", no Post pledge, no field, on `/support/` and on the thread; the thread's reply form still has Post reply.
  - 21 themes at 375 and 1280 in a fresh browser: no overflow, and the field fits the form.
- Notes: the first runs failed on two of my own assumptions (a "taken" username, and `<noscript>` under automation), both fixed in Stage 1 as noted there.
- Estimate details: original scope; a little over for the reruns.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*

## Stage 3 - Documents and closeout

**Original estimate: 0.05**

**Retrospective: 0.05**

- Changes: the [pledge campaign](../../concepts/pledge_campaign.md) concept (pledging needs a username; no server refusal; the `data-script` marker); the [support wall](../../concepts/support_wall.md) form note; [pledges checklist](../pledges_checklist.md) cycle 14 done; [ledger](../effort_ledger/pledge_requires_name.md); debug log; this closeout.
- Verification: `./v3 test --smoke SupportPageTest SupportWallTest PledgeCampaignTest` (see Stage 1; docs only since). Concept links checked. `git diff --check`; whole-diff review. The full suite was not run.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*

## Cycle retrospective

**Retrospective: 0.35** (entry 0.30, no revisions). Stage retrospectives 0.18, 0.12, 0.05, not summed. Delivered scope matches the revised Step 3, plus the Details disclosure CONTRIBUTING requires and a `data-script` head marker in place of `<noscript>`. Dropped: the "taken username" case, which can't occur (usernames aren't unique). Pending: the maintainer's review and the iPhone SE check. Maintainer comfortable-fit judgment pending. Single exposed rater Claude (claude-opus-5-5), R1/P2; R1 hashes not re-verified.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*
