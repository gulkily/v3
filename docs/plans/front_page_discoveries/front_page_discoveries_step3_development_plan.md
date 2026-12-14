> **Feature plan:** [Step 1](./front_page_discoveries_step1_solution_assessment.md) · [Step 2](./front_page_discoveries_step2_feature_description.md) · [Step 3](./front_page_discoveries_step3_development_plan.md) · [Step 4](./front_page_discoveries_step4_implementation_summary.md)

# Step 3: Development Plan — Front page discoveries

Cycle: `v3/front_page_discoveries`. Step 1 approved (`84c3419`), Step 2 approved (`3a93a07`). Step 3 approved 2026-12-14 ("approved step 3"); the draft commit `482d44e`, made at the repository hook's request, does not count as approval. Epic: [Discoveries checklist](../discoveries_checklist.md), item 1. Branch `plans/front-page-discoveries`; implementation moves to a feature branch at Step 4.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/front_page_discoveries`; host ledger [front_page_discoveries.md](../effort_ledger/front_page_discoveries.md). Standing P2 enrollment.

Extended estimates: enabled. Stage estimates are stage work only; they are not summed.

**Cycle estimate: 0.45**

Storage changes: none. Selection reads `threads` and `viewer_tags`, which the read model already holds.

## Completion Contract

- Normal entry: a visitor opens `https://zenmemes.com/` on a phone.
- End-to-end outcome: the welcome card, then the newest discovery in full (title, opening text, author, time, Read and Reply). Earlier discoveries follow, then links to all discoveries, the Zen memes and the board.
- Required recovery: with the flag off, no discoveries, or another profile, `/` shows exactly what it shows today. After 24 hours with nothing newer, the page says there is no new discovery yet.
- Deployment and external verification: deploy with "Deploy now"; Claude posts the first discoveries; Ilya turns the flag on in Tools.
- Release condition: merged, deployed, flag on, and checked by Ilya on his iPhone.

## Key Risks

- **High risk:** the home page breaks for every visitor if the new branch fails. Early validation: Stage 4's route tests, including a thrown selection error. Mitigation: the flag defaults off, and any selection failure falls back to the board with a logged error.
- **The 24-hour rule meets cached copies.** The installed app shows a kept copy of `/` first, and high-traffic mode may serve saved pages. Impact: a stale lead for a few minutes. Early validation: Stage 4 checks how `/` is kept and saved. Mitigation: accept minutes of lag, as kept copies already do; report anything longer.
- **The welcome card pushes the lead down.** Early validation: Stage 6's 375 px screenshot. Mitigation: report where the Read link falls; the card stays at the top, as approved.
- **Extracting the approval rule changes the Zen strip by accident.** Early validation: the existing `ZenStripTest` before and after Stage 1. Mitigation: Stage 1 changes no behaviour.

## Stage 1

**Estimate: 0.05**

- Goal: one approved-member tag rule, shared by the Zen strip and discoveries.
- Dependencies: none.
- Expected changes: move the per-tag approval condition out of `ZenStrip::listSql()` into a small read-model helper, for example `ApprovedThreadTags::condition(array $tags): array` returning SQL and parameters. `ZenStrip` calls it; its ordering and output stay the same.
- Verification approach: `./v3 test --smoke ZenStripTest GalleryPageTest`, unchanged and passing.
- Estimate details: driver: a careful move of existing SQL; uncertainty: low.
- Risks or open questions: Zen strip regressions; covered by its existing tests.
- Canonical components/API contracts touched: `src/ForumRewrite/ReadModel/ZenStrip.php` (extended by extraction, not copied).

## Stage 2

**Estimate: 0.08**

- Goal: a site can choose discoveries as its home page, behind a flag.
- Dependencies: none.
- Expected changes: `SiteProfileRegistry` accepts `homePage` `discoveries` in its check, and gains `discoveryTags()` like `zenStripTags()`. The `zenmemes` profile sets `homePage => discoveries` and `discoveryTags => ['discovery']`. A new site-mutable flag, `FORUM_DISCOVERIES_HOME_ENABLED`, defaults off, with a plain-language description.
- Verification approach: `./v3 test --smoke SiteProfileRegistryTest` plus the flag registry's tests; a bad `homePage` still fails with the valid values named.
- Estimate details: driver: the validation message and flag description; uncertainty: low.
- Risks or open questions: other profiles must stay unchanged; the test asserts each one's `homePage`.
- Canonical components/API contracts touched: `src/ForumRewrite/SiteProfileRegistry.php`, `FeatureFlagRegistry` (one definition, existing pattern).

