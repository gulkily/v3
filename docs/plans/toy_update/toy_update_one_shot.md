# Update a toy from the site

Cycle: `v3/toy_update`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_update.md)

Extended estimates: disabled

**Cycle estimate: 0.25**

Status: planned; next: implement on `feat/toy-update-button`.

Storage changes: none in the read model or records. One log file, `state/logs/toy_updates.txt`.

## Original request

2026-12-26: "Do you think we can one-shot deploying the latest version of the Trains toy to zenmemes.com and also make it easier for me to deploy new versions of toys?"

Earlier the same day: a toy's row on the Toys page should have "update" and "discuss" buttons. Discuss is not part of this cycle.

Feedback items: none matches (searched `docs/feedback/items/` for toys; PF-20261226-F01 and F02 are about how a toy opens).

## Authorization

The request above: build it as a one-shot with an open PR. Merge and the production deploy wait for the maintainer's word on this PR.

## Outcome

- An operator taps **Update** on a toy's row at `/toys/`. The row says Updated or Up to date. No SSH.
- An operator's agent runs `python3 quill.py --site https://zenmemes.com deploy toys`, which updates every installed pack.
- A new version with mistakes, or a failed fetch, changes nothing and says why.

Not included: noticing new versions by itself, installing a new pack from the browser (`toy_install`), and Discuss.

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/ToyInstaller.php` | `update(name)`: runs the existing `add()` with the address the pack was installed from. A lock, now that two updates can meet. The time limit becomes a parameter |
| `src/ForumRewrite/Http/DeployController.php` | Action `toys` on `POST /tools/deploy/`, optionally with one `toy`. Reuses that route's operator gate, same-origin check, and JSON answers when the site is busy |
| `src/ForumRewrite/ActiveToyPacks.php`, `Http/ToysPageController.php`, `templates/pages/toys.php` | The button, for packs installed in `state/toys/` only. In everyone's HTML, shown by the existing `:root[data-operator]` mark before paint, so the page stays the same for all |
| `public/assets/toys.js`, `toys.css` | The tap, its result, `ForumFailureDetails` on failure, and the worker's existing `keep-toys` message so this device saves the new version at once |
| `public/quill.py`, `.php`, `.pl` | `deploy toys`, printed with the existing deploy lines |

## Risks

- **The web can now make the server fetch.** Only from the address an installed pack already came from; the request can't name one. Only an active root-approved operator with a session, from the site's own pages.
- **Two updates at once.** The lock makes the second wait its turn or say so.
- **The web user can't write `state/toys/`.** The existing messages name the folder, and nothing is changed.
- **The button shows in a browser that is no longer an operator's.** The server refuses it.

## Verification plan

`ToyInstallerTest`, `ToysPageTest`, `DeployPageTest`, `QuillClientTest` (all three versions), the smoke set. In a browser: an operator updates a real Git pack by tapping the button, at phone and desktop width; a failure shows Details; a visitor sees no button. Pending: production.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed).

## Execution history

## Study history

2026-12-27: intake and plan handoff **0.25**, scope v1, starting revision `3e357d4`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

*— Claude · 2026-12-27 UTC · Model: claude-opus-5-6*
