> **Feature plan:** [Step 1](./owa_never_blank_step1_solution_assessment.md) · [Step 2](./owa_never_blank_step2_feature_description.md) · [Step 3](./owa_never_blank_step3_development_plan.md) · [Step 4](./owa_never_blank_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./owa_never_blank_debug_log.md); project `.railspike_debug_on` marker)
Effort study: `railspike-effort` / `v3/owa_never_blank`, standing P2 enrollment, reference R1 ([ledger](../effort_ledger/owa_never_blank.md))
Extended estimates: enabled. Option figures are alternatives, not summed.

Status: Step 1 written 2026-12-18; approved 2026-12-18 ("Approve step 1"), A + B + D as recommended, with [Revision 1](#revision-1--maintainer-answers-2026-12-18)'s answers. Option C filed as backlog item PF-20261218-F01.

Replaces: one-shot `v3/owa_launch_bound` ([PR #694](https://github.com/gulkily/v3/pull/694), open, to be closed unmerged when this cycle opens its PR; record on branch `feature/owa-launch-bound`).

**Cycle estimate: 0.55**

# Step 1: Solution Assessment — the installed app never opens to a blank screen

## Original Query

> I'm having a recurring issue with the ZenMemes web app where when I open the app, if my connection is not very good at the moment, it just displays a blank screen, sometimes for a very long time, and sometimes it just stays that way. Sometimes it turns white but then stays that way for a while, and I'm just trying to figure out, is this like a solvable issue, or is this just like a limitation of web apps? Because it's obviously not an acceptable user experience.

[With a screen recording: iPhone home-screen app, Xfinity 5G at full bars, about 11 s of black, then 23 s or more of plain white, nothing else.]

> Yes, please go ahead, full cycle

> Replace 694

## Understood Intent

Run a staged cycle that replaces the one-shot in PR #694. The bar is the maintainer's: on any connection, opening the app shows something useful within about a second and never sits blank.

## Problem

A launch waits on the network with nothing on screen: the worker bounds only some pages, resume jumps to pages it can't answer from the device, and a page whose headers arrive in time but whose body trickles in still shows white.

## Concepts touched

[Kept page copies](../../concepts/kept_page_copies.md) (A, B), [not-on-device page](../../concepts/not_on_device_page.md) (A), a launch trace (new candidate, D), [no-script presentation](../../concepts/no_script_presentation.md) (C).

## Option A — Bound every page (the #694 approach)

**Estimate: 0.25**

Any page with no kept copy must arrive whole within 3 s. If it doesn't, reader routes get the reader; every other page gets a Still loading page at its own address, which opens the real page as soon as it lands.

- Pros: already built and tested in a browser; closes all three holes; small.
- Cons: a resume to Unread or Messages still shows a placeholder, not content; doesn't help when the worker isn't there; still unchecked on a real phone.

## Option B — Launch only into pages the device holds

**Estimate: 0.35**

Keep a copy of every page the app opens (not only the listed ones), within the existing 150-page limit. Resume returns to the page left only if a copy of it is kept; otherwise it stays on the kept `/`. The launch then always paints from the device, and the network refreshes in the background through the existing new-version notice.

- Pros: the launch shows real content, not a placeholder; fixes the black stage at its cause.
- Cons: more pages kept per device (private pages like Messages included, on the user's own device only); a page never opened still needs A's bound.

## Option C — Make a cold launch fast without the worker

**Estimate: 0.60**

When iOS has cleared the app's storage, or on first install, no worker runs and none of A or B applies. The server would send a small static first screen at once and load the rest after, close to the approved [basic_welcome](../basic_welcome/basic_welcome_step1_solution_assessment.md) direction.

- Pros: covers the case nothing else does.
- Cons: biggest; overlaps the basic-first epic; we don't know how often it happens.

## Option D — A launch trace on the device

**Estimate: 0.20**

The app notes for each launch whether a worker answered, which page it went to, and when headers, body and first paint arrived, and keeps the last 20 on the device. Tools shows them with a copy button. No upload.

- Pros: tells us which hole a real launch fell into on the real phone, which no check here can; follows our rule on plain diagnostics.
- Cons: fixes nothing by itself.

## Recommendation

**A + B + D, cycle estimate 0.55.** B gives real content on resume, A stays as the safety net for pages never opened, and D checks both on the iPhone. C waits: if D's trace shows launches with no worker, C becomes the next cycle (or moves forward in the basic-first epic). A + B + D is one vertical slice behind the existing **Installed app opens instantly** flag.

Storage changes: none in every option (browser Cache Storage and device storage only; no read-model table, column or index).

## Questions

1. Is keeping copies of private pages (Messages, Unread) on the device acceptable, given they already sit in the browser's own cache?
2. Should the launch trace (D) be visible to every user in Tools, or only to operators?

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

## Revision 1 — maintainer answers (2026-12-18)

1. **Copies of private pages on the device: yes.** "Yes, that would be great, actually." B keeps Messages, Unread and other private pages the app opens.
2. **Launch trace: operators only.** D's Tools view and copy button are for operators.
3. **Option C is wanted, as its own task.** "We definitely want to fix the cold launch." Filed as [PF-20261218-F01](../../feedback/items/PF-20261218-F01.txt); not part of this cycle.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