## Stage 3

**Estimate: 0.08**

- Goal: select the lead discovery and the earlier list.
- Dependencies: Stage 1.
- Expected changes: a read-model class, for example `Discoveries::load(PDO $pdo, array $tags, int $limit, DateTimeImmutable $now): array`. It returns listed, approved-tagged threads newest first, and marks the first as the lead only when it is under 24 hours old. The rows carry what board rows need.
- Verification approach: a new `DiscoveriesTest`: newest first; a guest's or pending key's tag never counts; a retracted label stops counting; the 24-hour boundary on both sides; no discoveries returns empty.
- Estimate details: driver: fixtures for approved and unapproved taggers; uncertainty: low, since Zen strip fixtures exist.
- Risks or open questions: none beyond Stage 1.
- Canonical components/API contracts touched: Stage 1's helper; `ThreadKeysetPage::listedRootsSql()`.

## Stage 4

**Estimate: 0.12**

- Goal: `/` shows the discoveries page, end to end.
- Dependencies: Stages 2 and 3.
- Expected changes: in `Application.php`, a `/` branch beside the gallery branch. It renders the page when the profile says `discoveries`, the flag is on, there is no view or sort, and at least one discovery exists; otherwise the board as today. A selection error logs and falls back to the board. A new `templates/pages/discoveries.php` holds the welcome card (`partials/visitor_intro.php`), the lead card or the "no new discovery yet" line, earlier rows from the board's row definition, and links to `/tags/discovery`, the Zen memes and `/threads/`. Lead card styles use theme variables in the shared stylesheet. Check how `/` is kept and saved (Key Risks).
- Verification approach: a new `DiscoveriesHomeTest`: each fallback, the lead, the quiet line, other profiles unchanged, no JavaScript needed, same HTML for every viewer. Smoke set.
- Estimate details: driver: the template and fallbacks; uncertainty: medium, from caching.
- Risks or open questions:
  - Impact: a broken `/` for everyone.
  - Early warning / validation: the thrown-error test.
  - Mitigation: flag off by default; board fallback.
- Canonical components/API contracts touched: the gallery home branch (pattern), `templates/definitions/thread_row.html` (reused, so `./v3 render-definitions` is not needed), `visitor_intro.php` (reused).

## Stage 5

**Estimate: 0.05**

- Goal: the concept inventory matches.
- Dependencies: Stage 4.
- Expected changes: new `docs/concepts/discoveries_page.md`; `site_profile.md` gains the third home page value and `discoveryTags`; `zen_strip.md` says the strip is not on a discoveries site's `/`.
- Verification approach: links resolve; `git diff --check`.
- Estimate details: driver: three short entries; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `docs/concepts/`.

## Stage 6

**Estimate: 0.07**

- Goal: the page looks right in every theme on Ilya's phone size.
- Dependencies: Stage 4.
- Expected changes: fixes only, if themes need them.
- Verification approach: on a local copy with seeded discoveries, screenshots at 375 × 667 in every selectable theme, light and dark. Report where the lead's Read link falls below the welcome card. Check the quiet state and the empty fallback once.
- Estimate details: driver: about twenty themes; uncertainty: medium.
- Risks or open questions: theme-specific card styles; fixed with theme variables, not per-theme rules where possible.
- Canonical components/API contracts touched: theme stylesheets, only if needed.

## Stage 7

**Estimate: 0.05**

- Goal: acceptance on zenmemes.com.
- Dependencies: Stages 1–6; PR merged by Ilya.
- Expected changes: none in code. Deploy with "Deploy now". Claude posts the first discoveries, tagged `#discovery`, with proof. Ilya turns the flag on.
- Verification approach: Ilya opens zenmemes.com on his iPhone SE: the lead shows below the welcome card, Read opens the thread, Board opens `/threads/`. Then he turns the flag off and sees the board; then on again.
- Estimate details: driver: waiting on merge and the phone check; uncertainty: low.
- Risks or open questions: a broken page in production; the flag turns it off without a deploy.
- Canonical components/API contracts touched: none.

## Concepts touched

- Site profile: changed (Stage 5).
- Discoveries page: new (Stage 5).
- Zen strip: changed (Stages 1 and 5).

## Study snapshots

- 2026-12-14, Step 3 handoff: **0.45** reaffirmed, seven stages. Same single exposed Claude rater.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
