# Plainer rows on the Toys page

Cycle: `v3/toy_row_plain`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_row_plain.md)

Extended estimates: disabled

**Cycle estimate: 0.15**

Status: built and verified on `feat/toy-row-plain`; PR [#810](https://github.com/gulkily/v3/pull/810) open; next: the maintainer's word on merge and deploy.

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

Concepts touched: [toy pack](../../concepts/toy_pack.md), used unchanged: it says nothing about where licences show. The reference page `docs/reference/toy_pack.md` did, and changed.

## Starting revisions and branch

`feat/toy-row-plain` from `main` at `bca482a05`.

Planning commit: `193e8f5c4`.

## Execution history

- **Correction to the plan, before building.** The plan gave the name link `aria-hidden`. That would hide the toy's name in its heading from a screen reader. The link has `tabindex="-1"` only: the keyboard stops once, at Open, and the heading reads as before.
- **Change from the mockup: order of the small line.** The mockup had Discuss, Update, then Keep offline. Built: Keep offline, then Discuss, then Update. Update appears only when a newer version is found; last in the line, nothing moves when it does. `toy_row` kept that property and this keeps it.
- **Found while building, fixed: a test that broke at the new year.** `LocalAppSmokeTest::testApplicationRendersCoreRoutes` failed on `main` (`bca482a05`) as well. A short date shows its year unless it is this year's, the fixture's posts are from 2026, and the test expected "Apr 10". Today is 2027-01-01. Three assertions in `tests/LocalAppSmokeTest.php` now expect the year when the year is not 2026. No feedback item existed for it. Other tests outside the smoke set may have the same fault; only the smoke set and the toy tests were run.
- **Spacing, after the first screenshots.** A row with nothing to say had an empty line under it (the update answer's box), and more space under a row than over it. The empty box takes no height now, and a row has no padding under it because the list's own gap follows.
- `docs/concepts/toy_pack.md` needed no change. `docs/reference/toy_pack.md` said the licence shows on the Toys page; it now says `./v3 toys check` prints it.
- `tests/browser/toy_update.mjs` gained two checks in its every-theme pass: the name link has its heading's colour, no underline and is out of the tab order; the small line starts where the name starts, or at the row's edge on a phone.

## Verification

- `./v3 test --smoke ToysPageTest ToyThreadTest ToyPackTest OfflineNavigationWorkerTest LocalAppSmokeTest`: 586 run, 586 passed. The full suite was not run.
- `tests/browser/toy_update.mjs` in Chrome: all passed. It checks every theme on offer (21) at 375 and 1280 px as an operator with an update waiting, an update that worked and one that failed.
- `tests/browser/toys.mjs` in Chrome, Firefox and WebKit: all passed in each. It covers Offline Reading's toy names and the page with the server gone.
- Looked at: twelve themes at 375 px and four at 1280 px as an operator with Update showing; Gloss at both widths; at 375 px an update that failed (message and Details under the row) and one that worked ("Updated"); and the page as a visitor with the real Prayer Wheel and Model Train Set packs at both widths.
- Not checked: production; a real phone; the other nine themes by eye (the check covers them by measurement); Discuss with a reply count by eye (the fixture's toys have no thread); `toy_update.mjs` in Firefox and WebKit.

## Outcome

Delivered as planned, with the two changes and the test fix above. The Toys page shows no licence. Each pack still carries its licence files, and `./v3 toys check` prints them.

For the maintainer to weigh, not decided here: with the line gone, the site itself shows no licence or source link for a toy. Some licences ask for a notice with the copy that is served.

2027-01-01, the maintainer's answer on the point above: "it's ok, i choose which toys for now." Settled for now: no licence on the page while he picks the toys himself.

## Final review

The diff holds the files named under Approach, plus `tests/LocalAppSmokeTest.php` (the year fix), `docs/reference/toy_pack.md`, this record, its ledger, its debug log and the plans index. No class or attribute the worker or scripts read was renamed. No new component; the link look for Discuss and Update is `toy_row`'s, unchanged. `ToysPageController` no longer builds a value nothing reads.

Commit status: completion commit `c579fed5a`; PR [#810](https://github.com/gulkily/v3/pull/810) open; not merged; not deployed.

## Study history

2027-01-01: intake and plan handoff **0.15**, scope v1, starting revision `bca482a05`, R1/P2. Single exposed Claude rater: the source was read and a mockup made before rating, so a pristine intake is missing.

2027-01-01: closeout **0.20**, scope v1 plus the year fix in one test (a correction found on the way, not an addition to the outcome). Maintainer acceptance pending.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
