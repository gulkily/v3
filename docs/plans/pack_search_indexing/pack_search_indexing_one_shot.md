Cycle: `v3/pack_search_indexing`; Mode: one-shot; Record/index: [plans index](../README.md), [effort ledger](../effort_ledger/pack_search_indexing.md).

Debug mode: disabled (no project marker)
Effort study: `railspike-effort`, protocol P2, reference R1; ledger [pack_search_indexing](../effort_ledger/pack_search_indexing.md)
Extended estimates: enabled (no real alternatives or work units; none recorded)

**Cycle estimate: 0.10**

Storage changes: none (one new optional `pack.txt` key; no read-model table, column or index, no canonical record format change)

Status: implemented and committed; next permitted action: maintainer review of the PR.

Original request: the maintainer, in the session setting up a server for a site run from a private site pack, chose "not indexed" for search engines. Offered option: "Disallow-all robots.txt plus a noindex header; v3 needs a small neutral cycle so a site pack can ask for this." Then, 2026-12-15: "Yes, please go ahead."

Authorization: that reply (2026-12-15) to "Should I start the small v3 change for a 'not indexed' pack setting while you set up the AWS account?" Scope: a site pack can say its site is not indexed; such a site serves a disallow-all `/robots.txt` and sends a noindex header on its responses. Excluded: per-path disallow rules, robots text for built-in sites, a feature flag, merge, deploy. Names stay neutral: nothing in this cycle names the pack's site or its subject.

Outcome and work type: application change. A pack may set `Search-Indexing: off` (or `on`, the default). With `off`:
- `GET /robots.txt` answers `User-agent: *` / `Disallow: /` instead of the allow-all file.
- Every response that goes through PHP carries `X-Robots-Tag: noindex, nofollow`, baked static pages included, since the front controller serves them.
- `./v3 pack check` prints the setting; any other value is a problem naming its line.
Sites without a pack, and packs that don't set it, are unchanged.

Approach and risks:
- A `pack.txt` key, not a feature flag: whether a site wants search engines is part of its identity, and the pack is where the operator already keeps that. It also keeps the decision in the private pack instead of the instance's flags.
- Failing closed: a pack with any problem is not used and the site falls back to `plain` (existing behaviour). If that pack's `pack.txt` still says `Search-Indexing: off`, the site keeps answering noindex, so a typo elsewhere in the pack doesn't open a not-indexed site to crawlers. The raw value is read from the same parse; no second reader.
- Header placement: once near the top of `FrontController::handleRequest()`, which every PHP-served request passes through, rather than in each controller. Files Apache serves directly (`/assets/*`, `favicon.ico`) carry no header; they are stylesheets, scripts, fonts and icons, and a disallow-all robots.txt covers them anyway.
- Risk: the header can't be observed in the CLI test harness (`headers_list()` is empty under the CLI SAPI). Mitigation: unit-test the decision (`ActiveSitePack::searchIndexingAllowed()`) and the robots body through `Application::handle()`, and check the real header with `php -S` and curl.

Reuse decisions: `SitePack` key lists, validation and `value()`; `ActiveSitePack` loading and `reset()`; the existing `/robots.txt` branch in `Application` and `sendText()`; the `X-Robots-Tag` header already used by `FrontController` for wait previews and the browser check; `scripts/pack_check.php` output; `tests/SitePackTest.php` and `tests/fixtures/site_pack/`. No new component.

Completion conditions: with `FORUM_SITE_PACK` naming a pack that says `Search-Indexing: off`, a request through the normal front controller (`php -S` with `public/router.php`) gets a disallow-all `/robots.txt` and an `X-Robots-Tag: noindex, nofollow` header on `/` and `/robots.txt`; with the key removed, `/robots.txt` is the allow-all file and no such header is sent; a bad value fails `./v3 pack check` with its line.

Concepts touched: [site pack](../../concepts/site_pack.md) changed (Boundary gains the indexing setting and its fail-closed rule); [feature flags](../../concepts/feature_flags.md) used unchanged (this is deliberately not a flag).

