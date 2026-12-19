> **Feature plan:** [Step 1](./choose_name_inline_step1_solution_assessment.md) · [Step 2](./choose_name_inline_step2_feature_description.md) · [Step 3](./choose_name_inline_step3_development_plan.md) · [Step 4](./choose_name_inline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/choose_name_inline` ([ledger](../effort_ledger/choose_name_inline.md))
Extended estimates: enabled

Status: Step 2 approved 2026-12-19, assumptions included. Step 1 approved 2026-12-19 (`5a7db95`; the maintainer confirmed it after a revert, `b624660`).

**Cycle estimate: 0.30**

# Step 2: Feature Description — choose a name without leaving the composer

Storage changes: none.

Mockups: [choose_name_inline_mockups/step2.html](./choose_name_inline_mockups/step2.html), rendered as [step2_overview.png](./choose_name_inline_mockups/step2_overview.png) (the Step 1 set is kept as index.html).

## Problem

A guest writing a post taps "Choose a name" and is sent to the Account page, losing the page they were on and getting nothing back.

## User stories

- As a guest halfway through a post, I want to pick a name right where I'm typing, so my draft and my place on the page stay put.
- As a guest who tapped "Choose a name" by mistake, I want to leave the field empty and still post as guest.
- As a guest whose save failed, I want a short message I can act on, with the technical reason one tap away.
- As an operator, I want to turn the composer's "Choose a name" off, so guests stay anonymous or name themselves only on Account.

## Core requirements

- Tapping "Choose a name" in any composer (new thread, reply, pledge excluded since it has its own Username field) turns the guest line into a Name field with a Save button, in the same spot. There is no Cancel button (maintainer, 2026-12-19).
- Save with a name signs it through the existing naming call; the field closes and the line reads "Posting as <name>" until the page changes. Enter saves. Escape closes the field the same way as an empty Save.
- Save with nothing entered closes the field and returns the line to "Posting as guest". Nothing is sent.
- A failure keeps the field open with one short line (for example "Not saved. Try again." or "Name not allowed.") and a closed, copyable Details disclosure naming the step and the error, per the error-message rule. Save is the retry.
- "Choose a name" in the image and audio notes opens the same field in that composer instead of going to Account.
- A new site flag, "Choose a name in the composer", in the Access group, on by default. Off: the line reads plain "Posting as guest", and the image and audio notes drop their link.
- Without JavaScript, the link stays as today.

## Delivery scope

Work type: application change. Also this cycle's records and the concept entries named below.

## Completion boundary

- Normal entry: a guest on any page with a composer taps "Choose a name".
- End to end: they type a name, press Save, keep their draft, press Post, and the post appears under the new name.
- Recovery: a failed save (bad name, no connection, server refusal) leaves the typed name in the field; Save retries.
- Release: merged and live on zenmemes.com, then checked by the maintainer on his iPhone.

## Known user or environment

The report came from Brave on iOS (Gloss Dark). Ordinary entry is the thread composer in that browser. Success: tap, type, Save, and "Posting as <name>" appears with the draft intact; Post then goes out under that name. If the save fails, the short line and Details show in the narrow composer without covering Post. Evidence: a screenshot from that browser, or a stated gap if no iOS device check is possible from the workspace.

## Risks

- **A name for a browser with no key yet.** The naming call first makes a key, which can be slow on a phone. Impact: the field looks stuck. Earliest check: time a first save on a fresh browser. Mitigation: a "Saving…" state on the button.
- **The line is hidden once a name exists.** The page hides the guest line for named browsers before paint. Impact: "Posting as <name>" would vanish right after saving. Earliest check: save once and look. Mitigation: the confirmed line is shown by the composer itself for the rest of the page.
- **Two composers on one page** (thread plus reply, or pledge). Impact: one saves, the other still says guest. Mitigation: listen for the identity-changed event the naming call already sends.

## Shared component inventory

- `templates/partials/composer.php` guest line (used by the reply form too): extend in place.
- `saveRegisteredName` in `public/assets/browser_signing.js`: reuse as is, the same way `pledge_field.js` and `invite_redemption.js` do.
- `image_upload.js` and `audio_upload.js` "Choose a name" links: point at the same field.
- Feature flag registry and Tools → Feature Flags: one new entry.
- Error details: the existing closed Details pattern from CONTRIBUTING's error-message rule.
- New: a small composer naming script, since no existing in-place name field fits a composer (pledge's field is always visible and tied to pledging).

## User flow

1. A guest types a post and sees "Posting as guest · Choose a name".
2. They tap "Choose a name"; a Name field and Save appear in that spot.
3. They type a name and press Save (or Enter); the button shows Saving….
4. The line reads "Posting as <name>"; their draft is untouched.
5. They press Post; the post appears under that name.

## Success criteria

- No navigation and no draft loss on any composer when naming.
- An empty Save returns to "Posting as guest" with nothing sent.
- The failure line is at most about five words, plus closed Details.
- Flag off: no "Choose a name" link anywhere in composers or attachment notes.
- Checked in the default themes and Gloss Dark, with and without JavaScript.

## Concepts touched

[Initial naming](../../concepts/initial_naming.md) (new entry point, rule unchanged); [shared composer](../../concepts/shared_composer.md) (naming state added); [feature flags](../../concepts/feature_flags.md) (one flag).

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/choose_name_inline` | Step 2 handoff | 2026-12-19 | Claude | 0.30 | v2: A + C, no Cancel, empty save returns to guest | R1 | Single exposed rater, after rereading composer, naming call and both attachment notes | Down 0.05: no Cancel path, images' name rule split off |

## Enhancement Requests

Carried from Step 1 (2026-12-19): no Cancel button; empty Save returns to guest; shorter failure; image naming split to PF-20261219-F03. All folded into the requirements above. Assumed, since the four Step 1 questions went unanswered: the confirmed name stays on screen until the page changes; flag off keeps plain "Posting as guest"; the flag sits in Access and is on by default; Enter saves and Escape closes.
