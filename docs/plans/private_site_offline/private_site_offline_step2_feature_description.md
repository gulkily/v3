> **Feature plan:** [Step 1](./private_site_offline_step1_solution_assessment.md) · [Step 2](./private_site_offline_step2_feature_description.md) · [Step 3](./private_site_offline_step3_development_plan.md) · [Step 4](./private_site_offline_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/private_site_offline`; [host ledger](../effort_ledger/private_site_offline.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.85**

Step 1 approved 2026-12-02 (Option A, two slices); commit `f207d5b`.

## Problem

On an approved-members-only site, the installed app has no service worker, so Turn on notifications times out and offline reading never starts. Members of private sites get neither feature.

## Concepts touched

Service worker, offline reader, offline snapshot, private site (approved-members-only), member session, push subscription, sign-out.

## User stories

- As a member of a private site, I want to turn on notifications in the installed app so that I hear about DMs and replies.
- As a member of a private site, I want to read the board offline in the installed app, the way ZenMemes works offline.
- As a member signing out on a shared device, I want the private content saved on it removed.
- As an operator of a private site, I want the offline snapshot to reach only signed-in approved members.

## Core requirements

- Private sites register the same worker as public sites; its install succeeds even when the reader can't be fetched, so push never depends on offline reading.
- The worker fetches the reader, offline pages and snapshot with the member's session; the server serves the private snapshot and update only to a signed-in approved member, and never from a public cache.
- Signing out on a private site deletes the saved offline copies on that device (Step 1 open question; recommended answer assumed, change before approval if wrong).
- An expired session keeps the last saved copy readable offline and shows the refresh failure on `/offline/`, not an error loop.
- Push Details names the worker state (none, installing, waiting, active), the host and the private-site setting.

## Delivery scope

Work type: application change.

## Completion boundary

- Normal entry: installed app → Preferences → Turn on notifications; and `/offline/` → Refresh saved reader, then airplane mode.
- End-to-end: on JetLAG HQ, notifications turn on and a test arrives; with the phone offline, the Board and saved threads open from the members' snapshot.
- Recovery: a failed install or refresh shows a short message with Details; signing in again and tapping Refresh saved reader recovers.
- Release: slice 1 (push) can deploy on its own; slice 2 (offline reading) follows in the same cycle.

## Known user or environment

The maintainer's iPhone (iOS 18.7, Safari 26.5), JetLAG HQ installed to the home screen, signed in as an approved member. Today: 0 worker registrations, reader 401, snapshot 403. After slice 1, the `/offline/` page shows one active worker and Turn on succeeds. After slice 2, it shows a saved snapshot, and Board opens in airplane mode. Unaided next step on failure: Refresh saved reader or sign in again; evidence is the `/offline/` page output pasted back.

## Risks

- **Private content left on a device.** Validate in slice 2 that sign-out clears it; mitigation is clearing on sign-out plus the existing iPhone eviction.
- **Snapshot leaking through a static or shared cache.** Validate before slice 2 that the private snapshot is never written to the static public root; serve it through the member gate with private, no-store headers.
- **Snapshot builder is public-only by design.** It may skip content a private site treats as members-only. Check what it includes before Step 3; it may need a members' variant rather than a flag.
- **iPhone worker quirks.** Only real-device evidence counts for the reported failure; the browser test can't replay it.

## Shared component inventory

- `public/service_worker.js`: one worker for both modes; extend its install and fetch to send credentials on private sites. No second worker.
- `public/assets/pwa_registration.js` and `templates/layout.php`: reuse; stop excluding it on private sites.
- `src/ForumRewrite/Host/FrontController.php` (snapshot/update serving) and `Offline/OfflineSnapshotPublisher.php`, `PublicOfflineSnapshotBuilder.php`: extend with a member-gated path; reuse the private-site gate in `Application.php`.
- `Session/ViewerSessions.php` sign-out: hook cache clearing from the page side, reusing `nav_cached_copy.js`'s cache-delete pattern.
- `public/assets/push_preferences.js` Details and `public/assets/offline_health.js` checks: extend, no new diagnostics page.
- `tests/browser/push_preferences.mjs`: extend with private-site and no-worker cases.

## User flow

1. Member opens the installed private-site app while signed in; the worker registers and installs.
2. Preferences → Turn on notifications → allow → On.
3. The worker saves the reader and members' snapshot in the background.
4. Offline, the member opens Board and threads from the saved copy.
5. Signing out deletes the saved copy on that device.

## Success criteria

- On JetLAG HQ, Turn on notifications ends in On and Send a test arrives.
- `/offline/` on the same phone shows an active worker, a saved snapshot and a current revision.
- Board and a saved thread open in airplane mode.
- Signed out, the snapshot returns 401, and `/offline/` shows no saved copy.
- Public sites (ZenMemes) behave as before; existing offline and push browser tests pass.

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Enhancement Requests

- 2026-12-02: Push Details reports worker state and private-site flag (from Step 1); in scope.
- 2026-12-02: Push Details includes the host (debug-log finding); in scope.

## Study checkpoint

2026-12-02T19:14Z — Step 2 handoff. Scope v1/A. Projected total **0.85 reaffirmed**; the public-only snapshot builder is the main uncertainty. Baseline `f207d5b`, R1/P2, single exposed Claude rater.