Verification and recovery plan: new and updated `SitePackTest` cases (setting read, bad value named, robots body on and off, fail-closed decision); `LlmsTxtRendererTest` still passes (its allow-all assertion covers sites without a pack); `./v3 test --smoke SitePackTest LlmsTxtRendererTest`; `./v3 pack check` on the test pack; `php -S` plus `curl -i` for the header and robots body with the setting on, off and absent. Full suite not run (maintainer runs it). Not checked on Apache; the request path is the same `index.php` rewrite. Recovery: revert the completion commit; packs that set the key then only get an "unknown key" warning.

Starting revisions and branch: `feat/pack-search-indexing` from `origin/main` `e7fb945`.

Planning commit: `f8935c9` (plan only, before any implementation edit).

Dated execution history:
- 2026-12-15: plan written after reading the `/robots.txt` route, `SitePack`, `ActiveSitePack`, `FrontController::handleRequest()` and `SitePackTest`.
- 2026-12-15: planning commit `f8935c9`; implemented as planned.
- 2026-12-15, correction within scope: the first draft counted only `off` as not indexed, so a misspelled value (`Off`, `no`) would have left a site indexed. Now anything but `on` counts as off, as well as being a problem `./v3 pack check` names. Same fail-closed rule as the plan; no scope change.
- 2026-12-15, docs: the reference notes that robots.txt and noindex only ask well-behaved crawlers, and points at Approved members only for keeping content from non-members.

Study history:
- Intake, 2026-12-15: **0.08**, judged after the earlier session's look at the robots route and the site-pack reference, before reading the loader or front controller. Single exposed Claude rater; measured time unknown.
- Execution entry, 2026-12-15: **0.10**. Revised up for the fail-closed read of an unusable pack and the header check outside the CLI harness.
- Closeout, 2026-12-15: retrospective **0.10**; scope as planned. The extra work was the fail-closed read and checking the header over HTTP, both expected at entry.

Outcome: a site pack can set `Search-Indexing: off`. That site's `/robots.txt` disallows everything, and every PHP-served response sends `X-Robots-Tag: noindex, nofollow`, baked pages included. This still holds while the pack has other problems; a bad value counts as off. `./v3 pack check` prints the setting. Sites without the key are unchanged. Files Apache serves straight from `public/assets/` carry no header (robots.txt covers them).

Changes: `SitePack` (key, validation, `searchIndexing()`), `ActiveSitePack::searchIndexingAllowed()`, the `/robots.txt` branch in `Application`, one header line at the top of `FrontController::handleRequest()`, `scripts/pack_check.php`, `docs/reference/site_pack.md` (Search engines section, table row, limits), `docs/concepts/site_pack.md`, `tests/SitePackTest.php`.

Verification:
- `./v3 test --smoke SitePackTest LlmsTxtRendererTest`: 556 run, 556 passed. New `SitePackTest::testSearchIndexingOffHidesTheSiteEvenWhileThePackIsBroken` covers key absent, off, off with the pack otherwise broken (pack not used, still disallowed), a bad value (problem with its line, counts as off) and on; the good-pack and `pack check` tests assert the default. `LlmsTxtRendererTest`'s allow-all assertion still passes for sites without a pack.
- `php -S 127.0.0.1:8793 -t public public/router.php` with a copy of the test pack, `curl -D -` on `/robots.txt` and `/`: key absent → allow-all body, no `X-Robots-Tag`; `off` → `Disallow: /` and `X-Robots-Tag: noindex, nofollow` on both; `off` with a duplicate `Display-Name` → the same.
- `./v3 pack check tests/fixtures/site_pack` prints `Search indexing: on`.
- Full suite not run (the maintainer runs it). Not checked on Apache: requests take the same `index.php` rewrite as `/llms.txt`.

Final review: diff checked against the planned file list; no new component; header set once in the front controller instead of per controller; existing `X-Robots-Tag: noindex` calls for wait previews and the browser check still replace it with plain `noindex`, which stays not indexed. Neutral names throughout; nothing names any pack's site. Concept entry updated.

Commit/merge/publication status: planning commit `f8935c9`; completion commit `0a93b59`; branch `feat/pack-search-indexing` pushed and PR opened; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-15.*
