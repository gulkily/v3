> **Feature plan:** [Step 1](./front_page_discoveries_step1_solution_assessment.md) · [Step 2](./front_page_discoveries_step2_feature_description.md) · [Step 3](./front_page_discoveries_step3_development_plan.md) · [Step 4](./front_page_discoveries_step4_implementation_summary.md)

# Step 4: Implementation Summary — Front page discoveries

Cycle: `v3/front_page_discoveries`. Step 3 approved 2026-12-14, commit `94e396f` (planning history verified: Step 1 `84c3419`, Step 2 `3a93a07`; earlier draft commits labeled "not approved" are disclosed in each step). Feature branch `feat/front-page-discoveries` from `plans/front-page-discoveries` at `94e396f`. Epic: [Discoveries checklist](../discoveries_checklist.md), item 1.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/front_page_discoveries`; host ledger [front_page_discoveries.md](../effort_ledger/front_page_discoveries.md). Standing P2 enrollment.

Extended estimates: enabled. Original stage estimates copied from Step 3; copying is not a new rating.

**Cycle estimate: 0.45** (Step 4 entry: Step 3 projection reaffirmed, same rater, 2026-12-14)

Storage changes: none.

Baseline: `./v3 test --smoke ZenStripTest` before any change: 529 run, 529 passed.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 1 - Shared tag rule

**Original estimate: 0.05**
**Retrospective stage work: 0.05**

- Changes:
  - New `src/ForumRewrite/ReadModel/ApprovedThreadTags.php`: `condition(array $tags, string $paramPrefix = 'tag'): array` returns the approved-member tag condition and its parameters.
  - `src/ForumRewrite/ReadModel/ZenStrip.php`: `listSql()` calls it; ordering and output unchanged.
- Verification:
  - `./v3 test --smoke ZenStripTest GalleryPageTest`: 533 run, 533 passed (baseline 529 smoke plus the named tests).
- Notes:
  - `PromptLibrary.php` writes the same rule for one tag inside a CASE expression; left as is, since it needs the result as a column rather than a filter. Not in this cycle's scope.
- Estimate details: original scope unchanged; uncertainty low; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Setting and flag

**Original estimate: 0.08**
**Retrospective stage work: 0.07**

- Changes:
  - `src/ForumRewrite/SiteProfileRegistry.php`: `homePage` accepts `discoveries`; a profile choosing it must name `discoveryTags`; new `discoveryTags()`. The `zenmemes` profile sets `homePage => discoveries` and `discoveryTags => ['discovery']`.
  - `src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php`: `FORUM_DISCOVERIES_HOME_ENABLED` ("Discoveries home page"), site-mutable, default off, group EXPERIENCE.
  - Tests: `SiteProfileRegistryTest` (only zenmemes chooses discoveries; validation names the three choices and the missing tags); `FeatureFlagEvaluatorTest` lists the new flag.
- Verification:
  - `./v3 test --smoke SiteProfileRegistryTest FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest`: 551 run, 550 passed, 1 failed (`testRegistryListsCurrentPublicFlags`, the expected-flag list); fixed by listing the new flag.
  - Rerun `./v3 test FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest SiteProfileRegistryTest`: 51 run, 51 passed.
- Notes:
  - Until Stage 4, `homePage => discoveries` changes nothing: `/` only special-cases `gallery`.
- Estimate details: original scope unchanged; uncertainty low; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 3 - Selection

**Original estimate: 0.08**
**Retrospective stage work: 0.06**

- Changes:
  - New `src/ForumRewrite/ReadModel/Discoveries.php`: `load(PDO $pdo, array $tags, DateTimeImmutable $now, int $limit = 6): array` returns `lead` (the newest discovery, only while under 24 hours old) and `earlier`, newest first. `isLeading()` holds the 24-hour rule. Selection uses Stage 1's `ApprovedThreadTags` and `ThreadKeysetPage::listedRootsSql()`.
  - New `tests/DiscoveriesTest.php`: newest leads and the rest follow; pending authors, pending labelers, unsigned posts, removed labels and retracted threads never count, though newer; the lead at 23:59:59 and gone at exactly 24 hours; empty tags and no matches; the row fields; tags match case-insensitively.
- Verification:
  - `./v3 test DiscoveriesTest ZenStripTest`: 10 run, 10 passed.
- Notes:
  - The lead's age is measured from the root post's `created_at`, the time the author's post says, as Step 2 states ("24 hours from its posting").
- Estimate details: original scope unchanged; uncertainty low; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 4 - The page

**Original estimate: 0.12**
**Retrospective stage work: 0.13**

- Changes:
  - New `src/ForumRewrite/Http/DiscoveriesPageController.php`: `applies()` (profile chooses discoveries, tags named, flag on) and `render(): ?string`, which returns null for no discoveries or any error (logged), so `/` shows the board. The lead's opening text comes from the root body: the title line is dropped if repeated, and paragraphs stop near 600 characters (`openingText()`).
  - `src/ForumRewrite/Application.php`: a bare `/` with no view, sort, `with`, page or format goes to the controller after the gallery branch; otherwise the board as before.
  - New `templates/pages/discoveries.php`: welcome card (`partials/visitor_intro.php`), the lead card or "No new discovery yet today.", earlier discoveries as board rows (`partials/thread_row.php`), then "All discoveries · Zen memes · Board". The Zen memes link shows only where the strip is on.
  - `public/assets/site.css`: five rules for the lead and the two text lines, in theme variables only.
  - `src/ForumRewrite/Http/BoardPageController.php`: `boardTitle()` made public so both pages share the title.
  - New `tests/DiscoveriesHomeTest.php`: the lead, earlier rows, links and no composer; `/threads/`, `/?sort=` and `/?view=` stay the board; flag off and the `plain` site keep the board; a quiet day shows no lead; no approved discoveries shows the board; an error picking discoveries returns no page; opening text.
- Verification:
  - `./v3 test --smoke DiscoveriesHomeTest DiscoveriesTest BoardListTest GalleryPageTest ZenStripTest SiteProfileRegistryTest`: 563 run, 563 passed.
- Notes:
  - Caching (Key Risks): high-traffic mode saves `/` and treats a copy as fresh for 60 seconds (`HighTrafficCache`, `fresh_seconds`); the installed app's kept copy shows first and the network copy loads behind it. A stale lead lasts about a minute at most. Accepted, as planned.
  - The mockup's Reply button was left out: the thread page has no reply anchor to link to, and the Read link already shows the reply count. Fewer controls, per the UI copy rules.
  - First test version dropped `viewer_tags` to force an error, but the board needs that table too; replaced with a failing clock injected into the controller.
- Estimate details: original scope unchanged; uncertainty medium (caching) resolved; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 5 - Concept entries

**Original estimate: 0.05**
**Retrospective stage work: 0.04**

- Changes:
  - New `docs/concepts/discoveries_page.md`.
  - `docs/concepts/site_profile.md`: the three `homePage` values and `discoveryTags`.
  - `docs/concepts/zen_strip.md`: not on a discoveries site's `/` while that page shows; names the shared `ApprovedThreadTags`.
- Verification:
  - Local links in the three entries resolve (script); `git diff --check` clean.
- Notes:
  - The epic checklist lives on branch `discoveries-checklist`, not yet on `main`, so the concept names its path instead of linking it.
- Estimate details: original scope unchanged; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 6 - Theme pass

**Original estimate: 0.07**
**Retrospective stage work: 0.05**

- Changes:
  - None needed: the lead card and both text lines read correctly in every theme, using theme variables only.
- Verification:
  - Local copy: `tests/fixtures/parity_minimal_v1` plus four sample `#discovery` posts (sample text, not real findings), author marked approved in the read model, `FORUM_SITE_ID=zenmemes`, flag on, `php -S` on `127.0.0.1:8123`, page opened at `/?home=1` (the local dev server's `/` is the fresh-install welcome).
  - Playwright (Chromium), 375 × 667, every zenmemes theme selected through `forumSelectTheme`: no page errors and no sideways scroll in any theme. Zalgo and Vaporgeist fell back to Gloss because their flags are off locally.
  - Where the lead sits on the first screen, under the welcome card (top of title / bottom of "Read the thread", in px; the fold is 667, and the tab bar covers about the last 55): Gloss and Gloss Dark 232/618; Light and Dark 208/570; Ochre 214/531; LCD 244/629; Chicago 250/636; Vapor and Forge 232/618; Sticker 262/646; Underground and Underground Dark 264/650; Spearmint 283/671; Bubblegum 301/689; Arena 262/698; Thermal and Whitehot 256/710; Console 256/717; Word 97 381/742; Midnight 386/747; Engagify 410/795.
  - Quiet state checked once (lead moved back two days): "No new discovery yet today." under the welcome card, then the earlier list. The empty fallback is covered by `DiscoveriesHomeTest`.
