> **Feature plan:** [Step 1](./pledge_requires_name_step1_solution_assessment.md) · [Step 2](./pledge_requires_name_step2_feature_description.md) · [Step 3](./pledge_requires_name_step3_development_plan.md) · [Step 4](./pledge_requires_name_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./pledge_requires_name_debug_log.md)), inherited from Step 3.

Effort study: `railspike-effort` / `v3/pledge_requires_name`; ledger `../effort_ledger/pledge_requires_name.md` (written at closeout). Standing P2 enrollment.

Extended estimates: enabled

Status: in progress on `feat/pledge-requires-name` from `5c3d875`. Planning commit `b8fcc52`.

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
