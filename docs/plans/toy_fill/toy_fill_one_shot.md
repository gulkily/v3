# A toy fills the window

Cycle: `v3/toy_fill`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_fill.md)

Extended estimates: disabled

**Cycle estimate: 0.15**

Status: built and verified on `feat/toy-fill` 2026-12-26; next: the maintainer merges, deploys and tries it on the iPhone.

Storage changes: none

## Original request

2026-12-26, [thread](https://zenmemes.com/threads/thread-20261226042826-6afffaed) (item PF-20261226-F01, filed in PR #758):

> since it is a toy, the toy train app should be presented pretty much full screen with one escape button.
>
> don't actually fullscreen it, just make it take up all of the screen, please

## Authorization

2026-12-25, asked whether to start the one-shot for every toy: "every toy for now (there's only one), and it should just expand it to the edges of the screen, there's nothing to dim, but otherwise, yes". Covers the build and an open PR. Merge and deploy stay with the maintainer.

## Outcome

- A toy's page is the toy, to all four edges of the window: no header, navigation, footer, theme decoration or dimming.
- One round button with an x, top left, goes to the Toys page. It is a plain link, so it works when the toy doesn't.
- The browser's full-screen mode is not used.
- With Beside on, a toy opens in the whole window, not in the pane.
- The Toys page and the sandboxed frame don't change.

## Approach and reuse

| File | Change |
| --- | --- |
| `public/assets/toy.css` (new) | A toy page's rules, moved from `toys.css`, plus the fill. Loaded only by `toy.php`, so it can hide the site's chrome without `:has()` |
| `templates/pages/toy.php` | The button |
| `templates/pages/toys.php` | Toy links get `target="_top"`, which the pane script already leaves alone |
| `src/ForumRewrite/View/TemplateRenderer.php` | The stylesheet |
| `docs/reference/toy_pack.md` | Toys keep the top left corner clear |

The page keeps the site's ordinary layout, because its head scripts (theme, installed app resume, worker) are needed.

In `gulkily/v3-toy-trains`: on a narrow window the Signal box spans the top, under the button. Its heading moves right to make room.

## Risks

- **A theme draws over the toy** (Zalgo and Vaporgeist scanlines) or traps it in a smaller box. Checked in every theme.
- **The button covers a toy's own controls.** The corner is documented; the train set is adjusted.

## Verification plan

`tests/browser/toys.mjs`: in every theme, the frame's box equals the window at desktop and phone size, the button is what a tap in its corner hits, and it leads to `/toys/`; with Beside on, the toy opens in the main window. `ToysPageTest`. Smoke set. Screenshots of the train set at both sizes. Pending: the maintainer's iPhone.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed).

## Execution history

Planning commit: `a3a08bd`.

- **Correction:** the first build left a 15 px strip on the right, because `site.css` reserves room for a scrollbar. `toy.css` now switches that off, and the check compares the toy's box with the whole window.
- **Test fix outside the feature:** the last check in `toys.mjs` failed once when the installed app reloaded the page while the check was reading it. It now looks again.

## Verification

- `tests/browser/toys.mjs` in Chromium, with the train set: all passed. Includes every theme at 1280x700 and 375x550 (the toy's box is the window, nothing is drawn over it, the button is on top and leads to Toys), Beside, offline and the installed app.
- `./v3 test --smoke` with the toy tests: passed (count in the PR). The full suite was not run.
- Screenshots of the train set looked at, at 1280 and 375 px wide.
- Not checked: WebKit, Firefox, the maintainer's iPhone.

## Outcome

Delivered as planned. The train set needs its own small change (its repository, `fix/room-for-close`) so its Signal box heading isn't under the button on a phone. Its panels still cover much of a small phone's screen.

## Study history

2026-12-25: intake and plan handoff **0.15**, scope v1, starting revision `76e8005`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-26: closeout **0.15**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
