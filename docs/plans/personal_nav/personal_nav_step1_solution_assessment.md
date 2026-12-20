> **Feature plan:** [Step 1](./personal_nav_step1_solution_assessment.md)

Status: Step 1 approved 2026-12-20 (Option C); revised earlier the same day with the maintainer's answers (no renaming yet, phone tab removal as a pre-cycle, no new mark yet)

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./personal_nav_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/personal_nav.md). Extended estimates: enabled.

**Cycle estimate: 0.70**

# Step 1: Solution Assessment — your own copy of the nav

## Original Query

> Please find our other conversation that I can't find and bring yourself up to date including PR 711 and then tell me when you're ready to write Step 1 of next cycle

> Go

## Understood Intent

This is the second slice of the stable UI idea (2026-12-20 voice call). The interface is everything you touch, where you expect it and how it looks, and every change adds cognitive load. We change the UI almost daily, so pinned UI versions don't fit. The direction we agreed on: one plain definition file that the site renders from, which each user can keep their own copy of. Our daily changes edit the default, and your copy stays yours. [nav_definition](../nav_definition/nav_definition_one_shot.md) (PR #711, merged) put the default nav in `resources/nav.txt`. This cycle lets a person keep their own nav. In the call, I described a user's copy as "a record of theirs, like any other post"; that was one idea, not a decision.

Problem: everyone gets the default nav, so each nav change we ship moves things under everyone's hands.

## Rules common to every option

- A personal copy uses the `nav-v1` format, as a list of sections with `Place:` set to `bar`, `menu` or `hidden`. It does not contain hrefs, so a copy can never point a link somewhere else.
- A new default destination that's missing from someone's copy goes to the end of the You menu, never into their bar. A destination that's removed from the default disappears. Feature gates still apply, so a copy can't show anything the viewer isn't allowed to see.
- Page HTML stays the same for every visitor. The copy is applied before first paint, the same way `data-nav-slots` is today. A browser without JavaScript gets the default nav.
- Editing happens in Preferences, with move up/down, bar/menu/hidden, and "Back to default". No renaming in this cycle.

## Concepts touched

[Navigation slots](../../concepts/navigation_slots.md) (changed in all options; the copy is a new input to it). [Layer setting](../../concepts/layer_setting.md) (its paint-before-show pattern is reused, unchanged). Proposed new concept: *UI definition* (default file plus personal copy), which grows with later slices.

## Option A — Copy kept on the device

**Estimate: 0.50**

Storage changes: none (browser local storage only).

The copy is saved in this browser as `nav-v1` text, alongside the theme and phone slots, and a head script applies it before paint.

- Pros: smallest, private, works offline and in the offline web app.
- Cons: it's per browser. iPhone Safari wipes local storage after about seven days without a visit, so the copy disappears on exactly the phone where muscle memory matters most. It also doesn't carry over to a second device.
- Driver: a reorder in the head script that doesn't disturb the phone slot rules. Uncertainty: low.

## Option B — Copy kept as a signed record of yours

**Estimate: 1.10**

Storage changes: none intended (the record is a text file in Git; the latest copy for each username is read from the files). ⚠ If the latest-copy lookup needs a read-model table, that's a schema change, and the plan stops to ask.

Saving signs a nav record under your username, the same way a post is signed. Any of your devices downloads the record and caches it so it applies before paint.

- Pros: it survives Safari's wipe, follows you to every device, and is inspectable and git-backed. Agents can read it and propose changes.
- Cons: it's public, because records are public, so anyone can see your nav. It also needs a new record type with a spec and verifier, and adds a fetch-and-cache step. That's above 1.0, so it would need to be split.
- Driver: the new signed record type and its replay. Uncertainty: medium (range 0.90–1.40).

## Option C — Device copy now, built so it can be signed later

**Estimate: 0.70**

Storage changes: none.

This is A plus two small things. The saved text is the same `nav-v1` text a record would carry. Preferences also shows it as plain text, with Copy and Paste, so you can move it to another browser by hand today. B then becomes a short follow-up: sign the same text and sync it.

- Pros: you get your own nav now. Moving it between browsers by hand covers the Safari wipe and the second device. No record format is locked in before we've used the feature.
- Cons: until the follow-up, keeping devices in sync is manual.
- Driver: the same as A, plus the text view and paste validation (errors that name the bad line). Uncertainty: low.

## Option D — Per-visitor nav stylesheet from a cookie

**Estimate: 0.60**

This works the way `/layer.css` does: a cookie holds the copy, and the server answers `/nav.css` with the order and hiding. I'm rejecting it as the main path. A copy fits poorly in a cookie, it's still one copy per browser like A, and it adds a second response that depends on the viewer.

## Recommendation

**Option C** (0.70). It delivers "mine stays mine" in one cycle, works as a vertical slice, and keeps the format identical to what B would sign, so syncing doesn't need a migration later. I suggest a small epic checklist for the UI definition idea (nav file → personal nav → signed sync → next surfaces). I'll create it only if you ask.

Questions for Step 2:

1. ~~Rename labels in your copy?~~ Answered 2026-12-20: renaming comes later. This cycle's copy only moves, places (bar or You menu) and hides items.
2. ~~Phone tabs from the bar or from use?~~ Answered 2026-12-20: phone tabs are to be deprecated entirely (see Enhancement Requests).
3. ~~A "new" mark for new default destinations?~~ Deferred 2026-12-20: hold off; decide later. Until then a new destination arrives at the end of the You menu with no mark.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*

## Approval

2026-12-20, maintainer: "I agree with your recommendation of option C, period. Approved step 1." Chosen direction: **Option C** (device copy in `nav-v1` text, with a plain-text Copy and Paste view; signed sync is a later follow-up). Note: the draft and its revisions were pushed to `plans/personal-nav` before approval, against the draft-uncommitted rule; the approval commit below is on `feat/personal-nav`.

## Enhancement Requests

- 2026-12-20, maintainer: "I think the phone tabs can be deprecated, period." Disposition (maintainer, 2026-12-20): a pre-cycle, done before this one. Removing [navigation slots](../../concepts/navigation_slots.md) touches the phone header, the head script and every icon set. Effect here: this cycle assumes phone tabs are gone, so a phone shows the same bar and You menu as the personal copy, and nothing has to reconcile a copy with earned tabs.
- 2026-12-20, maintainer: renaming labels (changing the caption shown) comes later. Disposition: deferred, out of scope.
- 2026-12-20, maintainer: hold off on a "new" mark for new default destinations; decide later. Disposition: deferred, out of scope.
