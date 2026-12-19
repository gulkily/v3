> **Feature plan:** [Step 1](./choose_name_inline_step1_solution_assessment.md) · [Step 2](./choose_name_inline_step2_feature_description.md) · [Step 3](./choose_name_inline_step3_development_plan.md) · [Step 4](./choose_name_inline_step4_implementation_summary.md)

# Step 4: Implementation Summary — choose a name without leaving the composer

Cycle: `v3/choose_name_inline`. Planning commits: Step 1 `5a7db95`, Step 2 `3f9135c`, Step 3 `41494b4`. Branch `feat/choose-name-inline` from `origin/main` at `bf99393`.

Debug mode: enabled
Effort study: `v3/choose_name_inline` ([ledger](../effort_ledger/choose_name_inline.md)); standing P2 enrollment.
Extended estimates: enabled. Stage figures are stage work only; they are not summed.

**Cycle estimate: 0.30** (Step 4 entry, reaffirmed from Step 3; single exposed Claude rater, R1, P2, scope v2)

Storage changes: none.

Original stage estimates (Step 3): S1 0.05, S2 0.10, S3 0.04, S4 0.04, S5 0.02.

## Stage 1 - The flag and the server markup

**Original estimate: 0.05**
**Retrospective stage work: 0.06**

- Changes:
  - `FeatureFlagRegistry`: `COMPOSE_CHOOSE_NAME_ENABLED` (`FORUM_COMPOSE_CHOOSE_NAME_ENABLED`), "Choose a name in the composer", on by default, site-mutable, ACCESS after Username changes, released 2026-12-19.
  - `TemplateRenderer::renderFile` defaults: `composeChooseNameEnabled`, so every template and partial sees it.
  - `templates/partials/composer.php`: the link (now `data-action="compose-choose-name"`) only when on; plain "Posting as guest" when off.
  - `layout.php`, `standalone_layout.php`: `data-compose-choose-name-state` on body.
  - `FrontController`: a cached static page is re-rendered when its state says off while the flag is on, or when it lacks "off" while the flag is off. Pages from before the flag carry no state and show the link, so they stay valid while it is on (no site-wide re-render on deploy).
- Verification:
  - `./v3 test --smoke FeatureFlagsBehaviorTest FeatureFlagEvaluatorTest LocalAppSmokeTest`: 532 run, 532 passed.
  - New: `LocalAppSmokeTest::testComposeChooseNameFlagMismatchBypassesStaleStaticArtifact` (old page, flag on/off, off page, flag on) and `testComposerGuestLineDropsTheLinkWhenTheFlagIsOff`. Updated the composer markup assertion and `FeatureFlagEvaluatorTest`'s flag list.
- Notes:
  - The first edit put the variable in the layout data only, so the composer never saw it; the flag-off test caught it.
  - The stale-page rule differs from images/audio ("missing attribute counts as on") on purpose; an exact-match rule would have re-rendered every cached page after deploy and broke two existing static-page tests.
- Estimate details: original scope as Step 3; uncertainty low; no revision. Retrospective 0.06: the stale-page rule needed one more thought than planned.

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*

## Stage 2 - The Name field in the composer

**Original estimate: 0.10**
**Retrospective stage work: 0.10**

- Changes:
  - New `public/assets/compose_choose_name.js`, loaded beside `browser_signing.js` while the flag is on (`TemplateRenderer`, both script lists). Click on `[data-action="compose-choose-name"]` opens a Name field and Save after the guest line (line hidden); no Cancel. Enter saves without submitting the post; empty Save or Escape closes to "Posting as guest" with no request. Save calls `__forumBrowserIdentity.saveRegisteredName` under a 30 s timeout, showing "Saving…". Success sets `data-viewer-named` and shows "Posting as <name>" (class `compose-guest-note--named` keeps it visible). Failure: "Name not allowed." for the name rule, otherwise "Not saved. Try again.", with `ForumFailureDetails.show` (step `compose choose name (saveRegisteredName)`, time waited). Exposes `ForumComposeChooseName.open(form)` for Stage 3. The field has no `name`, so it never joins the post or the draft.
  - `site.css`: field row, confirmed line, status line; label and Save sized so they don't wrap or stretch (first screenshots showed "Na/me" and a full-width Save in Plain).
  - `tests/browser/guest_name_visibility.mjs`: the link no longer navigates; it checks the no-script href and opens Account directly.
- Verification:
  - New `tests/browser/compose_choose_name.mjs` at 375×667: opens in place with focus and no Cancel; empty Save and Escape send no name request; "!!!" gives "Name not allowed." and Enter doesn't submit; aborted finalize gives "Not saved. Try again." with closed Details naming the step and the typed name kept; retry saves; "Posting as ilya" stays visible; draft untouched; URL unchanged; Post publishes under ilya; next page hides the line; flag off shows plain "Posting as guest" with no link. PASS.
  - `tests/browser/guest_name_visibility.mjs`: PASS. `./v3 test` (smoke): 526 passed.
  - Screenshots (open, failed, saved) checked in the default theme; other themes in Stage 4.
