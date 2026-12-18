> **Feature plan:** [Step 1](./owa_never_blank_step1_solution_assessment.md) · [Step 2](./owa_never_blank_step2_feature_description.md) · [Step 3](./owa_never_blank_step3_development_plan.md) · [Step 4](./owa_never_blank_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./owa_never_blank_debug_log.md))
Effort study: `railspike-effort` / `v3/owa_never_blank`, standing P2 enrollment, reference R1 ([ledger](../effort_ledger/owa_never_blank.md))
Extended estimates: enabled. Stage figures are stage work, not summed into the cycle estimate.

Status: Step 3 written 2026-12-18; revised 2026-12-18 ([Revision 1](#revision-1--no-wait-before-first-paint)); approved 2026-12-18 ("approved step 3").

**Cycle estimate: 0.60**

# Step 3: Development Plan — the installed app never opens to a blank screen

Approved direction: Step 2 (approved 2026-12-18, commit `ef00dbe`), from Step 1 A + B + D.

Storage changes: none (browser Cache Storage and `localStorage` only; no read-model table, column or index).

## Enhancement requests

- 2026-12-18, maintainer question "how does it make its way onto my existing installed app": found that the worker's `activate` deletes the kept-copy cache on every worker update. Offered to fix it here; Step 2 was approved without objection. Within Step 2's requirement that launches paint from the device, so it is Stage 3, not new scope.

## Completion Contract

- Normal entry: tap the ZenMemes icon on the iPhone Home Screen.
- End-to-end outcome: with a worker running, nothing on the launch path waits on the network before first paint. The device answers at once with a kept copy, the offline reader, or Still loading. Fresh content follows through the existing new-version notice, or Still loading turns into the page.
- Recovery: Still loading opens the page by itself when it lands, with Try again and Board. Resume falls back to `/` when its target isn't kept.
- External verification: deploy to zenmemes.com; the maintainer opens the app on a poor connection on his iPhone and copies the launch log from Offline Reading.
- Release: the maintainer accepts the launch log. The flag stays **Installed app opens instantly** (`FORUM_OWA_INSTANT_LAUNCH_ENABLED`); turning it off restores today's behavior.

## Key Risks

- **High risk: the white stage may be a stylesheet, not the page.** The worker answers `/assets/` only from the offline reader's cache, which holds the reader's own assets; any other stylesheet waits on the network with no limit. Validate first in Stage 2 with a held stylesheet.
- **Still loading on healthy launches.** With no wait, a page the device has never held always shows Still loading first, even on a fast link (the live home page took 2.7 s to first byte from this workspace). Mitigation: Still loading looks like the app (header, nav, theme), not an error page; kept copies (Stages 4–5) make it rare; the launch log shows how often it happens.
- **High risk: kept pages after a key change or sign-out.** Private pages now sit on the device. Mitigation: the existing rule drops every copy on a key change; Stage 4 checks sign-out does the same.
- **Real-phone timing can't be replayed here.** Mitigation: the launch log (Stage 6) is the acceptance evidence.

## Stage 1

**Estimate: 0.08** (revised from 0.06)

- Goal: the device answers every launch at once: a page with no kept copy never waits on the network before first paint.
- Dependencies: none.
- Expected changes: start from #694 (commit `7bcc47e` on `feature/owa-launch-bound`), keeping its held late answers, the Still loading card in `offline_missing.php` and `offline_missing.js`, and its tests. Change its 3-second race to no wait: in the installed app, a reader route with no kept copy gets the offline reader at once; any other page gets Still loading at once, which opens the real page when the worker's held answer lands. Leave #694's one-shot record out; this cycle's Step 4 summary links it.
- Verification approach: `./v3 test --smoke OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest`; `tests/browser/owa_launch_bound.mjs` changed to expect first paint before any network answer.
- Estimate details: driver: changing #694's race and its tests; uncertainty: conflicts with `main` since `848ff8e`.
- Risks or open questions:
  - Impact: a reader route always opens in the reader first, then offers the server page through the notice. Early warning: browser check. Mitigation: Stage 4 keeps the server page, so the reader is used only for a route's first visit.
- Canonical components/API contracts touched: `networkFirstNavigation`, not-on-device page.

## Stage 2

**Estimate: 0.10**

- Goal: head resources never wait on the network when the device has seen them.
- Dependencies: Stage 1.
- Expected changes: first, a browser check that holds one stylesheet for 10 s on a kept page, to confirm or rule out the white stage. Then the worker keeps every same-origin `/assets/` response it fetches whose name carries a content hash (these never change), and answers them cache-first, as it already does for the reader's assets.
- Verification approach: the held-stylesheet check paints within 1 s; worker test that a hashed asset is kept and an unhashed one is not.
- Estimate details: driver: asset naming rules; uncertainty: assets referenced only by inline styles or late scripts.
- Risks or open questions:
  - Impact: cache growth. Early warning: Cache Storage size on Offline Reading. Mitigation: drop hashed assets no kept page names (Stage 3).
- Canonical components/API contracts touched: worker `fetch` handler, `cacheableRequest`, `CACHE_NAME`.

## Stage 3

**Estimate: 0.08**

- Goal: a worker update keeps kept copies and the assets they name.
- Dependencies: Stage 2.
- Expected changes: `activate` stops deleting the kept-copy cache and the hashed-asset store; it prunes hashed assets that no kept page names. Copies stay old until the network refreshes them, as today.
- Verification approach: worker test: install a new version with copies present; copies survive; an orphan asset goes.
- Estimate details: driver: one rule change; uncertainty: copies naming deleted assets.
- Risks or open questions: a copy from an old version shows old markup until refreshed. Accepted: same as any kept copy.
- Canonical components/API contracts touched: worker `activate`, `isOwnedCacheName`, `keepCopy`.

## Stage 4

**Estimate: 0.08**

- Goal: the installed app keeps every page it opens.
- Dependencies: Stage 1.
- Expected changes: in instant mode, `navCopyTarget` returns a target for any same-origin `GET` page the server allows keeping, not only listed paths and reader routes. The 150 limit, no-store and key-change rules stay. Check sign-out drops copies like a key change.
- Verification approach: worker tests: Messages answered from a copy on the second open; a no-store page is not kept; sign-out clears copies.
- Estimate details: driver: pages that must not be kept; uncertainty: which private pages send no-store today.
- Risks or open questions: see Key Risks (private copies).
- Canonical components/API contracts touched: `navCopyTarget`, kept page copies concept.

## Stage 5

**Estimate: 0.10**

- Goal: resume returns only to a kept page.
- Dependencies: Stage 4.
- Expected changes: the owa_resume script in `templates/layout.php` asks Cache Storage whether the saved address is kept before `location.replace()`. The page stays hidden for at most 150 ms while it asks, so nothing flashes; no copy or no answer means it stays on `/`.
- Verification approach: `tests/browser/owa_resume.mjs` extended: kept target opens from the device under a held server; unkept target stays on `/` and paints.
- Estimate details: driver: before-paint timing; uncertainty: Cache Storage speed on iPhone.
- Risks or open questions: the 150 ms hold adds to every resume launch. Mitigation: the log measures it.
- Canonical components/API contracts touched: owa_resume script, `NAV_COPY_CACHE` name from the browser runtime.

## Stage 6

**Estimate: 0.12**

- Goal: operators see the last 20 launches.
- Dependencies: Stages 1–5.
- Expected changes: `pwa_registration.js` records, per launch, whether a worker answered, the target, the answer kind (copy, network, reader, Still loading), and headers, full-page and first-paint times. Every device records; only operators see it. Offline Reading (`offline_health.js`) gets a Launches section shown before paint when the saved key is in the operator list (same test as the operator status pill), and the copyable report includes it.
- Verification approach: browser check: an operator sees entries, a member doesn't; report text contains them.
- Estimate details: driver: telling the worker's answer kind to the page; uncertainty: paint timing on iPhone.
- Risks or open questions: Offline Reading has no operator list offline. Mitigation: store the list when online, like the status pill.
- Canonical components/API contracts touched: `pwa_registration.js` tap times and missing-worker list, `offline_health.js` report, operator status test.

## Stage 7

**Estimate: 0.08**

- Goal: replay the reported failure and close out.
- Dependencies: Stages 1–6.
- Expected changes: one browser check emulating the recording: standalone, server held 30 s with a trickling body, resume to a kept page, an unkept page, and no worker. Update the kept page copies and not-on-device concepts, the flag description, and PF-20261218-F01's notes. Open the PR and close #694 unmerged with a link.
- Verification approach: smoke set plus changed tests; full suite not run. Then the maintainer's iPhone check after deploy.
- Estimate details: driver: browser harness; uncertainty: none material.
- Risks or open questions: a desktop pass is not acceptance (Step 2).
- Canonical components/API contracts touched: browser checks under `tests/browser/`.

## Revision 1 — no wait before first paint

2026-12-18. The maintainer, on the 3-second limit: "3 seconds is still very long", then on a proposed 1 second: "1 second is still too long". The limit is removed: the device answers every launch before the network does (Stage 1, Completion Contract, Key Risks). Other stages unchanged.

## Concepts touched

[Kept page copies](../../concepts/kept_page_copies.md) (every opened page; survives worker updates), [not-on-device page](../../concepts/not_on_device_page.md) (Still loading).

## Study checkpoint

2026-12-18, Step 3 handoff, Claude (single exposed rater), R1, scope v1 plus the Stage 3 enhancement: **0.60**, up from 0.55 for the stylesheet stage and the cache-survival fix.

2026-12-18, Step 3 Revision 1: **0.60** reaffirmed; Stage 1 stage work 0.06 → 0.08 (changing #694's race), within the cycle's margin.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