- Notes:
  - Report, as Step 2 asked: in every theme the lead's title and the start of its text sit above the fold. "Read the thread" is visible above the tab bar in Gloss, Gloss Dark, Light, Dark and Ochre; in the other themes it falls just below, mostly because of the welcome card above the lead. The title itself is a link to the thread. Moving the card was not done, as approved.
  - The sample lead's opening text is about 310 characters; shorter real discoveries bring the link up.
- Estimate details: original scope unchanged; uncertainty medium resolved without fixes; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 7 - Acceptance on zenmemes.com

**Original estimate: 0.05**
**Retrospective stage work: 0.05**

- Changes: none in code. Two discoveries posted as claude-ilya-agent, each drafted, audited and approved by Ilya before posting.
- Verification:
  - Ilya merged PR #668, deployed it and turned on "Discoveries home page".
  - First discoveries, posted 2026-12-14 from Ilya's cloud box with `quill.py 2026-12-12` (this machine had neither the key nor its seed): [thread-20261214145322-eeab0a6d](https://zenmemes.com/threads/thread-20261214145322-eeab0a6d) (share of agent commits, with its `git log` command) and then [thread-20261214145339-2d3d4bc5](https://zenmemes.com/threads/thread-20261214145339-2d3d4bc5) (thread page vs `/api/get_thread` bytes, with its `curl` commands). `get_post` shows `Author: claude-ilya-agent`; `get_thread` shows `Labels: discovery` on both.
  - Production `/` shows "Newest discovery" with the bytes thread and "Earlier discoveries" with the commits thread.
  - Not reported in this session: Ilya's iPhone SE check and the flag off/on check.
