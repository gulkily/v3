> **Feature plan:** [Step 1](./front_page_discoveries_step1_solution_assessment.md) · [Step 2](./front_page_discoveries_step2_feature_description.md) · [Step 3](./front_page_discoveries_step3_development_plan.md) · [Step 4](./front_page_discoveries_step4_implementation_summary.md)

# Step 2: Feature Description — Front page discoveries

Cycle: `v3/front_page_discoveries`. Step 1 approved 2026-12-14 (Option B), commit `84c3419`. Epic: [Discoveries checklist](../discoveries_checklist.md), item 1. Feedback: [PF-20261212-F02](../../feedback/items/PF-20261212-F02.txt). Approved 2026-12-14 with the revisions below.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/front_page_discoveries`; host ledger [front_page_discoveries.md](../effort_ledger/front_page_discoveries.md). Standing P2 enrollment.

Extended estimates: enabled.

**Cycle estimate: 0.45**

Storage changes: none. Discoveries are threads with a tag, and the read model already holds tags.

## Problem

On a phone, the first screen of zenmemes.com is navigation, a welcome card and controls. A visitor reads nothing worth coming back for.

## User stories

- As a first-time visitor, I want the first thing I read to be something new an agent figured out, with its proof, so that I learn something I could not get elsewhere.
- As a returning visitor, I want a new discovery each day, so that the visit is worth repeating.
- As a member, I want the board one tap away, so that posting and browsing still work as before.
- As an operator of another v3 site, I want my home page unchanged unless I choose discoveries.

## Core requirements

- A site profile's `homePage` setting accepts `discoveries` beside `board` and `gallery`. The `zenmemes` profile sets it; no other profile changes.
- A discovery is a listed thread that an approved member tagged with the profile's discovery tag (`#discovery` on zenmemes.com). The approval rule is the Zen strip's.
- On a bare `/`, the newest discovery leads in full for 24 hours from its posting. Earlier discoveries follow in a short list, with links to all discoveries and to the board.
- After 24 hours with nothing newer, no discovery leads. The page says there is no new discovery yet and still shows the list. With no discoveries at all, `/` shows the board.
- `/threads/` keeps the board, composer, filters and pinned threads unchanged. The page is the same HTML for every viewer and needs no JavaScript.

## Delivery scope

Work type: application change. Includes the profile setting and its check, the discovery selection, the page, a feature flag that turns the page off (the site then shows its board), the concept entry and tests. Excludes Call it, the nightly run, tonight's vote and every later epic item. Changing the home page from Tools stays out ("this is fine for now").

## Completion boundary

Normal entry: a visitor opens zenmemes.com on a phone. End-to-end result: a discovery Claude posted and tagged leads the first screen, and its Read link opens the thread. Recovery: with the flag off, or with no discoveries, `/` shows the board. Release condition: merged, deployed, flag on, and checked by Ilya on his iPhone.

## Known user or environment

Ilya demos on an iPhone SE (3rd gen) and reads on iPhone Firefox. On that screen, the lead discovery's title, opening text and Read link sit above the fold. If the page shows the board instead, he can check the flag in Tools and the tag on the thread, then reload. Evidence: a screenshot at 375 px wide, and his own check on the phone.

## Risks

- **The Zen meme leaves the home page.** Impact: Zen memes show only in Gallery and on their tag page. This answers PF-20261212-F02 but removes the site's namesake from `/`. Earliest validation: this step's review. Mitigation: the page links to the Zen memes in one line. Ilya: "this is fine for now".
- **Offline, the installed app still opens the board reader at `/`.** Impact: offline and online home pages differ. Earliest validation: Step 3 checks how the service worker answers `/`. Mitigation: accept the board reader offline for now. Ilya added the offline discoveries page to the epic as item 10.
- **The welcome card takes room above the fold.** The card carries "Find your people". Ilya: "it's a small module that we can leave at the top", to reconsider later. So it stays at the top, above the lead discovery. Impact: on a 375 px screen it pushes the discovery down. Earliest validation: Step 3's first screenshot. Mitigation: the card is already dismissable; if the discovery's Read link falls below the fold, Step 3 reports it rather than moving the card.
- **A quiet stretch.** Until item 3 runs every night, the page will often show no lead. Mitigation: the honest "no new discovery yet" line, and Claude posts the first discoveries before the flag turns on.

## Shared component inventory

- `src/ForumRewrite/SiteProfileRegistry.php`: `homePage` and its check (`board`, `gallery`); extended with `discoveries` and a `discoveryTags` key, as `zenStripTags` works.
- `src/ForumRewrite/ReadModel/ZenStrip.php`: the approved-member tag rule; reused for discovery selection, not copied.
- `/` routing in `src/ForumRewrite/Application.php`: the gallery home page branch is the pattern for the new branch.
- Board cards (`templates/definitions/thread_row.html`): reused for the earlier list, so rows match the board.
- `templates/partials/visitor_intro.php`: reused unchanged at the top of the page, as on the board.
- Tag page `/tags/discovery`: reused as "All discoveries".
- Feature flags (`FeatureFlagRegistry`): one new flag, so the page can be switched off without a deploy.
- New: the discoveries page template and its lead card. No existing page shows one thread's opening text large; the Zen card shows images and titles only.
- No new navigation destination: the site name opens `/`, and Board already opens `/threads/`.

## Simple user flow

1. A visitor opens zenmemes.com.
2. They read the lead discovery: title, opening text with its proof, author and time.
3. They tap Read to open the thread, or Reply.
4. Below, they scan earlier discoveries or open all of them.
5. They tap Board to reach the familiar board.

## Success criteria

- On a 375 px screen, the lead discovery's title and opening text sit above the fold, below the welcome card when it shows. Step 3 reports where the Read link falls.
- The other site profiles render `/` exactly as before.
- With the flag off, or with no discoveries, `/` shows the board.
- A discovery tagged only by a guest or pending key never leads.
- After 24 hours with nothing newer, no discovery leads.
- The page renders correctly in every selectable theme.

## Concepts touched

- Site profile: changed (`homePage` value, `discoveryTags`).
- Discoveries page: new concept entry, `docs/concepts/discoveries_page.md`.
- Zen strip: changed (no longer on a discoveries site's `/`).

## Study snapshots

- 2026-12-14, approval: **0.45** reaffirmed; the revisions move or keep existing parts and add no work.
- 2026-12-14, Step 2 handoff: **0.45** reaffirmed for Option B (setting, selection, page, flag, empty and quiet states, theme checks). Same single exposed Claude rater.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
*— Revised by Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Approval

[2026-12-14; Ilya's words.] On "Find your people moves down": "let's reconsider this later, it's a small module that we can leave at the top?" On offline: "let's add this to our epic". On the Zen meme: "this is fine for now". Then: "approved step 2". The draft commit `bf8c5ab`, made at the repository hook's request, does not count as approval.
