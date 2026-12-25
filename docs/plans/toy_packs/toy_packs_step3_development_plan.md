> **Feature plan:** [Step 1](./toy_packs_step1_solution_assessment.md) · [Step 2](./toy_packs_step2_feature_description.md) · [Step 3](./toy_packs_step3_development_plan.md) · [Step 4](./toy_packs_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/toy_packs` (standing P2 enrollment) · [ledger](../effort_ledger/toy_packs.md)
Extended estimates: enabled

Status: Step 3 approved 2026-12-25 (committed and pushed at Ilya's request; Step 4 began 2026-12-25). Step 2 approved 2026-12-25, commit `51c5b06`.

**Cycle estimate: 1.00**

# Step 3: Development Plan — toy packs and a Toys page

Storage changes: none. Packs are read from files; toy files are copied into `public/assets/`; devices keep toys in the worker's caches.

## Completion Contract

- Normal entry: the Toys nav item, or the link on the 404 page, with `FORUM_TOYS_ENABLED` on and at least one pack listed in `FORUM_TOY_PACKS`.
- End-to-end outcome: on zenmemes.com, a visitor opens Toys, plays the train set inside the site's layout, and plays it again in airplane mode after one online visit.
- Required recovery: an unsaved toy opened offline says "Not saved on this device" with Try again, which plays it once the connection returns. A broken pack is left out and named, with file and line, in `./v3 toys check`, `./v3 status` and Tools → System status.
- Deployment and external verification: merged and deployed behind the flag; the operator clones [gulkily/v3-toy-trains](https://github.com/gulkily/v3-toy-trains) beside the checkout and lists it. Ilya replays the airplane-mode check on his iPhone SE in the installed app; until then it is reported unverified.
- Release condition: the above, with the flag off leaving the nav, the 404 page and every toy address as they are today.

## Key Risks

1. **High risk:** **a toy reading members' keys or session.** Impact: a toy acts as the member. Early validation: Stage 5 browser check that a script in the toy cannot read `localStorage`, `document.cookie` or the parent page. Mitigation: `sandbox="allow-scripts"` without `allow-same-origin`, and no message channel in this cycle.
2. **A sandboxed toy may not load its files offline.** Impact: toys fail in airplane mode. Early validation: Stage 1 spike, before any dependent work. Mitigation: the toy page reads the toy's files from the cache and hands them to the frame.
3. **iPhone storage limits and eviction.** Impact: "Saved" marks that lie. Early validation: Stage 1 on the iPhone. Mitigation: the installed app already asks for persistent storage; saved marks read the cache rather than remember a past success.
4. **Toy files changing under a kept copy.** Impact: a stale or broken toy offline. Mitigation: toy files are published under a folder named by their content hash, so a changed pack gets new addresses and old copies age out.

## Stage 1

**Estimate: 0.10**

- Goal: settle how a sandboxed toy loads its files, online and offline, before anything depends on it.
- Dependencies: none.
- Expected changes: an uncommitted spike page that frames the train set from a hashed folder under `public/assets/`, with the worker keeping it; a short decision note added to this plan.
- Verification approach: Chromium and WebKit with offline emulation; then Ilya's iPhone SE in the installed app, airplane mode on. Record whether the framed toy's own requests reach the worker.
- Estimate details: driver: worker behaviour for opaque-origin frames differs by browser; uncertainty: needing the cache handoff path (range 0.05–0.20).
- Risks or open questions:
  - Impact: picks the loading design for Stages 5 and 6.
  - Early warning / validation: a framed toy that loads online but fails offline in either engine.
  - Mitigation: the toy page fetches the toy's files (which the worker serves from its cache) and passes them to the frame as blob addresses.
- Canonical components/API contracts touched: [`service_worker.js`](../../../public/service_worker.js) `HASHED_ASSET`, `keepAssets` (read only).

## Stage 1 decision — how a toy gets its files

2026-12-25: the toy page fetches the toy's files, writes them into the toy's HTML as `data:` addresses, and hands the frame one document through `srcdoc`.

| Loading design (`sandbox="allow-scripts"`) | Online | Server off |
| --- | --- | --- |
| Frame opens the toy's own address | plays | fails |
| Handed over as `blob:` addresses | three.js refused | three.js refused |
| Handed over as `data:` addresses | plays | plays |

The result was the same in Chromium 159, WebKit 26.6 and Firefox 155, with the real train set. The framed toy's own requests never reached the worker; the toy page's did. The toy could not read `localStorage`, IndexedDB, the parent page or the session cookie.

- Risk 2's mitigation named blob addresses. Those don't work from an opaque origin, so `data:` addresses take their place.
- Refined in Stage 2: v3 writes the `data:` addresses once, when it publishes the toy, so the toy page fetches one ready document. This leaves less code in the browser and one file per toy to keep.
- Limit: a toy's files must be named in its HTML or CSS. A file that a script asks for later is not handed over.
- New finding for Stage 3: a toy's HTML opened directly under `/assets/` would run on the site's own origin, outside the sandbox. Published toy files must never be served as a page.
- Open: the iPhone SE replay (Stage 8). WebKit on Linux does not stand in for it.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 2

**Estimate: 0.15**

- Goal: a toy pack format and `./v3 toys check`.
- Dependencies: none.
- Expected changes: `pack.txt` in `Key: value` form: `Schema: toy-pack-v1`, one `Toy:` line per toy (slug, name, entry file, icon file, one-line description), `License:` lines. A new `ToyPack` reader with `fromFolder(string $path): ToyPack` and `problems(): list<string>`, each problem naming file and line. A new `scripts/toys_check.php` behind `./v3 toys check [path]`.
- Verification approach: `ToyPackTest` with a good pack, a two-toy pack, and broken packs (missing entry file, bad slug, unknown key), each giving one plain message with file and line.
- Estimate details: driver: following SitePack's parsing rules exactly; uncertainty: low.
- Risks or open questions: a format that `toy_install` can't reuse. Mitigation: the reader takes only a folder path and doesn't care how the folder got there.
- Canonical components/API contracts touched: reuse the parsing and error style of [`SitePack.php`](../../../src/ForumRewrite/SitePack.php) and [`pack_check.php`](../../../scripts/pack_check.php); a separate reader because a site pack describes one site identity.

## Stage 3

**Estimate: 0.15**

- Goal: load listed packs, publish their files, and report problems.
- Dependencies: Stage 2.
- Expected changes: `FORUM_TOY_PACKS` (one or more folder paths) in [`PrivateConfigSchema.php`](../../../src/ForumRewrite/Support/PrivateConfigSchema.php) and `DeploymentSettings`. A new `ActiveToyPacks` with `packs(): list<ToyPack>` and `problems(): list<string>`, reading folders from a list of sources so `toy_install` can add its managed folder later. Toy files copy into `public/assets/toys/<slug>-<hash12>/`, rewritten only when their content changes. Lines in `./v3 status` and the Instance card in Tools → System status.
- Verification approach: tests for two packs, one broken pack left out with its reason, unchanged files not rewritten, and pack folder paths kept out of the Instance card.
- Estimate details: driver: mirroring site pack publishing and status lines; uncertainty: low.
- Risks or open questions: `public/assets` not writable. Mitigation: the same plain error the site pack gives.
- Canonical components/API contracts touched: [`ActiveSitePack.php`](../../../src/ForumRewrite/ActiveSitePack.php) `publishAssets` pattern; `CodebaseStateController::sitePackState()` extended with toy pack lines.

## Stage 4

**Estimate: 0.15**

- Goal: the flag, the Toys nav item and the Toys page.
- Dependencies: Stage 3.
- Expected changes: `FORUM_TOYS_ENABLED` in [`FeatureFlagRegistry.php`](../../../src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php), off by default, in its presentation group. `toys` added to `NavDefinition::NEEDS` and met when the flag is on and a pack loaded; a Toys entry in [`resources/nav.txt`](../../../resources/nav.txt). Icons in every set in [`theme-nav-icons.css`](../../../public/assets/theme-nav-icons.css). A `/toys/` page listing each toy as a Tools launcher button with icon, name, size and licences, plus a saved-mark slot that Stage 6 fills before paint. Without JavaScript the list shows with "Needs JavaScript".
- Verification approach: `NavIconSetsTest`; a route test that `/toys/` is 404 with the flag off; visual check in Gloss, Gloss Dark and Word97.
- Estimate details: driver: the icon in seven sets; uncertainty: low to moderate.
- Risks or open questions: copy creep. Mitigation: no explanatory text beyond each toy's own description.
- Canonical components/API contracts touched: [`tools.php`](../../../templates/pages/tools.php) and [`tools.css`](../../../public/assets/tools.css) launcher buttons; Music's `Needs:` precedent.

## Stage 5

**Estimate: 0.15**

- Goal: play a toy safely, and link Toys from the 404 page.
- Dependencies: Stages 1 and 4.
- Expected changes: `/toys/<slug>/` renders the site layout around a sandboxed frame, loaded the way Stage 1 chose. An unknown slug gets the ordinary 404. `RouteServices::notFound()` adds one Toys link when the flag is on and a toy exists.
- Verification approach: Playwright check that a probe toy cannot read `localStorage`, `document.cookie` or `parent.document`; the train set plays at desktop and phone widths; the 404 link appears and disappears with the flag.
- Estimate details: driver: frame sizing and layout on phones; uncertainty: low after Stage 1.
- Risks or open questions:
  - Impact: a frame with too many permissions undoes Risk 1.
  - Early warning / validation: the probe toy check runs in the stage's tests.
  - Mitigation: one place builds the frame; the probe test pins its attributes.
- Canonical components/API contracts touched: [`RouteServices.php`](../../../src/ForumRewrite/Http/RouteServices.php) `notFound()`; the site layout and [failure details](../../concepts/failure_details.md) disclosure.

## Stage 6

**Estimate: 0.20**

- Goal: keep toys on the device by default, and say honestly which are saved.
- Dependencies: Stages 1 and 5.
- Expected changes: when idle, the worker keeps every installed toy's page and files, after the navbar copies, unless the visitor turned that toy off. Toy folders join the hashed assets that are kept indefinitely. A per-toy Keep offline switch on the Toys page, held on the device. Saved marks on the Toys page and on Offline Reading, read from the caches before paint. An unsaved toy opened offline shows the [not-on-device page](../../concepts/not_on_device_page.md) pattern with Try again.
- Verification approach: Playwright with offline emulation: visit Toys online, go offline, play the train set; turn a toy off and confirm it is dropped and marked Not saved; Try again recovers once online.
- Estimate details: driver: worker changes and honest saved marks; uncertainty: Safari eviction (range 0.15–0.30).
- Risks or open questions:
  - Impact: phone storage pressure from large toys.
  - Early warning / validation: the Toys page shows each toy's size, and Offline Reading shows the total kept.
  - Mitigation: toys are kept after page copies, and the per-toy switch frees space.
- Canonical components/API contracts touched: [`service_worker.js`](../../../public/service_worker.js) `warmNavCopies`, `keepAssets`, `HASHED_ASSET`; [`offline_health.js`](../../../public/assets/offline_health.js); [kept page copies](../../concepts/kept_page_copies.md).

## Stage 7

**Estimate: 0.10**

- Goal: make the train set a real pack and document toy packs.
- Dependencies: Stage 2.
- Expected changes: `pack.txt` in gulkily/v3-toy-trains (its own commit there). A new concept `docs/concepts/toy_pack.md` and reference `docs/reference/toy_pack.md`. A sentence in CONTRIBUTING's dependency policy: a pack the operator installs brings its own code and licences, like a site pack's fonts, and v3 itself gains none. Concept inventory updates for kept page copies, navigation slots, theme navigation icons and feature flags.
- Verification approach: `./v3 toys check` passes on the train set; concept checks pass.
- Estimate details: driver: writing; uncertainty: low.
- Risks or open questions: none material.
- Canonical components/API contracts touched: [`docs/reference/site_pack.md`](../../reference/site_pack.md) as the documentation model.

## Stage 8

**Estimate: 0.10**

- Goal: acceptance and release.
- Dependencies: Stages 1–7.
- Expected changes: none beyond fixes found here; the implementation record.
- Verification approach: smoke set plus the cycle's tests (full suite not run); final diff review; icon check in each affected theme; PR opened. After merge and deploy behind the flag, the operator installs the train set pack. Ilya replays the airplane-mode check on his iPhone SE: open Toys online, confirm the Saved mark, switch on airplane mode, play the train set; then an unsaved toy shows Not saved and recovers with Try again. A desktop offline check does not count for this.
- Estimate details: driver: depends on Ilya's iPhone replay; uncertainty: low for the work, open for timing.
- Risks or open questions: the replay may wait for Ilya. Mitigation: the implementation summary reports it unverified until he replays it.
- Canonical components/API contracts touched: none new.

## Concepts touched

New: toy pack (Stage 7). Extended: [kept page copies](../../concepts/kept_page_copies.md) (Stage 6), [navigation slots](../../concepts/navigation_slots.md) and [theme navigation icons](../../concepts/theme_navigation_icons.md) (Stage 4), [feature flags](../../concepts/feature_flags.md) (Stage 4). Used: [not-on-device page](../../concepts/not_on_device_page.md), [failure details](../../concepts/failure_details.md). Precedent, unchanged: [site pack](../../concepts/site_pack.md).

## Approval

2026-12-25: after "approved step 3" arrived before this plan was written, Ilya asked to "commit and push step 3 but do not begin" once it was delivered. Recorded as approval of this plan; Step 4 waits until he asks to begin.

## Study checkpoint

Step 3 handoff, 2026-12-25 UTC, single exposed Claude rater. Scope v1/A, anticipating `toy_install`. Starting revision `51c5b06` (branch base `09e9f0a`; main has moved, and implementation will start from fresh main). R1/P2. Projected total 0.90 → **1.00** (new understanding: the Stage 1 spike, the iPhone replay stage, and seven icon sets). Stage estimates 0.10, 0.15, 0.15, 0.15, 0.15, 0.20, 0.10, 0.10; the cycle estimate is judged separately, not summed.

*— Claude · 2026-12-25 UTC*