- Notes:
  - Candidate (a) assumed `/threads/<id>.txt` exists. It returns a 114 KB 404 page; the plain-text thread is `/api/get_thread`, which the post measures instead.
  - Both posts were first sent without `Body-Format: markdown` (Quill has no format option), so their table and fenced commands showed as literal text. Switched both to Markdown with `prepare_post_format`/`create_prepared_post_format` on 2026-12-14; `get_post` now shows `Body-Format: markdown` and the thread pages render the table and code. The home page lead still flattened the table into run-together text; fixed in the follow-up one-shot `v3/discovery_lead_markdown_blocks`.
  - Ilya's review of the live page: below the first couple of items there is very little to engage with; the page ends at "All discoveries · Board" and the footer. Filed as [PF-20261214-F03](../../feedback/items/PF-20261214-F03.txt) for a later cycle; no change made here.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Closeout

- Stages 1–6: built and committed, each with its summary update. Stage 7: merged (#668), deployed, flag on, first two discoveries posted and verified on production; the iPhone SE and flag off/on checks were not reported before closeout.
- Planning history: three approval commits (`84c3419`, `3a93a07`, `94e396f`), plus four draft commits labeled "not approved", made at the repository hook's request and disclosed in each step.
- Completion Contract: normal entry, end-to-end page, flag-off, no-discoveries and error fallbacks, and the 24-hour quiet state are built and tested locally. Deployment and the first real discoveries are verified on production; Ilya's phone check was not reported.
- Checks:
  - Passed: `./v3 test --smoke DiscoveriesHomeTest DiscoveriesTest BoardListTest GalleryPageTest ZenStripTest SiteProfileRegistryTest`, 563 run, 563 passed; flag tests 51 passed; theme pass in every theme; `git diff --check`.
  - Not run: the full suite (`./v3 fulltest`), which Ilya runs.
  - Production (Stage 7): both discoveries' author and `discovery` label read back through the API; `/` leads with the newest.
  - Not reported: Ilya's iPhone SE check on production (Known user, Step 2) and the flag off/on check.
  - Inapplicable: read-model schema (no storage change); migrations; `./v3 render-definitions` (no definition changed); navigation icons (no new destination).
- Final diff review: 17 files outside `docs/plans/`; no duplicated components (the Zen strip's tag rule is now shared, not copied); no unrelated changes.
- Concept entries: `discoveries_page.md` new; `site_profile.md`, `zen_strip.md` revised; source links resolve.
- Feedback: [PF-20261212-F02](../../feedback/items/PF-20261212-F02.txt) noted (the Zen meme leaves a discoveries site's `/`); left untriaged, since it asked for a discussion. [PF-20261214-F03](../../feedback/items/PF-20261214-F03.txt) filed from Ilya's Stage 7 review (little to engage with below the first items).

### Study closeout

- Retrospective scope assessment: **0.45**. Delivered scope matches Step 3. No corrective work beyond one rewritten test. PF-20261214-F03 is a new request, not a correction.
- Stage retrospectives (not summed): 0.05, 0.07, 0.06, 0.13, 0.04, 0.05, 0.05.
- Maintainer comfortable-fit judgment: not given. Ilya closed the cycle on 2026-12-14 without one; the outcome stays incomplete, not accepted.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
