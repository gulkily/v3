> **Feature plan:** [Step 1](./toy_packs_step1_solution_assessment.md) · [Step 2](./toy_packs_step2_feature_description.md) · [Step 3](./toy_packs_step3_development_plan.md) · [Step 4](./toy_packs_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/toy_packs` (standing P2 enrollment) · [ledger](../effort_ledger/toy_packs.md)
Extended estimates: enabled

Status: Step 2 approved 2026-12-25. Step 1 approved 2026-12-25 (Option A, anticipating `toy_install`), commit `1096a06`.

**Cycle estimate: 0.90**

# Step 2: Feature Description — toy packs and a Toys page

Storage changes: none. Packs are read from files; devices keep toys in the worker's cache.

## Problem

An operator can't offer small interactive pages, such as the 3D model train set, without putting their code into v3. Nothing would run them safely or keep them for offline use.

## User stories

- As an operator, I want to install a toy from its own repository so that v3 stays free of third-party code.
- As an operator, I want `./v3 toys check` to name each mistake in a pack so that I can fix it before I deploy.
- As a visitor, I want a Toys page that lists the site's toys so that I can find and play them.
- As a visitor who lands on a missing page, I want a small way into Toys so that a dead end turns into something fun.
- As a phone user about to fly, I want toys already saved on my device so that they play in airplane mode.
- As a member, I want toys kept away from my keys and session so that a toy can't act as me.

## Core requirements

- One loader reads every pack, whether `FORUM_TOY_PACKS` lists it or `toy_install` later installs it from Tools. A pack holds one or more toys, in `Key: value` files.
- A toy plays only inside a sandboxed frame that has no access to the site's origin, storage or session.
- With the Toys flag on, the worker keeps every installed toy when the device is idle, unless the visitor turns that toy off. Each toy shows whether it is saved on this device.
- A pack with a mistake is left out, never half-shown. The reason reaches `./v3 status`, Tools → System status and `./v3 toys check`, each naming the file and line.
- With the flag off, nothing changes: no nav item, no 404 link and no toy addresses.

## Delivery scope

Work type: application change.

## Completion boundary

- Normal entry: the Toys item in the nav, or the link on the 404 page.
- End-to-end outcome: on zenmemes.com with the train set pack installed, a visitor opens Toys, plays the train set, and later plays it again in airplane mode.
- Recovery: a toy not saved on this device says so offline and offers Try again, which plays it when the connection returns. A broken pack shows nowhere and names its problem.
- Release condition: merged and deployed behind the flag, with the train set pack installed on zenmemes.com and the iPhone check below done or reported unverified.

## Known user or environment

Ilya plays toys in the installed app on an iPhone SE (3rd gen), including in airplane mode.

- Failure to handle: opening a toy in the air that was never saved.
- Next action: the toy page says "Not saved on this device"; once online, Try again plays it and saves it.
- Check: the Toys page marks the toy saved, and it plays after switching on airplane mode.
- Evidence: that sequence replayed on his iPhone. A desktop browser check with offline emulation does not count.

## Risks

1. **A sandboxed toy may not load its files offline.** A frame without the site's origin may bypass the service worker. Validate first in Step 3 with a spike. Mitigation: the toy page reads the toy's files from the cache and hands them to the frame.
2. **iPhone storage.** Safari may refuse or evict cached files outside the installed app. Validate in the spike on the iPhone. Mitigation: the app already asks for persistent storage; saved marks show the true state.
3. **The dependency policy for packs.** Packs bring third-party code, like the train set's three.js. Ilya approved Step 2, which asked him to confirm with this approval that operator-installed packs are treated like site pack fonts; Step 3 records that rule where contributors will find it.
4. **Heavy toys on small phones.** A toy loads only when opened, never with the Toys page.

## Shared component inventory

- Pack reading and checks: reuse the patterns of [`SitePack.php`](../../../src/ForumRewrite/SitePack.php), [`ActiveSitePack.php`](../../../src/ForumRewrite/ActiveSitePack.php) and [`pack_check.php`](../../../scripts/pack_check.php): `Key: value` parsing, file-and-line errors, copying files into `public/assets/`. A separate toy pack reader is needed because a site pack describes one site identity.
- Settings: add `FORUM_TOY_PACKS` beside `FORUM_SITE_PACK` in [`PrivateConfigSchema.php`](../../../src/ForumRewrite/Support/PrivateConfigSchema.php).
- Status: extend the site pack lines in `./v3 status` and Tools → System status.
- Navigation: a Toys entry in [`resources/nav.txt`](../../../resources/nav.txt) gated like Music (`Needs:`), with icons in every set in [`theme-nav-icons.css`](../../../public/assets/theme-nav-icons.css), checked by `NavIconSetsTest`.
- Toys page look: reuse the Tools launcher buttons from [`tools.php`](../../../templates/pages/tools.php) and [`tools.css`](../../../public/assets/tools.css), not a new card.
- Flag: a new entry in [`FeatureFlagRegistry.php`](../../../src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php), off by default.
- 404 link: extend `RouteServices::notFound()` in [`RouteServices.php`](../../../src/ForumRewrite/Http/RouteServices.php).
- Offline: extend the worker's idle keeping in [`service_worker.js`](../../../public/service_worker.js) (`warmNavCopies`, `keepCopy`) and the Offline Reading page ([`offline_health.js`](../../../public/assets/offline_health.js)); unsaved toys fall back to the [not-on-device page](../../concepts/not_on_device_page.md) pattern.
- Errors: the [failure details](../../concepts/failure_details.md) disclosure.

## Concepts touched

New: toy pack (`docs/concepts/toy_pack.md`, written in Step 4). Extended: [kept page copies](../../concepts/kept_page_copies.md), [navigation slots](../../concepts/navigation_slots.md), [theme navigation icons](../../concepts/theme_navigation_icons.md), [feature flags](../../concepts/feature_flags.md). Precedent, unchanged: [site pack](../../concepts/site_pack.md).

## User flow

1. The operator clones the train set pack beside the checkout, runs `./v3 toys check`, adds it to `FORUM_TOY_PACKS`, turns on the Toys flag and deploys.
2. A visitor taps Toys and sees the train set with its icon, size and a saved mark.
3. They tap it; it plays inside the page, framed by the site's layout.
4. Meanwhile, the worker saves every installed toy while the device is idle.
5. In airplane mode, they open Toys and play the train set again.

## Success criteria

- The train set plays from the Toys page on zenmemes.com in Gloss, Gloss Dark and one pixel-art theme.
- A script in a toy can't read the site's storage or cookies. A browser check proves it.
- After one online visit to Toys, the train set plays offline in the installed app on Ilya's iPhone.
- A pack with a broken `pack.txt` is left out, and `./v3 toys check` names the file and line.
- With the flag off, the nav, the 404 page and every toy address behave as today.

*— Claude · 2026-12-25 UTC*

## Approval

2026-12-25: Ilya replied "approved step 2". The first pack is [gulkily/v3-toy-trains](https://github.com/gulkily/v3-toy-trains) (first commit `4330ac7`, three.js r128 in `vendor/`).

## Study checkpoint

Step 2 handoff, 2026-12-25 UTC, single exposed Claude rater. Scope v1/A, anticipating `toy_install`. Starting revision `1096a06`; R1/P2. Projected total 0.85 → **0.90** (new understanding: status and System status lines, and saved marks on Offline Reading).
