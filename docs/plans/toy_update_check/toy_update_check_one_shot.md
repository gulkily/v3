# Update shows only when a toy has a new version

Cycle: `v3/toy_update_check`; Mode: one-shot; Record/index: this file, [plans index](../README.md); follows [toy_row](../toy_row/toy_row_one_shot.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_update_check.md)

Extended estimates: disabled

**Cycle estimate: 0.25**

Status: built and verified on `feat/toy-update-check`; next: the maintainer's word on merge and deploy.

Storage changes: none in the read model or records. One small text file, `state/toys.versions.txt`.

## Original request

2026-12-28, about showing Update only when a newer version exists: "we'd have to implement checking for updates? i would be ok with that". It was agreed as the second of two one-shots. After the first was merged (#777): "please go ahead".

Feedback items: none matches.

## Authorization

The request above: build it and open a PR. Merge and deploy are the maintainer's.

## Outcome

- An operator sees Update on a toy's row only when its repository has a version this site doesn't.
- When an operator opens the Toys page, the server asks each installed toy's repository for its newest commit, at most once a minute, and remembers the answer.
- The page is built from the remembered answer, so it is final on first paint. If the check finds a new version during the visit, Update appears then. It is the first link in its group, so Discuss and Open stay where they are.
- When the newest version isn't known (never checked, or the check failed), Update shows. Pressing it says what is wrong.

Not included: checking on a timer, telling the operator elsewhere, updating by itself.

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/ToyInstaller.php` | `check()`: `git ls-remote origin HEAD` for each installed pack, through the class's own time-limited `git()`. `updateWaiting()`: compares the remembered commit with the installed one. An install or update remembers its commit too |
| `src/ForumRewrite/Support/BlockLog.php` | Used unchanged, to format and read the file |
| `src/ForumRewrite/Http/DeployController.php` | Action `toys_check` beside `toys`: same operator gate, same-origin check and JSON |
| `src/ForumRewrite/Http/ToysPageController.php`, `templates/pages/toys.php` | A mark on rows that have the newest version |
| `public/assets/toys.js`, `toys.css` | The check when an operator opens the page; the mark hides Update |

## Risks

- **The one control that fixes a problem goes missing.** Unknown means shown, and a check that fails shows it.
- **Just merged, and the page says nothing.** The remembered answer is trusted for a minute only.
- **A slow repository holds a server worker.** Each toy gets 10 seconds; only operators start a check.
- **Late interface changes** (`CONTRIBUTING.md`). The page only ever adds Update after paint, and only for a version it learns of during the visit or a check that failed. It never takes it away while the page is open.
- **The server contacts an address.** Only the one an installed pack came from, as Update does.

## Verification plan

`ToyInstallerTest`, `ToysPageTest`, `ToyThreadTest`, `DeployPageTest`, the smoke set. `tests/browser/toy_update.mjs` with the real train set: hidden when current, appears for a new version without moving Open or Discuss, hidden again after the update, shown when the repository doesn't answer. Pending: production.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed).

## Execution history

Planning commit: `356eefc6a`. Built as planned.

## Verification

- `./v3 test --smoke ToyInstallerTest ToysPageTest ToyThreadTest ToyPackTest DeployPageTest`: 562 passed. The full suite was not run.
- `tests/browser/toy_update.mjs` with the real train set, in Chrome, at 375 and 1280 px: Update is hidden when the site has the newest version; it appears when the check finds one, and Open, the thread link and the switch stay in place; it is there from the start on the next visit; it goes after an update; it shows when the repository doesn't answer, and pressing it says so. The row still passes in every theme.
- `tests/browser/toys.mjs` in Chrome: passed.
- The check against the train set's real address on GitHub took 0.2 seconds here.
- Not checked: production, WebKit and Firefox, a real phone.

## Outcome

Delivered as planned. On the first visit after the deploy nothing is remembered yet, so Update shows once more.

## Study history

2026-12-28: intake and plan handoff **0.25**, scope v1, starting revision `1439f84`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-28: closeout **0.25**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*
