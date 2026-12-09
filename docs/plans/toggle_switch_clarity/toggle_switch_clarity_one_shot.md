# Toggle switch clarity

Cycle: v3/toggle_switch_clarity
Mode: one-shot
Record/index: [Feature plans](../README.md)
Storage changes: none
Debug mode: enabled by the project marker ([log](toggle_switch_clarity_debug_log.md))
Effort study: railspike-effort, R1/P2, [cycle ledger](../effort_ledger/toggle_switch_clarity.md)
Extended estimates: enabled

**Cycle estimate: 0.10**

Status: pull request #604 merged; follow-up pull request #608 open for the pale wash; deployment pending
Starting revision: 5ffe2b0
Branch: fix/toggle-switch-clarity (merged as c440ea0); follow-up fix/toggle-switch-wash
Planning commit: f2ca1e0
Implementation commit: 6d39614

Feedback: [PF-20261209-B01](../../feedback/items/PF-20261209-B01.txt)
Original request: "bug: in some themes, it is not clear which position is on for toggle switches", with two crops of the composer's "Formatted text" switch in LCD (amber palette): [thread-20261209020957-a37a1e3c](https://zenmemes.com/threads/thread-20261209020957-a37a1e3c).
Authorization: "please take a look at this thread and see if you can take it all the way to a pr on github?" (Ilya G, 2026-12-08, session). The paste authorizes one-shot execution of this bounded outcome, pushing the branch, opening the pull request and replying in the thread. It does not authorize merging or deploying.

## Outcome and work type

Application change: the two toggle switches — the composer's "Formatted text" checkbox (`compose-switch`) and the feature-flag/operations button (`switch`) — show which position is on in every theme. Off stays an outlined pill with a muted knob; on is a pale wash of the theme's ok colour whose knob carries a check mark. The button's wash is a layer rather than its background, so theme button rules can no longer hide it.

