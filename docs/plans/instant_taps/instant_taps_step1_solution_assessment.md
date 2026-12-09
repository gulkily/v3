> **Feature plan:** [Step 1](./instant_taps_step1_solution_assessment.md) · [Step 2](./instant_taps_step2_feature_description.md) · [Step 3](./instant_taps_step3_development_plan.md) · Step 4

Debug mode: enabled
Effort study: railspike-effort / v3/instant_taps; [ledger](../effort_ledger/instant_taps.md); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), cycle 1
Status: Step 1 approved 2026-12-08 (Eastern): Option B; Option C logged as a future task

**Cycle estimate: 0.80**

# Step 1: Solution Assessment — taps answered from the device

## Original Query

Please review this video that demonstrates how atrociously slow navigating in the web app is and how broken it is in offline mode. Let's brainstorm how to improve on this.

Same thing is happening on the Rap Club website. And Claude, I'm honestly really frustrated with how atrociously slow the sites are, given that we've already downloaded all the data. It's in our local storage. Like, there's no fucking reason why when I go to the Rap Club music page and I click All instead of Liked, it takes seconds to load. I don't care if the server is overloaded. Like, there's no fucking excuse that it should be taking this long, because we've already downloaded all the data. And if we haven't downloaded data, we should download it and have it available, because I know that we can download the entire server database for the browser page in like a few seconds.

Yes, I like your plan. Please go ahead with writing step 1.

## Understood Intent

This cycle is the quick-fix half of the agreed plan. Every navbar and π-menu tap, and the All/Liked switch, gets answered from the device. Offline, no tap ever lands on Safari's "can't open the page" error. Rendering pages from the on-device database is the [epic](../device_first_checklist.md)'s later cycles, not this one.

Problem: a tap waits on the server even when the phone holds the page or its data, and offline most taps fail outright.

## What we found

- The recording (iPhone, installed app, 37 s): online, each nav tap took about 1.5–2 s, with a blank frame between pages. Offline, the app opened to Safari's error, and every π-menu tap went to it again. The error stayed after Wi-Fi returned.
- Prod has all three flags on: Fast navigation, Navbar pages from last copy and Installed app opens instantly.
- `navCopyTarget` in `service_worker.js` skips any address with a query string. All/Liked, sort and paging links (`/threads/?view=all&sort=newest`) always go to the server.
- `nav_cached_copy.js` lists navbar paths only from `.site-header .nav` and the account menu. The π-menu destinations are probably missing; the instant flag covers only reader routes.
- A page gets a kept copy only after a visit. Nothing fetches copies ahead of time.
- `offlineFallback` serves only `/`, `/threads/`, a thread, `/tags/` and a tag. Tools, Calendar, Music, Unread, Users and Gallery get nothing, so Safari shows its error.
- The public snapshot is 1.4 MB and downloaded in 1.4 s from a cloud box. Ilya's "a few seconds" holds.
- Unknown: why the app opened offline to Safari's error. Both start addresses have a fallback, so the worker was probably missing. A headless check from the cloud box was inconclusive because its proxy dropped connections.

## Concepts touched

[Navigation slots](../../concepts/navigation_slots.md) (used in every option); [busy page](../../concepts/busy_page.md) (used unchanged); [music section](../../concepts/music_section.md) (changed in B); *kept page copies* (proposed, every option); *offline reader* (proposed, every option).

## Option A — Keep more copies, and never show Safari's error

**Estimate: 0.55**

Storage changes: none. Copies live in the browser's Cache Storage; the read model is untouched.

The worker keeps copies under the full address, query string included. Every navbar and π-menu destination is listed. After launch, while idle, the worker fetches a copy of each listed page it doesn't hold. Offline, an address with no copy gets an in-app page: the site nav, "Not on this device yet," links to what the device holds, and an automatic retry when the connection returns. The Offline Reading page reports a missing worker and tap-to-page times.

- Pros: one file family (`service_worker.js`, `nav_cached_copy.js`, offline health); fixes the recording's failures; no server change.
- Cons: the first switch to a never-visited view still waits; idle fetches add server load at launch. Driver: Safari worker behavior; uncertainty: the missing-worker cause (range 0.45–0.80).

## Option B — A, plus All/Liked switches in the page

**Estimate: 0.80**

Storage changes: none

A, plus pages with the All/Liked switch carry both lists. The switch shows one or the other with no navigation, and the address updates. Without JavaScript the switch stays a link.

- Pros: Ilya's exact complaint answers instantly, even on a first switch.
- Cons: those pages grow by a second list; duplicated HTML until the epic renders from the database. Driver: page weight; uncertainty: which pages carry the switch.

## Option C — Start rendering lists from the device now

**Estimate: 1.60**

Storage changes: none

Skip ahead: the board, tag and Music lists render in the browser from the on-device snapshot.

- Pros: the end state, fastest taps.
- Cons: the epic's biggest cycle; it delays every quick fix; a staged cycle on its own.

## Recommendation

Option B. A alone leaves the switch Ilya named slow on first use. C belongs to the epic. The estimate stays under 1.0, so it is one cycle. Question for Step 2: which page did the Rap Club recording use, the Board or Music? `/tracks/` has no All/Liked switch in the code today.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Approval

Ilya, 2026-12-08 22:02 Eastern: "log a future task for c, agree with b for now. approved step 1". Option C is logged in `todo.txt` and is item 2 (`device_lists`) of the [epic](../device_first_checklist.md).

## Study snapshots

Scope: v1/B; baseline 5ffe2b0 (shallow clone). Intake recorded after source exposure (`service_worker.js`, `nav_cached_copy.js`, `pwa_registration.js`, `MusicPageController.php`, `BoardViewOptions.php`); pristine intake missing, not reconstructed. Single exposed rater; R1 hashes not re-verified in this session. Step 1 handoff: 0.80.

*— Claude (Opus 5.5) · 2026-12-09 UTC*
