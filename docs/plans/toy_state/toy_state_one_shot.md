# A toy opens where you left it

Cycle: `v3/toy_state`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_state.md)

Extended estimates: disabled

**Cycle estimate: 0.30**

Status: plan written 2026-12-26; next: build.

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
- **A stuck state is kept forever,** where a reload used to fix it. The train set gets a Start over button, among the switches. A state it can't read is ignored.
- **A new version of the toy can't use the old state.** The train set notes its track plan; when that has changed, it keeps the settings and starts the trains fresh.

## Verification plan

`tests/browser/toys.mjs`: state comes back after leaving, offline too; one toy can't read another's; too much, wrong types and other windows are ignored; text that looks like HTML is harmless. `ToysPageTest`, smoke set. For the train set: a run stopped, saved and reopened halfway must continue exactly as an unbroken run. Pending: the maintainer's iPhone.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed).

## Execution history

Planning commit: pending.

## Study history

2026-12-26: intake and plan handoff **0.30**, scope v1, starting revision `4c7e822`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
