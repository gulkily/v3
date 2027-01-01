# Plainer rows on the Toys page

Cycle: `v3/toy_row_plain`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_row_plain.md)

Extended estimates: disabled

**Cycle estimate: 0.15**

Status: plan written; next: the planning commit, then the build.

Storage changes: none.

Feature flag: none new. This restyles a page the Toys flag (`FORUM_TOYS_ENABLED`) already covers.

Follows: [`v3/toy_row`](../toy_row/toy_row_one_shot.md) (2026-12-28), which set the row this cycle changes.

## Original request

2027-01-01, with a screenshot of the Toys page showing the Prayer Wheel row above the Model Train Set row: "please mockup improvement on this look:"

After the mockup (three frames: proposed desktop, proposed phone, the rows as they are): "one-shot, do not include the license/dependencies information"

Feedback items: none matches (searched `docs/feedback/items/` for "toy"; PF-20261226-F01, PF-20261226-F02, PF-20261227-F08, PF-20261229-F05 and PF-20261230-F01 are other changes).

## Authorization

The second message above: build the mockup's row as a one-shot, without the licence line. A PR follows the maintainer's standing rule for one-shots here. Merge and deploy are his.

## Outcome

- One line between toys. The line inside each row goes.
- Icon, then name, description and the small links in one column, then one button, Open, centred on the row.
- The small line sits under the description, left-aligned with it: Discuss (or Start its thread, operators only), Update (operators only, when there is a newer version), Keep offline with the size and its mark.
- The icon is 56 px with rounded corners (48 px on a phone).
- The name is also a link to the toy.
- On a phone: icon, name and Open on the first line; the description and the small line use the full width.
- **The licence line is not on the page.** `pack.txt` still needs and holds `License:` lines, each pack still carries its licence files, and `./v3 toys check` still prints them.
- No wording is new.

Not included: showing licences somewhere else on the site; a new name for the feature.

## Approach and reuse

| File | Change |
| --- | --- |
| `templates/pages/toys.php` | The row. Keeps `tool-launcher-item`, `tool-launcher-button`, `toy-head`, `toy-foot`, `toy-offline`, `toy-links`, `toy-update`, `toy-discuss`, `toy-start`, `toy-answer` and every `data-toy…` attribute in its order, which the worker, `toys.js`, `offline_health.js` and the browser checks read. The foot moves inside the head's grid. |
| `public/assets/toys.css` | The layout. Reuses the link look `toy_row` made for Discuss and Update. The name link takes the heading's colour with `!important`, as that file already does for links, because themes style `a` with stronger selectors. |
| `src/ForumRewrite/Http/ToysPageController.php` | No longer builds the `licenses` text. |
| `tests/ToysPageTest.php` | The row's new markup; the licence is not in the page. |
| `tests/browser/toy_update.mjs` | Its every-theme check also covers the name link and the single line. |
| `docs/reference/toy_pack.md`, `docs/concepts/toy_pack.md` | They say where licences show now. |

No new component. `ToyPack::licenses()` and `scripts/toys_check.php` are unchanged.

## Completion conditions

- Entry: Toys in the navigation.
- Result: each row as under Outcome, in every theme, at 375 and 1280 px, for a visitor and an operator. Open, Discuss, Update and Keep offline work as before.
- Recovery: a failed update and a failed save still show their message and Details in the row.
- Handoff: PR open; production is the maintainer's check.

## Risks

- **Themes outrank plain rules for `a` and headings.** The name link could turn link-coloured or underlined. Check its computed style in every theme, first.
- **Consumers of the row's markup.** Offline Reading names a toy from its `h2`; a link inside keeps the same text. The worker adds state by attribute pattern; attribute order stays. Run `toys.mjs` and `toy_update.mjs`.
- **Two links to one place** (the name and Open). The name link is out of the tab order and hidden from the accessibility tree's link list by `tabindex="-1"` and `aria-hidden`; Open stays the one control for keyboard and screen reader users.
- **A licence shown nowhere on the site.** Some licences ask for a notice with the copy served. The pack's files carry it; whether that is enough for a given licence is the maintainer's call. Said in the handoff.

## Verification plan

`./v3 test --smoke ToysPageTest ToyThreadTest ToyPackTest OfflineNavigationWorkerTest`. `tests/browser/toy_update.mjs` and `tests/browser/toys.mjs` in Chrome, and in Firefox and WebKit if they run here. Screenshots in every theme at both widths as an operator with an update waiting, and as a visitor. Pending: production and a real phone.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (wording on licences only).

## Starting revisions and branch

`feat/toy-row-plain` from `main` at `bca482a05`.

Planning commit: pending.

## Study history

2027-01-01: intake and plan handoff **0.15**, scope v1, starting revision `bca482a05`, R1/P2. Single exposed Claude rater: the source was read and a mockup made before rating, so a pristine intake is missing.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
