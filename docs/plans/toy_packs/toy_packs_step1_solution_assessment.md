> **Feature plan:** [Step 1](./toy_packs_step1_solution_assessment.md) · [Step 2](./toy_packs_step2_feature_description.md) · [Step 3](./toy_packs_step3_development_plan.md) · [Step 4](./toy_packs_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/toy_packs` (standing P2 enrollment) · [ledger](../effort_ledger/toy_packs.md)
Extended estimates: enabled

Status: Step 1 approved 2026-12-25 (Option A; build so the Option B follow-up, toy_install, fits without rework)

**Cycle estimate: 0.85**

# Step 1: Solution Assessment — toy packs and a Toys page

## Original Query

> What if it was a content pack of sorts for v3 with its own separate repo? And there was a toys section it would be added to?

Follow-up answers, in order:

> Would it make sense to make three.js a separate pack? Or is this too complicated?
>
> What's the installation UI/mechanic?
>
> It could be fun to access site data and integrate it somehow?
>
> [Offline copies:] Yes, please. It would be great to have some toys whenever you're on a plane or something. And it would be great if we could pre-download them, so I don't unexpectedly get "toy unavailable" while already in airplane mode. Maybe it's opt-in or there's a one-time offer or something? Idk?
>
> [Where Toys lives:] Either the 404 page and/or a separate page like Tools but Toys.
>
> [Several toys per pack:] I think it can, but they can also be separate.
>
> [Site data for toys:] OK, maybe this can be a separate cycle? The rest sounds good, and we want to minimize "not saved" scenarios.

## Understood Intent

Ilya built a self-contained 3D model train set page (three.js r128, one HTML file) and wants it on v3 sites as an easter egg without adding third-party code to v3. A toy lives in its own repository as a pack, the way a [site pack](../../concepts/site_pack.md) does; v3 gains a Toys page that lists installed toys and runs them safely. Toys should be on the device before you need them offline. Giving toys site data is a separate later cycle.

Feedback items: none matches (searched `docs/feedback/items/` for toys, easter egg, train set; PF-20261129-F01 is an unrelated Engagify easter egg).

Problem: v3 has no way to offer small, self-contained interactive pages from outside its source, run them without trusting them, and keep them for offline use.

## Decisions already made

- A pack holds one or more toys (`Toy:` lines); the train set is a one-toy pack in its own repo, carrying three.js and its MIT licence there. v3's dependency delta is zero. The maintainer should confirm that an operator-installed pack is treated like a site pack's fonts under the dependency policy.
- No library packs yet. v3 serves pack files by content hash, so two toys with the same `three.min.js` share one download and one offline copy.
- Toys run in a sandboxed frame with scripts allowed but not the site's origin: no access to keys, sessions or site storage.
- Offline is on by default: the worker keeps every installed toy when the device is idle, the same way it keeps navbar pages, with a per-toy switch to turn it off. "Not saved" should only happen when the device refuses storage or hasn't visited since a toy was installed.
- Reached from a Toys page beside Tools, plus one link on the 404 page; behind a feature flag. Toys needs an icon in every nav icon set.
- Site data for toys (read-only message channel) is a later cycle, `toy_data`.

## Concepts touched

Toy pack (new, all options); [site pack](../../concepts/site_pack.md) (precedent, unchanged); [kept page copies](../../concepts/kept_page_copies.md) (extended to toys, A and B); [not-on-device page](../../concepts/not_on_device_page.md) (used); [navigation slots](../../concepts/navigation_slots.md) and [theme navigation icons](../../concepts/theme_navigation_icons.md) (new destination); [feature flags](../../concepts/feature_flags.md) (new flag).

## Option A — Packs installed like site packs, plus Toys page, sandbox and offline keeping

**Estimate: 0.85**

Storage changes: none. Packs are read from files; devices keep toys in the worker's cache.

The operator clones a pack beside the checkout and lists it in private config (`FORUM_TOY_PACKS`, one or more paths); `./v3 toys check` prints what each pack holds or names each mistake with file and line, like `./v3 pack check`. v3 copies toy files into the web root by content hash. The Toys page lists toys with name, icon, size, licences and a saved-on-this-device mark; each opens at `/toys/<name>/` inside the site's layout. The worker keeps toys by default.

- Pros: reuses the site pack shape operators already know; smallest safe slice; nothing fetched from outside while the site runs.
- Cons: installing or updating means a shell and `git pull`; no browser install.
- Driver: offline keeping of a sandboxed frame. A sandboxed frame without the site's origin may not go through the service worker, so the wrapper may have to load the toy from the cache itself. Uncertainty: that offline path (range 0.70–1.05).

*— Claude · 2026-12-25 UTC*

## Option B — Option A plus install, update and uninstall from Tools

**Estimate: 1.25**

Storage changes: none beyond A; installed packs live in a server folder outside the repository.

Everything in A, plus Tools → Toys → Install: paste a Git URL, v3 fetches it, shows its toys, files, size and licences, and installs it pinned to that commit. Update shows what changed before applying; Uninstall removes it. `./v3 toys add <url>` runs the same code.

- Pros: matches the install flow discussed; no shell needed after setup.
- Cons: the server fetches from outside at install time; a new root-only write action with failure, timeout and retry handling; above 1.0, so it should be split.
- Driver: safe fetch, pinning and update review on DreamHost. Uncertainty: git or archive download availability on shared hosting (range 1.05–1.50).

*— Claude · 2026-12-25 UTC*

## Option C — Toys as posts

**Estimate: 1.60**

Storage changes: likely a new attachment kind; would need its own read-model review.

Members post a toy as an attachment in a thread (the "HTML items" idea), and it plays in the thread and on the Toys page. Packs become one way among others to supply toys.

- Pros: anyone can share a toy; toys get threads, likes and discussion.
- Cons: arbitrary code from members needs moderation, review and stronger isolation; far beyond an easter egg.
- Driver: trust and moderation for member-supplied code. Uncertainty: wide (range 1.30–2.20).

*— Claude · 2026-12-25 UTC*

## Recommendation

Option A as this cycle: it ships the train set end to end (pack format and check, Toys page, sandbox, offline keeping, 404 link, flag, icons) as a viable vertical slice. Browser install from B becomes the next cycle, `toy_install`, and site data the one after, `toy_data`. An [epic checklist](../../railspike/docs/workflow/epic_checklist.md) for the three can be made on request.

Risk to settle before Step 3: whether a sandboxed toy can load its files offline through the worker, or whether the wrapper must hand them over from the cache.

*— Claude · 2026-12-25 UTC*

## Approval

2026-12-25: Ilya replied "approved step 1, anticipate option b follow-up". Option A is approved; Steps 2 and 3 should shape the pack folder, loader and Toys page so `toy_install` (browser and `./v3 toys add` install, update, uninstall) adds to them rather than replacing them.

## Study checkpoint

Step 1 handoff, 2026-12-25 UTC, single exposed Claude rater. Scope v1, recommended Option A. Starting revision `09e9f0a`; reference R1, protocol P2; R1 hashes not re-verified. Pristine intake missing: the site pack, kept-copies and worker code were read before rating. Intake and projected total **0.85**; options A 0.85, B 1.25, C 1.60, non-additive.
