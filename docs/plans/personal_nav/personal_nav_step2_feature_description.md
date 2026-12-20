> **Feature plan:** [Step 1](./personal_nav_step1_solution_assessment.md) · [Step 2](./personal_nav_step2_feature_description.md) · [Step 3](./personal_nav_step3_development_plan.md) · [Step 4](./personal_nav_step4_implementation_summary.md)

Status: Step 2 approved 2026-12-20 ("approved step 2"). Step 3 waits for the `phone_tab_removal` pre-cycle to merge. Step 1 approved 2026-12-20 (Option C), commit `fe6e2d3` on `feat/personal-nav`.

Debug mode: enabled; [debug log](./personal_nav_debug_log.md). Effort study: `railspike-effort`, P2, R1; [cycle ledger](../effort_ledger/personal_nav.md). Extended estimates: enabled.

**Cycle estimate: 0.70**

Storage changes: none (browser local storage only; no records, no read-model change).

# Step 2: Feature Description — your own copy of the nav

## Problem

Everyone sees the default nav from `resources/nav.txt`, so every nav change we ship moves things under everyone's hands. A person should be able to keep their own arrangement, and our daily changes to the default shouldn't touch it.

## Prerequisite

**Pre-cycle `phone_tab_removal`** has to land before this cycle's implementation starts (maintainer, 2026-12-20). After it, phones show the same bar and You menu as desktop, with no tabs earned by use. This cycle assumes that.

## User stories

- As a regular reader, I want to arrange the nav the way I use it, so that my hands find things in the same place every day.
- As a regular reader, I want my arrangement to stay put when the site's default nav changes, so that I don't have to relearn it.
- As someone with a phone and a laptop, I want to copy my arrangement as text and paste it on another device, so that both match.
- As someone who has made a mess of it, I want "Back to default", so that I can start over with one tap.
- As the maintainer, I want the default to keep evolving in `resources/nav.txt`, so that personal copies don't freeze development.

## Core requirements

- A personal copy can only reorder items, put each one on the bar or in the You menu, or hide it. There is no renaming, and it holds no links, so it can't point a destination anywhere new.
- The copy applies before first paint. The page never shows the default nav and then rearranges itself. Server HTML stays the same for every visitor. Without JavaScript or storage, you see the default.
- When the default changes: a destination that's new to the default and missing from your copy goes to the end of your You menu, never onto your bar, with no mark. A destination that's removed from the default disappears. Feature and permission gates still decide what you can see.
- The copy is plain `nav-v1` text in the same `Key: value` format as `resources/nav.txt`, editable as text and shown with Copy and Paste. A pasted copy that's invalid gets a short message plus closed Details naming the bad line, and your current nav stays unchanged.
- Account, plus some way to reach Preferences, can't be hidden, so nobody can lock themselves out of fixing their nav.

## Delivery scope

Application change. The work: a "Your nav" row in Preferences, which opens an editor (move up/down, bar/menu/hidden, Back to default, a text view with Copy and Paste); the head script applying the copy; a shared reader for the `nav-v1` format with a `hidden` place; and updates to the concept docs and tests. Out of scope: renaming, a "new" mark, signed or synced copies, the forum, qdb and members-only navs.

## Completion boundary

- **Normal entry:** You menu → Preferences → Your nav.
- **End to end:** after moving Search to the menu and hiding About, every page on zenmemes.com, plain and mitrapclub, desktop and phone, paints with that nav on first load, after reload, and in the offline web app.
- **Recovery:** Back to default, or the error with Details for a bad paste. If browser storage is wiped (Safari's seven-day rule), you get the default nav, and pasting your saved text restores your copy.
- **Release:** a PR with the checkout snippet. The maintainer tries it on prod on his iPhone and desktop Firefox.

## Risks

1. **Moving an item between the bar and the menu before paint.** The bar and the menu are separate server-rendered lists. *Impact:* a flash or a reflow, which goes against "look final on first paint". *Earliest check:* a Step 3 spike in Gloss and Ochre. *Mitigation:* decide the mechanism (CSS-only order and visibility, or both places rendered with one shown) before planning the stages.
2. **Themes that lay out the nav differently** (Ochre wraps the nav, Bubblegum floats). *Impact:* broken order in some themes. *Mitigation:* check every theme that styles the header, including the icon sets.
3. **Lockout.** Hiding the way back to Preferences. *Mitigation:* the non-hideable rule above.
4. **Drift from the pre-cycle.** If `phone_tab_removal` changes the header markup, this plan's assumptions shift. *Mitigation:* write Step 3 after the pre-cycle is merged.

## Shared component inventory

- `resources/nav.txt` + `src/ForumRewrite/View/NavDefinition.php`: the `nav-v1` reader. Extend it with `Place: hidden` for copies, and reuse its error naming. The client needs the same rules, so mirror them the way render definitions keep PHP and JS twins.
- `templates/partials/app_header.php` / `partials/nav.php`: the bar and You menu markup. Extend it so the copy can apply. No new nav component.
- `templates/layout.php` head script (today it applies `forum_nav_slots` before paint): reuse that spot, and it frees up when phone tabs go.
- `templates/pages/preferences.php`: rows with value and Reset (`account-row`). Add one row; Reset all preferences also clears the copy.
- `docs/concepts/layer_setting.md` / `page_theme`: patterns for per-browser settings applied before paint, reused as is.
- `NavDefinitionTest`, `AppNavigationPlacementTest`, `NavIconSetsTest`: extend these rather than adding parallel tests.

## Concepts touched

[Navigation slots](../../concepts/navigation_slots.md): retired by the pre-cycle; this cycle adds the personal copy to its successor. Proposed new concept: **UI definition** (default file plus personal copy).

## User flow

1. Open the You menu → Preferences → Your nav.
2. See your nav as a list (bar first, then menu, then hidden), with up/down and a place selector on each item.
3. Change something. It saves immediately, and the header on the page updates.
4. Optional: tap Copy text, then paste it on another device under Your nav → Paste.
5. Later, a deploy adds a new destination. It shows up at the end of your You menu, and your bar is unchanged.
6. Back to default clears the copy.

## Success criteria

- Your nav survives 10 consecutive daily deploys, including nav changes, without moving anything on your bar.
- No visible re-layout on first paint in any theme. Checked with screenshots taken at paint time.
- Copying the text on one browser and pasting it on another gives an identical nav.
- Visitors without a copy see exactly today's nav (the before/after dump from PR #711 shows no difference).

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*

## Enhancement Requests

Carried from Step 1: renaming (later), "new" mark (deferred), phone tab removal (pre-cycle, see Prerequisite).
