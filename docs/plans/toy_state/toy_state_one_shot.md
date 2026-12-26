# A toy opens where you left it

Cycle: `v3/toy_state`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_state.md)

Extended estimates: disabled

**Cycle estimate: 0.35**

Status: built and verified on `feat/toy-state` 2026-12-26; next: the maintainer merges, deploys and updates the train set.

Storage changes: none on the server. One browser storage key per toy, at most 256 KB.

## Original request

2026-12-25: "i'd like to make one priority request, please. i would like for the user to return to the same spot in the toy state that they left from, rather than at t=0"

## Authorization

The request above, as a priority: build it and open PRs. Merge and deploy stay with the maintainer.

## Outcome

Leave the train set and come back, in the same browser: the trains, switches, track, batteries, flowers, pickup, settings and camera are where they were. Time does not pass while you are away. It works offline and after closing the browser. Any other toy can do the same.

Not included: the same state on another device, and site data for toys (`toy_data`).

## Approach and reuse

A toy's frame has no storage of its own, and must not get any of the site's. So the toy's page keeps one piece of text for it.

- **Giving it back:** the page puts `window.toyState` (the text, or null) in the toy's document before the toy's own code. The page already hands over the document (`toys.js`).
- **Saving:** the toy posts `{type: 'toy-state', state: text}` to its parent. The page accepts it only from its own toy's frame, only as text of at most 256 KB, and writes at most once a second, and once more when the page closes. An empty text clears it.
- **Where:** `localStorage`, under a key from `BrowserRuntimeProfile` with the toy's name, like the site's other per-browser settings.

In `gulkily/v3-toy-trains`: the train set writes its whole state every second, and puts it back when it opens. Outside v3 it uses its own `localStorage` when there is one.

## Risks

- **A toy uses this to reach the site.** It can only store text that the page never interprets, and only gets its own back. The frame's sandbox doesn't change.
- **A toy fills the browser's storage,** which the site shares. Hence the limit and the write interval.
- **A stuck state is kept forever,** where a reload used to fix it. The train set gets a Start over button. A state it can't read is ignored.
- **A new version of the toy can't use the old state.** The train set notes its track plan; when that has changed, it keeps the settings and starts the trains fresh.

## Verification plan

`tests/browser/toys.mjs`: state comes back after leaving, offline too; one toy can't read another's; too much, wrong types and other windows are ignored; text that looks like HTML is harmless. `ToysPageTest`, smoke set. For the train set: a run stopped, saved and reopened halfway must continue exactly as an unbroken run. Pending: the maintainer's iPhone.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed).

## Execution history

Planning commit: `709c033`.

- **Direction from the maintainer, 2026-12-25:** "i love this, because it can later be stored on the server if the user consents and also shared!!!!!!!!!!" Not in this cycle. The text is already self-contained, so later cycles add where it goes: server storage with consent, and sharing a layout by link. A shared text comes from a stranger, so the toy must treat it as untrusted then.
- **Scope added by the maintainer, 2026-12-25 (scope v2):** "can you please change the x button to a < button, or maybe even you have a better idea, like our logo, but also a back utton?" Done here: an arrow with the site's own icon. The icon is written into the page, so it shows offline.
- **Changed while building:** Start over is beside Reset view, not among the switches, because that panel can run past the bottom of a small window. It asks once ("Sure?").

## Verification

- The train set: at seven moments over 22 simulated minutes, the kept text was opened in a new page and both pages ran 120 more seconds. The full states were identical each time. An earlier round at 15 moments over an hour differed only in the pickup's place once, by one step, and in when single flowers wilted. Unreadable, old and foreign texts start the layout fresh.
- On a local ZenMemes server: left the running train set and came back at 1280 and 375 px wide; the view and every train's duty matched. The text was 44 KB; the largest seen was 116 KB.
- `tests/browser/toys.mjs` in Chromium with the train set: all passed, offline and installed app included.
- `./v3 test --smoke` with `ToysPageTest`, `SiteProfileRegistryTest` and `OfflineNavigationWorkerTest`: 586 passed. The full suite was not run.
- Not checked: WebKit, Firefox, the maintainer's iPhone.

## Outcome

Delivered, with the back button. Limitations: up to about a second is lost when leaving; two tabs overwrite each other, the last one winning; and changing the train set's track plan starts its trains fresh.

## Study history

2026-12-26: intake and plan handoff **0.30**, scope v1, starting revision `4c7e822`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-26: scope v2 (back button), **0.30 → 0.35**. Closeout **0.35**. Maintainer acceptance pending.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