- Notes: playwright-core installed locally from package.json (`npm install`), not committed.
- Estimate details: original scope as Step 3; no revision.

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*

## Stage 3 - The image and audio notes

**Original estimate: 0.04**
**Retrospective stage work: 0.04**

- Changes:
  - `image_upload.js`, `audio_upload.js`: the guest reason's "Choose a name" link carries `data-action="compose-choose-name"` (href kept for no script) and is left out when the body state says the flag is off. The reason text lost its trailing space; the link is appended after a space instead, so the flag-off text ends cleanly.
  - `compose_choose_name.js`: a click from inside the ··· menu closes the enclosing `details` so the field is in view.
- Verification:
  - `tests/browser/image_upload_eligibility.mjs`: guest link opens in place (data-action and href); flag off shows "Attaching an image needs a named key." with no link. PASS.
  - `tests/browser/audio_upload_check.mjs`: PASS (its guest check matches "needs a named key").
  - `tests/browser/compose_choose_name.mjs`: image note and audio note each open the field in their composer, menu closed, URL unchanged. PASS.
- Notes: none.
- Estimate details: original scope as Step 3; no revision.

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*

## Stage 4 - Themes, no script, records

**Original estimate: 0.04**
**Retrospective stage work: 0.04**

- Changes:
  - `tests/browser/compose_choose_name.mjs`: a no-script case (the link still goes to Account) and an optional theme pass (`COMPOSE_CHOOSE_NAME_SHOTS=<dir>`) that saves open, failed and saved screenshots in Gloss, Gloss Dark, Word 97 and Bubblegum on the zenmemes profile.
  - Concepts: [initial naming](../../concepts/initial_naming.md) (new entry point), [shared composer](../../concepts/shared_composer.md) (guest line and the field), [feature flags](../../concepts/feature_flags.md) (body state for cached pages).
  - `ui_copy_audit_checklist.md`: one entry.
- Verification:
  - Theme screenshots at 375 px, all four families: field, Save and the failure line fit on one row each, Details closed, the confirmed line readable. No theme CSS needed.
  - `node tests/browser/compose_choose_name.mjs`: PASS (no script included). `./v3 test` (smoke): passed (see Stage 5 for the final run).
- Notes: the navigation icon rule doesn't apply (no new destination).
- Estimate details: original scope as Step 3; no revision.

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*

## Stage 5 - Replay of the report

**Original estimate: 0.02**
**Retrospective stage work: 0.03**

- Changes: a replay case in `tests/browser/compose_choose_name.mjs`, always run. The report's screenshot showed the board's compact composer (All/Liked pills), not New post, so the replay uses `/threads/` on the zenmemes profile in Gloss Dark, 375×667, touch, an iOS Brave user agent, draft "Testing with brave browser ios": tap the body, tap "Choose a name", type, tap Save, tap Post.
- Verification: "Posting as brave-ios" shows under the board composer, the draft and URL are unchanged, and the post opens as brave-ios (Pending: the new key is unapproved, as for any new guest). PASS. Screenshots checked (saved and posted).
- Notes: **unverified on the reported device.** This is Chromium with an iOS user agent, not WebKit; Brave on iOS stays the maintainer's check after deploy. A first version of the post wait matched the draft in the text box and screenshotted mid-post; corrected to wait for the author line.
- Estimate details: original scope as Step 3; retrospective 0.03 (the board placement and the wait fix).

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*

## Closeout

- Completion Contract: normal entry (composer link, image and audio notes), end to end (name saved, draft kept, post under the name), recovery (empty Save, Escape, refused name, failed save with Details and retry, 30 s timeout named in Details), flag off including cached pages: met in tests. Release (merged, live, the maintainer's check in Brave on iOS): pending.
- Checks: `./v3 test` smoke set 526 passed (also with `FeatureFlagsBehaviorTest FeatureFlagEvaluatorTest LocalAppSmokeTest`: 532 passed); browser `compose_choose_name.mjs`, `guest_name_visibility.mjs`, `image_upload_eligibility.mjs`, `audio_upload_check.mjs` passed. Full suite not run. No baseline failures met.
- Final diff review: 15 non-doc files; no storage, schema, dependency or navigation changes. The timeout path is coded but only the abort path was exercised in a browser.
- Not covered: the offline reader's composers (built from the same partials) were not checked for the new script; if it isn't loaded there the link falls back to Account. Brave on iOS itself.
- Commits: Stage 1 `b15e8bd`, Stage 2 `5b40cc0`, Stage 3 `de90efe`, Stage 4 `5809d2e`, Stage 5 in this commit.

## Cycle retrospective

**Retrospective cycle assessment: 0.30** (scope v2 as delivered; same rater, exposed). Stage work ran close to plan; the variable placement slip and the stale-page rule were the only surprises. Maintainer comfortable-fit judgment: pending.