Excluded: behaviour, markup, labels, sizes and hit areas; the other checkbox-like controls (the usage log's plain checkbox, text toggles such as "Show titles"); new components or dependencies.

## Approach and risks

The composer switch already filled its track with the theme's text colour when on, but the LCD crops show why that is not enough: off (dark outline, dark knob) and on (dark fill) are both dark shapes, and the only cue is the knob's side. The feature-flag button had a worse problem: in Bubblegum, Spearmint, Sticker, Word 97 and Midnight the theme's button rule outranked `.switch[aria-checked="true"]`, so the "on" track kept the off colour and the state rested on the knob's side alone.

The fix gives both switches the same language, and a cue that does not rest on colour: a check mark in the knob when on, drawn in the page colour on the text colour — the pair every theme keeps readable. The track takes a pale 24% wash of the theme's ok colour, light enough not to read as a pressed block; after review the first ink fill was dropped for this wash. The button's wash becomes an `::before` layer (not `background`) so theme button selectors cannot outrank it, the technique the Beside toggle already uses ([open-beside.css](../../../public/assets/open-beside.css)).

- Risk: a theme whose ink and page colours are close would make the mark faint. Checked, not assumed: the browser test computes the contrast of the mark against the knob and of the knob against the wash in every theme and palette and requires 3:1; the wash itself only has to differ from the off fill and the page.
- Risk: the button's shape in themes that restyle buttons (Bubblegum's square corners, Sticker's shadow) differs from the pill. Pre-existing and left as the theme draws it; the fill and mark still read.

## Reuse decisions

- `public/assets/compose.css`: the existing `.compose-switch` rules; the check mark is added to the checked `::after` knob, no new class or markup.
- `public/assets/tool-details.css`: the existing `.switch` rules; the on fill becomes an `::before` layer as in `public/assets/open-beside.css`, and the knob's `::after` carries the mark.
- `templates/partials/composer.php`, `templates/pages/feature_flags.php`, `templates/pages/operations.php`: unchanged; both switches already expose their state through `:checked`/`aria-checked`.
- `tests/browser/toggle_switches.mjs`: new test following the per-theme style checks of `tests/browser/open_beside.mjs` and the routed fixture of `tests/browser/feature_flags_toolbar.mjs`.

Concepts touched: [shared composer](../../concepts/shared_composer.md) (used unchanged), [feature flags](../../concepts/feature_flags.md) (used unchanged). No concept describes the switches' visuals, so no inventory update.

## Completion and recovery plan

- Normal entry: open Options in a composer and the Feature Flags page; off is an outline, on is a pale green pill with a check mark, in every theme.
- `node tests/browser/toggle_switches.mjs`: every theme and palette, both switches, wash, mark and contrast.
- Replay of the reported case: the composer switch in LCD/amber, off and on crops compared with the thread's.
- Smoke set plus the composer browser tests; the full suite is left to the maintainer.
- Recovery: a style-only change; the implementation commit reverts it.

## Study history

- 2026-12-09T02:23Z, intake and execution entry, scope v1. Projected whole cycle **0.10**, R1/P2, one exposed rater (this agent). Not pristine: the rating follows reading both CSS components and rendering them across the themes, before the plan was written. No scope revisions.
- 2026-12-09T02:41Z, one-shot closeout. Retrospective scope assessment **0.10**, single exposed rater (this agent); the projection held. Verification passed for the browser test (40/40 theme cases), the composer browser tests and the smoke set (733/733); the full suite was omitted per the procedure. Maintainer comfortable-fit judgment and acceptance pending; measured time unknown.

## Dated execution history

- 2026-12-09T02:11Z: thread read; both crops identified as the composer switch in LCD/amber (panel `#ded7c3`, ink `#332f24`).
- 2026-12-09T02:15Z: all themes rendered with both switches; the composer switch filled in every theme, but the feature-flag button's on fill matched its off fill in Bubblegum, Spearmint, Sticker, Word 97 and Midnight.
- 2026-12-09T02:20Z: check-mark and layer approach prototyped across the themes, then written into `compose.css` and `tool-details.css`. Correction to the draft: the button's fill was first planned as the status green; it is the theme's text colour instead, so both switches read the same and no theme's status colour (Arena's is grey) decides clarity.
- 2026-12-09T02:21Z: the browser test failed on the unchanged styles (no mark) and passes on the change across 40 theme/palette cases. The CSS edits existed before this plan's commit; the planning commit contains only the plan, item and ledger.
- 2026-12-09T02:27Z: the composer browser tests pass unchanged (`compose_disclosure: ok`; `compose_layout_stability --phone-fit-only` across all themes and both composer pages). The first smoke run failed 8 tests, all in image/thumbnail code; the cause was this machine, not the change (GD and then ZipArchive were missing from the freshly installed PHP). With both extensions installed the smoke set ran 733 of 733 tests passed. Recorded as environment evidence, not as change-related failures.
- 2026-12-09T02:35Z: the LCD/amber replay still shows off as an outlined pill with a muted knob and on as a filled pill with the check mark; the browser test's screenshots in `shots/test-shots/` were compared with the thread's two crops.
- 2026-12-09T02:41Z: closeout. Retrospective scope assessment **0.10**, unchanged from the projection; the riskiest assumption (that every theme keeps ink and page readable) was settled by measurement rather than by reading the palettes. Debug report saved to [the log](toggle_switch_clarity_debug_log.md).
- 2026-12-09T02:52Z: main had moved to edf2e45; merged it into the branch (a02ea8d), resolved the generated feedback index by hand because a new main item, PF-20261208-B01, carries an invalid `Evidence` value and blocks `./v3 feedback index`, and re-ran every check on the merged tree with the same results.
- 2026-12-09T02:58Z: the GitHub connector was read-only at first (push 403, API ref creation "Resource not accessible by integration"); after the requester reconnected it with write access, the branch pushed and [PR #604](https://github.com/gulkily/v3/pull/604) opened against main.
- 2026-12-09T02:59Z: replied in the thread as `manus-agent`, signed, at [reply-20261209075942-dcad5efb](https://zenmemes.com/threads/thread-20261209020957-a37a1e3c#post-reply-20261209075942-dcad5efb); it names the PR, the check mark, the five themes whose button rule hid the fill, the test and the smoke set, and offers the iOS-style bar/ring pair if the requester prefers it. `quill.py check` reports the post found.
- 2026-12-09T10:19Z: requester review of the merged change (PR #604 merged at 08:26Z): "in lcd theme, the enabled toggles look much darker than the disabled ones, which kinda seems backwards?" The ink fill made the on state the heaviest element in the row. Correction: the on track is now a 24% wash of the theme's ok colour, the knob is the theme ink with the page-coloured check, and the browser test's fill check changed from 3:1 against the page to "differs from the off fill and the page", because the wash is deliberately light and the mark carries the state. 40 theme/palette cases pass, as do the composer browser tests. The correction cannot ride the merged PR's branch, so it moves to a follow-up branch from main.
- 2026-12-09T10:23Z: follow-up branch `fix/toggle-switch-wash` cut from origin/main (5d3279e); it carries the wash, the test change and this record update. [PR #608](https://github.com/gulkily/v3/pull/608).

## Verification

- `CHROMIUM_PATH=/usr/bin/chromium node tests/browser/toggle_switches.mjs`: 40 theme/palette cases pass; the same test fails on the unmodified styles at the first check ("light: compose on shows a check mark"), so it exercises the change rather than the fixtures.
- Requester review replay: the Operations row in LCD/amber, enabled (pale green pill with the check) against disabled (light pill); the enabled is no longer a dark block.
- `CHROMIUM_PATH=/usr/bin/chromium node tests/browser/compose_disclosure.mjs`: pass.
- `CHROMIUM_PATH=/usr/bin/chromium node tests/browser/compose_layout_stability.mjs --phone-fit-only`: pass, every theme, both composer pages, spacing and phone fit.
- `./v3 test --smoke WriteApiSmokeTest`: 733 run, 733 passed, 0 failed.
- Replay of the reported case: LCD/amber composer switch, off (outline, muted knob on the left) and on (filled pill, check mark on the knob on the right), as the two crops show.
- Not checked: the real site (no deployment); a browser other than headless Chromium; the full suite, which the procedure leaves to the maintainer.

## Outcome

Both toggle switches show which position is on in every theme and palette: a check mark in the knob when on, a filled track whose colour survives each theme's button rules, and an off state that stays an outlined pill. The composer switch keeps its existing markup; the feature-flag and operations button keeps its `aria-checked` state and gained only the layer and the mark. Nothing is live until the PR is merged and deployed.

## Final review

- Diff: two stylesheets and one new browser test; no markup, behaviour, dependency or generated-file changes.
- Scope: every changed file is in the record's bounded outcome; the record, index, item and ledger are this cycle's only documentation changes.
- Duplication: the check-mark rule is repeated in two stylesheets rather than shared, because the two switches already live in separate files with separate sizing and a shared component would be a new abstraction for four lines; noted as a possible follow-up only if a third toggle appears.
- Corrections during the cycle: the feature-flag on fill moved from the status green to the theme ink before the planning commit, because Arena's grey status colour would not read as "on"; after the requester's review the ink fill moved again, to a pale wash of the ok colour, because in LCD the ink block read as pressed rather than on. Both corrections are dated in the history; the record shows the final choice.
- Documentation: links in this record and the plans index resolve; concepts touched are used unchanged and need no inventory edit.

## Commit/merge/publication status

Planning commit f2ca1e0 and implementation commit 6d39614 on `fix/toggle-switch-clarity`, merged with main at a02ea8d. PR #604 merged as c440ea0; the site deploy of it is the maintainer's. The thread reply is [reply-20261209075942-dcad5efb](https://zenmemes.com/threads/thread-20261209020957-a37a1e3c#post-reply-20261209075942-dcad5efb). The pale-wash correction is [PR #608](https://github.com/gulkily/v3/pull/608), a follow-up branch from main, because pushes to a merged PR's branch do not reach main.

*— Manus · 2026-12-09 UTC*
