# mitrapclub.com header: "rap" spelled out

Cycle v3/rap_wordmark · One-shot with approval · [Plans](../README.md)

Effort study: `railspike-effort` / `v3/rap_wordmark`; host ledger [rap_wordmark.md](../effort_ledger/rap_wordmark.md). Standing P2 enrollment. Extended estimates: disabled.

**Cycle estimate: 0.1**

Status: implemented, PR open; next permitted action: maintainer merge. Approved by Ilya, 2026-12-24. This record covers the first of the three cycles below; `rap_bucket` and `soap_wordmark` follow as their own PRs.

Storage changes: none

## Original request

"i like the default mit rap club theme, and i want to make the header of the page say "mit rap club.com" (with smaller spacing, and readable) and i want the page title to say "mitrapclub.com"" (Ilya, 2026-12-24). Then: no spaces at all; what RAP stands for where "rap" goes, each line sized to fit the width; six at a time on the home page (option B); the lines to come from posts later; a RAP / CLUB bar of soap in the pink theme.

## Approved plan
### What we're making

- **Underground, home page:** `mit [what RAP stands for] club.com`. Six expansions stack where "rap" goes, each line sized to the same width, with r, a and p in blue. On phones the three parts stack vertically.
- **Underground, other pages:** "mitrapclub.com" with no spaces, "rap" and ".com" in grey, so the menu stays near the top.
- **Bubblegum, every page:** a chunky pink bar of soap with RAP / CLUB pressed into it, on two lines in heavy capitals.
- **Other themes:** plain "mitrapclub.com".
- **Browser title** on the home page and the board: "mitrapclub.com".
- Later, the expansions come from what people post.

### Cycle 1: `rap_wordmark`

1. The `mitrapclub` profile in `SiteProfileRegistry.php` gets three optional settings: the header's text, the home page title, and the name of a starter list. `displayName` stays "MIT Rap Club" for About, invitations and the calendar.
2. The starter list is a plain text file in `resources/`, one expansion per line:
   - rhythm and poetry
   - reflexes attention poise
   - riffs and poetry
   - running after purpose
   - realizations and passions
   - relationships associations parallels
3. One small class owns the bucket. It returns the expansions to show; the header doesn't know where they came from. Cycle 2 changes only this class.
4. The home page shows six at a time. Once the bucket holds more than six, the set changes once a day, so a cached home page stays valid for the day.
5. The server draws the stack as inline SVG, and SVG's `textLength` fits each line to the width. No JavaScript, and it works for text we haven't seen yet.
6. Screen readers and copy-paste get "mitrapclub.com".

### Cycle 2: `rap_bucket`

A comment or a thread joins the bucket when its whole text is three words starting with r, a and p.

- Capitals and punctuation at the end don't matter. "Rhythm & Poetry" doesn't count.
- For a thread, the title can match, or the body when there is no title.
- Repeats count once.
- Each word is at most 16 letters, so one long word can't shrink a line until it's unreadable.
- Only posts by approved members count. It is the first thing on the home page, so a guest could otherwise put anything there. An approved member can bring in a guest's by posting it.
- Removing the post takes the line out.
- Matches are found from the text we already store and kept with the rendered pages. No new column or table.
- The starter list fills in while there are few matches.

### Cycle 3: `soap_wordmark`

The RAP / CLUB soap bar, as one SVG, used only when Bubblegum is on and the site is mitrapclub. ZenMemes also offers Bubblegum and keeps its own header there. If the club has its own soap art, use that instead of the mockup's drawing.

### Effect on other sites

Sites without the new settings get the same header and title as today, and no soap or stack styles. The shared code gains the optional settings and one class.

### Risks

- **Tall on phones.** The longest line is about 20px at 375px wide, and the whole header there is about 360px tall, so the menu starts halfway down the home page. That is the trade for option B.
- **Arial Black** is wider than the mockup's font. The stack always fits; "mit" and "club.com" need checking on a computer that has it.
- **The blue circle** in the background runs behind "mit" at some window widths and hides it. The mockup gives the letters a paper-coloured edge.
- **Firefox on iPhone** names a new home-screen app from the page title, so it would say "mitrapclub.com".

### Done when

- Tests cover the header and titles on mitrapclub, no change on the other sites, and for cycle 2 the matching rules, guests, removed posts and repeats.
- Smoke set plus the tests for what changed. Not the full suite.
- Screenshots at 320px, 375px and desktop, in Underground, Underground Dark, Bubblegum and one other theme.
- One open PR per cycle.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*

## Reuse decisions

- `SiteProfileRegistry` settings carry the name (`wordmark`, `wordmarkExpansions`, `homeTitle`), next to `homePage` and `musicSection`. `displayName` is untouched.
- `BoardPageController::boardTitle()` already titled the board; it now asks `homeTitle` first. Gallery takes a title only when served at `/`.
- Both headers (`layout.php`, `app_header.php`) print one `siteNameHtml` from the new `SiteWordmark`. A new class because the name now has parts and a home-only form, and the two templates would otherwise repeat it.
- `RapExpansions` owns the bucket, so `rap_bucket` changes only that class.
- The stack is in the page with `hidden`; only Underground's stylesheet shows it. No other theme or shared stylesheet needed a rule.

## Verification

- Passed: `./v3 test --smoke SiteWordmarkTest SiteProfileRegistryTest GalleryPageTest BoardListTest ThemeRegistryTest AppNavigationPlacementTest PresentationSlotRegistryTest` plus three `LocalAppSmokeTest` cases (562 run, 562 passed).
- Chrome, against a local mitrapclub instance: home and board in Underground and Underground Dark at 320, 375, 639, 640, 768 and 1100px. All six rows come out within 1px of the same width and nothing passes the content edge. Bubblegum, Gloss and the MIT Rap Club theme at 375 and 1100px show a plain "mitrapclub.com" and no stack.
- Not run: the full suite; Safari, Firefox or a real phone; a computer with Arial Black.

## Limits

- The cube no longer sits beside the name in Underground, as in the approved mockup. It stays as the favicon.
- With six lines in the list nothing changes daily yet. `rap_bucket` has to refresh a saved home page once a day.
- The planning commit was made just before the implementation commit, after the code was written; the plan itself was approved in the session first.

## Study history

- 2026-12-24 UTC, execution entry: **0.1**. Closeout: retrospective **0.1**. Claude, single exposed rater. R1 not reverified this session.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
