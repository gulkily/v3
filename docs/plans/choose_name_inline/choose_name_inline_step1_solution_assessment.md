> **Feature plan:** [Step 1](./choose_name_inline_step1_solution_assessment.md) · [Step 2](./choose_name_inline_step2_feature_description.md) · [Step 3](./choose_name_inline_step3_development_plan.md) · [Step 4](./choose_name_inline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/choose_name_inline` ([ledger](../effort_ledger/choose_name_inline.md))
Extended estimates: enabled

Status: Step 1 Revision 1 written 2026-12-19; awaiting approval. Revision 1 folds in the maintainer's 2026-12-19 feedback on Option A (see Enhancement Requests). Correction: commit `5a7db95` recorded this step as approved, but the maintainer's reply was feedback, not an approval; no Step 1 approval has been given.

**Cycle estimate: 0.35**

# Step 1: Solution Assessment — choose a name without leaving the composer

## Original Query

> (Screenshot: Brave on iOS, Gloss Dark, composer with "Testing with brave browser ios", "Posting as guest · Choose a name" under Post.)
>
> The choose a name link takes the user away from the page and does not return them, this is bad x2. Let's fix it.
>
> Is there a feature flag for this link
>
> 1+3, full cycle, mockups

## Understood Intent

A guest writing a post taps "Choose a name" and lands on the Account page. The page they were on is gone, and nothing brings them back to it or to their draft. The two "bad"s are leaving the page and not returning. Ilya asked whether a flag controls the link (none does), then chose the in-place field (1) plus a flag (3) from three options offered in chat, as a full staged cycle with mockups.

## What we found

- The link is plain markup in `templates/partials/composer.php`: "Posting as guest · Choose a name" → `/account/key/#choose-name`. CSS hides the line once the browser's key has a name (`:root[data-viewer-named]`).
- The same link is built in `image_upload.js` and `audio_upload.js`, in the "why can't I attach this" note shown to guests.
- No flag controls it. `FORUM_USERNAME_CHANGES_ENABLED` governs renames only; its own text says guests can still choose an initial name.
- Naming already works without the Account page. `saveRegisteredName` in `browser_signing.js` makes a key if there is none, then signs the name. The pledge form (`pledge_field.js`) and invitations (`invite_redemption.js`) already call it from their own forms.
- Names are not unique. A save fails only on a bad name, a lost connection or a server refusal.
- Without JavaScript, nobody can sign a name anywhere, so a no-script fallback has nothing better to offer than today's link.

Mockups: Revision 1 [choose_name_inline_mockups/step2.html](./choose_name_inline_mockups/step2.html), rendered as [step2_overview.png](./choose_name_inline_mockups/step2_overview.png). The original set is kept as [index.html](./choose_name_inline_mockups/index.html) / [overview.png](./choose_name_inline_mockups/overview.png).

## Concepts touched

[Initial naming](../../concepts/initial_naming.md) (new entry point in A, rule unchanged); [shared composer](../../concepts/shared_composer.md) (changed in A and C); [feature flags](../../concepts/feature_flags.md) (one new flag in C).

## Option A — Name field opens in the composer

**Estimate: 0.30**

Storage changes: none.

Tapping "Choose a name" turns the guest line into a Name field with a Save button and no Cancel button, in the same spot (Revision 1 mockup frames 2–8). Save calls `saveRegisteredName`, as the pledge form does. On success the field closes and the line reads "Posting as ilya". Saving with nothing entered sends nothing and returns the line to "Posting as guest". A failure keeps the field open with one short line ("Not saved. Try again.") and a closed Details disclosure. The draft, scroll position and page never change. The image and audio notes open the same field in their own composer. Without JavaScript the link stays as today.

- Pro: fixes both problems; the user never leaves.
- Pro: reuses the one naming call; no new endpoint, record or rule.
- Pro: works the same on every page with a composer, replies included.
- Con: the composer gains a small state machine (closed, open, saving, failed).
- Con: a failure must show in a narrow space; Revision 1 frame 7 keeps it to one short line.

*— Claude · 2026-12-15 UTC · Model: claude-opus-5-5*

## Option B — Keep the link, come back after saving

**Estimate: 0.20**

Storage changes: none.

The link carries the current page: `/account/key/?return=/threads/…#choose-name`. After Continue, the Account page goes back to that address. The composer's saved draft restores the text.

- Pro: small change; Account stays the one place to name a key.
- Con: still leaves the page; the return is a full reload.
- Con: a draft restore depends on the draft autosave, which is per form and per page.
- Con: a return address needs a same-site check to avoid an open redirect.

*— Claude · 2026-12-15 UTC · Model: claude-opus-5-5*

## Option C — A flag for "Choose a name" in the composer

**Estimate: 0.10**

Storage changes: none.

A new site flag, "Choose a name in the composer" (`FORUM_COMPOSE_CHOOSE_NAME_ENABLED`), on by default, settable from Tools. Off, the guest line reads only "Posting as guest", and the image and audio notes lose their link (mockup frame 8). An operator who wants guests to stay anonymous, or who wants naming only on Account, turns it off. It combines with A or B.

- Pro: matches the v3 rule that features have a switch, both for bugs and for instances that don't want them.
- Pro: tiny; the flag registry and Tools page already handle it.
- Con: one more flag in the Access group.

*— Claude · 2026-12-15 UTC · Model: claude-opus-5-5*

## Recommendation

Options A + C, as chosen. A removes the navigation that caused both problems, and C gives operators the switch. B is kept as a record of the alternative and is not planned. One cycle delivers a usable slice: a guest names themselves mid-draft and posts under the name.

Questions for Step 2, with suggested answers:

- After saving, keep "Posting as ilya" on screen until the next page? Suggested: yes; it confirms the name where the user looked.
- Flag off: keep "Posting as guest" as plain text, or remove the line? Suggested: keep it; it states a fact the user can't see elsewhere.
- Flag group and default: Access group, on? Suggested: yes; off would hide a working feature on existing sites.
- Enter in the Name field saves, and Escape cancels, as on Account? Suggested: yes.

*— Claude · 2026-12-15 UTC · Model: claude-opus-5-5*

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/choose_name_inline` | Intake | 2026-12-15 | Claude | 0.35 | v1: A + C from main `6bb173d` | R1 | Single exposed rater; given after reading the composer, account page and naming code | First estimate |
| `v3/choose_name_inline` | Step 1 handoff | 2026-12-15 | Claude | 0.35 | v1: A + C | R1 | Same | Reaffirmed unchanged |

## Enhancement Requests

1. 2026-12-19, the maintainer on Option A: "option a is good, we don't need a cancel button. if they save with nothing entered, return it to guest. the failure message is too long, let's shorten it." Applied in Revision 1 (Option A text and mockups). Status: applied, awaiting approval of Revision 1.
2. 2026-12-19: "please log a separate task to not require a name for attaching images." Logged as [PF-20261219-F03](../../feedback/items/PF-20261219-F03.txt), outside this cycle; the image and audio notes keep their link to the in-place field here.

The four questions under Recommendation are still open.
