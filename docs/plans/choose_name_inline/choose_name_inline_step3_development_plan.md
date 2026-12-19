> **Feature plan:** [Step 1](./choose_name_inline_step1_solution_assessment.md) · [Step 2](./choose_name_inline_step2_feature_description.md) · [Step 3](./choose_name_inline_step3_development_plan.md) · [Step 4](./choose_name_inline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/choose_name_inline` ([ledger](../effort_ledger/choose_name_inline.md))
Extended estimates: enabled

Status: Step 3 written 2026-12-19; awaiting approval. Step 2 approved 2026-12-19 (`3f9135c`).

**Cycle estimate: 0.30**

Storage changes: none.

# Step 3: Development Plan — choose a name without leaving the composer

## Completion Contract

- Normal entry: a guest taps "Choose a name" under any composer (new thread, reply) or in the image or audio note.
- End to end: Name field and Save appear in place; Save names the key through `saveRegisteredName`; the line reads "Posting as <name>"; Post sends under that name with the draft intact.
- Recovery: empty Save or Escape returns to "Posting as guest" with nothing sent; a failed or timed-out save keeps the typed name and shows "Not saved. Try again." (or the name rule) with closed, copyable Details; Save retries.
- Flag "Choose a name in the composer" off: plain "Posting as guest", no link in composers or notes, including on pages cached before the switch.
- Release: merged, live on zenmemes.com, and the maintainer's check in Brave on iOS. No storage or schema change.

## Key Risks

- **High risk:** cached thread pages keep the old composer after the flag changes (`invalidateFeatureFlags()` does not clear thread pages). Validate in Stage 1 with a cached page; mitigate with a body state attribute checked before serving, as images and audio already do in `FrontController`.
- The line is hidden for named browsers (`:root[data-viewer-named] .compose-guest-note`), so the confirmed name would vanish. Validate in Stage 2's browser test; mitigate with a confirmed state on that one line.
- First save on a new browser also makes a key and can be slow or stall. Mitigate with "Saving…" and a 30 s timeout named in Details, as `pledge_field.js` does.
- The known environment (Brave, iOS) can't run in the workspace. Stage 5 replays the flow at phone width in Chromium and records the iOS check as the maintainer's.

## Stage 1

**Estimate: 0.05**

- Goal: the flag exists and decides the server markup, and no stale page shows the wrong line.
- Dependencies: none.
- Expected changes: `FeatureFlagRegistry`: `COMPOSE_CHOOSE_NAME_ENABLED` (`FORUM_COMPOSE_CHOOSE_NAME_ENABLED`), "Choose a name in the composer", on by default, site-mutable, group ACCESS after Username changes, released 2026-12-19. `composer.php`: link only when on, plain "Posting as guest" when off. `layout.php` and `standalone_layout.php`: `data-compose-choose-name-state` on body. `FrontController`: re-render a static page whose state differs.
- Verification approach: flag registry/order test; `LocalAppSmokeTest` composer markup with the flag on and off; a cached thread page re-rendered after the switch.
- Estimate details: driver: four touch points, one known pattern; uncertainty: low.
- Risks or open questions: stale cached pages (Key Risks).
- Canonical components/API contracts touched: feature flag registry and Tools → Feature Flags; `templates/partials/composer.php` (shared by the reply form); static artifact check in `src/ForumRewrite/Host/FrontController.php`.

## Stage 2

**Estimate: 0.10**

- Goal: tapping "Choose a name" in a composer opens the field in place and saves the name.
- Dependencies: Stage 1.
- Expected changes: new `public/assets/compose_choose_name.js`, loaded with the composer. Exposes `ForumComposeChooseName.open(form)`. States: closed, open, saving, failed. No Cancel. Enter saves; empty Save or Escape closes to guest; Save calls `saveRegisteredName` under a 30 s timeout; success sets `data-viewer-named` and shows "Posting as <name>" on that line until the page changes; failure uses `ForumFailureDetails.show` with step `compose choose name (saveRegisteredName)`. CSS for the field, the confirmed line and the failure line.
- Verification approach: new `tests/browser/compose_choose_name.mjs`: open, empty Save, Escape, save with draft intact, post under the name, failure via a refused request, timeout message, second composer hides its guest line.
- Estimate details: driver: small state machine and the confirmed-line CSS; uncertainty: medium (first-save key creation timing).
- Risks or open questions:
  - Impact: hidden confirmed line or a stalled save.
  - Early warning / validation: the browser test fails on either.
  - Mitigation: confirmed state class; timeout as in `pledge_field.js`.
- Canonical components/API contracts touched: `saveRegisteredName` (`browser_signing.js`, unchanged), `failure_details.js`, `data-viewer-named` head script in `layout.php` (unchanged). New script because no in-place name field fits a composer (the pledge field is always shown and tied to pledging).

## Stage 3

**Estimate: 0.04**

- Goal: the image and audio notes open the same field, and drop their link when the flag is off.
- Dependencies: Stage 2.
- Expected changes: `image_upload.js` and `audio_upload.js` "guest" reason: the link calls `ForumComposeChooseName.open(form)` (href kept for no script); no link when the body state says off.
- Verification approach: `image_upload_eligibility.mjs` keeps its text check and adds "opens the field, no navigation" and the flag-off case; one audio case in the new test.
- Estimate details: driver: two near-identical edits; uncertainty: low.
- Risks or open questions: none beyond Stage 2.
- Canonical components/API contracts touched: `public/assets/image_upload.js`, `public/assets/audio_upload.js` guest notes.

## Stage 4

**Estimate: 0.04**

- Goal: looks right in every theme family, works without script, records updated.
- Dependencies: Stages 1–3.
- Expected changes: theme fixes if needed; concept entries (initial naming: new entry point; shared composer: naming state; feature flags: new flag); `ui_copy_audit_checklist.md` line; Step 4 summary.
- Verification approach: screenshots of open, saved and failed states in Gloss, Gloss Dark, Word 97 and Bubblegum; no-JavaScript page keeps the Account link; smoke set plus the tests above.
- Estimate details: driver: theme review; uncertainty: low.
- Risks or open questions: a pixel theme squeezing the field; fix in theme CSS.
- Canonical components/API contracts touched: theme stylesheets; `docs/concepts/`.

## Stage 5

**Estimate: 0.02**

- Goal: replay the reported condition.
- Dependencies: Stage 4.
- Expected changes: none in code; evidence in the Step 4 summary.
- Verification approach: Gloss Dark at iPhone SE width, guest, draft "Testing with brave browser ios": tap, name, Save, Post, then the same with a failed save. Brave on iOS recorded as not verified here, for the maintainer after deploy.
- Estimate details: driver: one scripted run; uncertainty: low.
- Risks or open questions: Chromium emulation isn't WebKit; stated as a gap.
- Canonical components/API contracts touched: none.

## Concepts touched

[Initial naming](../../concepts/initial_naming.md), [shared composer](../../concepts/shared_composer.md), [feature flags](../../concepts/feature_flags.md); updated in Stage 4.

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/choose_name_inline` | Step 3 handoff | 2026-12-19 | Claude | 0.30 | v2 | R1 | Single exposed rater, after reading the flag registry, static page check, composer, both notes and the pledge claim | Unchanged; the stale-page check offsets the smaller field |

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*
