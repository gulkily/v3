> **Feature plan:** [Step 1](./private_site_offline_step1_solution_assessment.md) · [Step 2](./private_site_offline_step2_feature_description.md) · [Step 3](./private_site_offline_step3_development_plan.md) · [Step 4](./private_site_offline_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/private_site_offline`; [host ledger](../effort_ledger/private_site_offline.md). Standing P2 enrollment.

Extended estimates: enabled

Cycle estimate: 0.85

## Original Query

(Pasted report from Preferences → Notifications on the installed JetLAG HQ app, iPhone:)

> Action: Turn on notifications · Step: service worker · Error: Timeout: No answer after 10 s · Permission: granted · Installed app: yes · Online: yes · Page: /tools/preferences/

(Then the Offline Reading page from the same phone: 0 worker registrations, no cache, published snapshot HTTP 403, current reader HTTP 401.)

> I want offline reading too

## Understood Intent

On an approved-members-only site (JetLAG HQ), signed-in members should get push notifications and offline reading in the installed app, as they do on public sites like ZenMemes.

## Problem statement

Private sites never register the service worker, and the worker can't install there anyway: its install fetches the reader without cookies (401), and the server serves no snapshot on private sites.

## Concepts touched

Service worker, offline reader, offline snapshot, approved-members-only (private site), push subscription, session cookie.

## Option A — Members' snapshot behind the session

**Estimate: 0.85**
Driver: snapshot serving and worker fetches both change; uncertainty is how sign-out and expired sessions should treat saved copies.

Register the worker on private sites too. The worker fetches the reader, pages and snapshot with the member's session cookie. The server serves the private site's snapshot only to a signed-in approved member. Push comes with it, because it's the same worker. Signing out clears the saved copies. When the session lapses, the app keeps the last copy and tries again later.

- Pros:
  - Offline reading on a private site looks and works the same as on ZenMemes.
  - One worker, one install path; push needs no separate mode.
- Cons:
  - Private content sits on the device until sign-out or eviction.
  - Server and worker change together; harder to ship in a hurry.

## Option B — Push-only worker now, offline reading later

**Estimate: 0.30** (push slice alone)
Driver: install path branching; low uncertainty.

On private sites, register the worker in a mode that skips the reader and snapshot. Push and notification taps work; offline reading follows as Option A in a later cycle.

- Pros:
  - Fixes the reported failure quickly.
- Cons:
  - Doesn't deliver offline reading; the worker's install logic changes twice.

## Option C — Keep what the member has read

**Estimate: 0.55**
Driver: reuse of the existing navbar cached-copy cache; uncertainty is coverage.

No snapshot. The worker keeps a copy of each private page the member opens and serves it offline.

- Pros:
  - Only stores what the member already saw; no server snapshot work.
- Cons:
  - Unvisited threads are missing offline; differs from ZenMemes's offline reader, against keeping offline as close to online as possible.

## Recommendation

Option A, built in two vertical slices inside this cycle: first register the worker on private sites and let its install succeed without the reader (push works, and Details names the worker state), then add the member-gated snapshot and reader. The first slice is releasable on its own, so push isn't held up by offline reading.

Open question for Step 2: on sign-out, clear saved private copies immediately (recommended), or keep them until the next member signs in?

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Enhancement Requests

- 2026-12-02: Push Details should report worker registration state (none / installing / active) and the private-site flag. Folded into slice 1 of the recommendation.

## Study checkpoint

2026-12-02T19:10Z — Step 1 handoff. Scope v1, recommended Option A (two slices). Starting revision `0d7ba5f`, R1/P2; R1 hashes not re-verified. Single exposed Claude rater; pristine intake missing (diagnosis preceded the cycle). Intake and projected total **0.85**; option estimates A 0.85, B 0.30, C 0.55, non-additive.
