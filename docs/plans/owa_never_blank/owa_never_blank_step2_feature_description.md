> **Feature plan:** [Step 1](./owa_never_blank_step1_solution_assessment.md) · [Step 2](./owa_never_blank_step2_feature_description.md) · [Step 3](./owa_never_blank_step3_development_plan.md) · [Step 4](./owa_never_blank_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./owa_never_blank_debug_log.md))
Effort study: `railspike-effort` / `v3/owa_never_blank`, standing P2 enrollment, reference R1 ([ledger](../effort_ledger/owa_never_blank.md))
Extended estimates: enabled

Status: Step 2 written 2026-12-18; approved 2026-12-18 ("approved step 2").

**Cycle estimate: 0.55**

# Step 2: Feature Description — the installed app never opens to a blank screen

Approved direction: Step 1 Options A + B + D with Revision 1's answers (maintainer, 2026-12-18: "Approve step 1"; approval commit `4922c9d`). Option C (cold launch with no worker) is backlog item PF-20261218-F01, outside this cycle.

## Problem

Opening the installed app on a weak connection can show black, then white, for half a minute or more. The app waits on the network even when the phone already holds a usable page.

## User stories

- As a member opening the app on a bad connection, I want to see the page I left, or the Board, at once, so that the app feels like an app and not a stalled website.
- As a member opening a page the phone has never held, I want a visible "Still loading" state within a few seconds, so that I know the app is working.
- As the operator, I want each launch's timings recorded on my phone, so that I can tell which wait a slow launch fell into.

## Core requirements

- A launch paints from the device whenever the device holds the page: resume returns to the page left only when a kept copy of it exists; otherwise it stays on the kept `/`.
- The app keeps a copy of every page it opens, private pages such as Messages and Unread included, within the existing 150-copy limit. A key change drops every copy, as today.
- A page with no kept copy must arrive whole within 3 seconds. Otherwise reader routes open in the offline reader, and every other page shows Still loading at its own address and opens itself when the answer lands.
- The phone records the last 20 launches: whether a worker answered, the target page, whether a copy answered, and the times of headers, full page and first paint. Operators see them on the Offline Reading page with a copy button; nothing is uploaded.
- Everything sits behind the existing **Installed app opens instantly** flag, in the installed app only. Browser tabs and form posts behave as now.

Storage changes: none (browser Cache Storage and device storage only; no read-model table, column or index).

## Delivery scope

Work type: application change (service worker, layout scripts, the not-on-device page, the Offline Reading page).

## Completion boundary

- Normal entry: tap the ZenMemes icon on the Home Screen.
- End-to-end outcome: something useful shows within about a second when a copy exists, and within about 3 seconds otherwise; fresh data arrives behind it through the existing new-version notice.
- Recovery: Still loading opens the real page by itself; Try again and Board stay available.
- Release: deployed to zenmemes.com and accepted by the maintainer on his iPhone.

## Known user or environment

The maintainer, iPhone home-screen app, Xfinity 5G with full bars but little throughput. Failure to handle: the 11 s black and 23 s white launch from the recording. His next action, unaided: wait about 3 seconds, or tap Board. He verifies by opening the app on a poor connection; the launch trace on Offline Reading is the evidence. A desktop browser check with a held server does not count as acceptance.

## Risks

- **The white stage may be the theme stylesheet, not the page.** Impact: a kept page still paints white while a stylesheet waits. Validate first in Step 3 by checking which head resources the worker answers from cache. Mitigation: answer them from the device the same way.
- **The trace can't see a launch with no worker.** Impact: a cold launch shows up only as an existing "no worker" entry. Mitigation: that case is PF-20261218-F01; the trace still counts it.
- **More copies on the device.** Impact: private pages sit in Cache Storage. Accepted by the maintainer; key change and the 150 limit still clear them.
- **Real-phone timing can't be replayed here.** Mitigation: the trace makes the maintainer's launches the acceptance evidence.

## Shared component inventory

- Kept page copies (`public/service_worker.js`: `navCopyTarget`, `keepCopy`, `INSTANT_KEPT_LIMIT`): extended so every opened page is kept; no new cache.
- Resume (`templates/layout.php`, owa_resume script): extended to check for a kept copy before `location.replace()`.
- Not-on-device page (`templates/pages/offline_missing.php`, `public/assets/offline_missing.js`): gains the Still loading state, as in #694; no new route.
- #694's bound (`boundedNetwork`, `wholeAnswer`, held late answers): reused from branch `feature/owa-launch-bound`, not rewritten.
- Launch evidence (`public/assets/pwa_registration.js` tap times and missing-worker list; `public/assets/offline_health.js` and its copyable report): extended with launch entries, not a new page or store.
- Operator gate: the existing client-side viewer state, decided before paint per AGENTS.md.

## Concepts touched

[Kept page copies](../../concepts/kept_page_copies.md) (rules change: every opened page), [not-on-device page](../../concepts/not_on_device_page.md) (Still loading state).

## Simple user flow

1. The member left Messages an hour ago and taps the app icon.
2. The app answers `/` from its copy and sees that Messages is kept; it opens Messages from its copy at once.
3. A fresh Messages loads behind it; if it differs, the new-version notice appears.
4. Later the member opens a profile never visited; after 3 seconds Still loading shows, then the profile opens by itself.
5. The operator opens Offline Reading and copies the last launches.

## Success criteria

- On the maintainer's iPhone, on a poor connection, a launch with a kept target shows content within about 1 second in the trace.
- No launch in the trace shows more than about 3 seconds before first paint while a worker is running.
- Browser checks with a held server: resume to a kept page paints from the device; to an unkept page, Still loading appears by about 3 seconds.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
