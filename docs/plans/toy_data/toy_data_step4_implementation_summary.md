> **Feature plan:** [Step 1](./toy_data_step1_solution_assessment.md) · [Step 2](./toy_data_step2_feature_description.md) · [Step 3](./toy_data_step3_development_plan.md) · [Step 4](./toy_data_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/toy_data` ([ledger](../effort_ledger/toy_data.md)), standing enrollment P2
Extended estimates: disabled
**Cycle estimate: 0.50**
Status: built on `feat/toy-data`, awaiting merge. Step 3 approved 2027-01-01, commit `2acc4be2c`.
Storage changes: none.
Feature flag: `FORUM_TOY_DATA_ENABLED`, off until turned on.

# Step 4: Implementation Summary: site content for a toy

Planning history checked before Stage 1: Step 1 approved in `ed956c674`, Step 2 in `304c380f7`, Step 3 in `2acc4be2c`, all on `main`. Branch `feat/toy-data` from `main` at `2acc4be2c`, which holds `toy_row_plain` (PR #810).

## Stage 1 - A pack can say that a toy reads a thread

- Changes:
  - `src/ForumRewrite/ToyPack.php`: reads `Data: <toy> | thread`; `data(string $slug): ?string`. Named mistakes: a toy the pack does not have, a kind other than `thread`, two lines for one toy, a malformed line. The unknown-key message lists `Data`.
  - `src/ForumRewrite/Support/ToyThread.php`: `dataLabel()` and `resolveData()`, on `SiteChosenThread` (brought forward from Stage 2, because the check prints the tag).
  - `scripts/toys_check.php`: prints "Reads: the replies of one thread; an operator chooses it with #toy-data-<name>".
  - `tests/fixtures/toy_pack/pack.txt`: the spinner has a `Data:` line.
  - `docs/reference/toy_pack.md`: the `Data` row in the table of lines.
  - Storage: none.
- Verification:
  - Passed: `./v3 test ToyPackTest` (5 run, 5 passed): the good line before and after its Toy line, each mistake with its line number, the check's output.
  - Passed: `./v3 toys check tests/fixtures/toy_pack` by hand: exit 0, one "Reads:" line, under the spinner.
- Notes: a pack without the line reads as before; the prayer wheel and train packs are unchanged.

## Stage 2 - The list address, public text only

- Changes:
  - `FeatureFlagRegistry::TOY_DATA_ENABLED` (`FORUM_TOY_DATA_ENABLED`): "Toys read a thread", off by default, needs Toys on, site-mutable, released 2027-01-01.
  - `src/ForumRewrite/Support/ToyData.php` (new): `items()` makes the list from a thread's visible posts; `render()` writes it as text.
  - `ToysPageController::data()`, `readsThread()`, `dataAddress()`; `Application` answers `/toys/<name>/data.txt` with `Cache-Control: no-cache`.
  - `tests/ToyDataTest.php` (new, written before the class), `tests/FeatureFlagEvaluatorTest.php`.
  - Storage: none. The list is read from the posts the thread page reads.
- Verification:
  - Passed: `./v3 test ToyDataTest` (5 run, 5 passed): order; the opening post, a retracted reply, a hidden reply and a reply of only tags are left out; an attached-image line is not text; a tag by someone who is not an operator changes nothing; a newer operator tag moves the toy; the toy's own thread (`#toy-<name>`) is a different thread; the limits keep the newest; flag off answers Not Found; a members-only site answers an empty list; a toy without a `Data:` line has no address.
  - Passed: 200 replies answered in 0.19 s in the test (limit in the test: 1 s).
- Notes: no reply ID, name or date is in the answer; the test checks that a reply's ID is absent.

## Stage 3 - The toy is given the list

- Changes:
  - `templates/pages/toy.php`: `data-toy-data="/toys/<name>/data.txt"` for a toy that reads a thread, with the flag on.
  - `public/assets/toys.js`: fetches the list without cookies, 3 seconds at most, and writes `window.toyData` beside `window.toyState` with the same escaping. Anything that is not a list (an error, a sign-in page, a late answer) gives `null`.
  - `tests/fixtures/toy_pack/spinner/index.html` shows the items; `tests/browser/toys.mjs` has a new check.
  - `docs/reference/toy_pack.md`: "Read what people wrote".
- Verification:
  - Passed, Chrome: flag off gives `undefined` and a 404; no chosen thread gives `[]`; a toy without the line gets `undefined`; a reply with `</script><script>`, U+2028, a backslash and the two characters `\n` arrives unchanged and runs nothing; a list held back 8 s gives `null` and the toy starts within the limit; a 503, an HTML page and an empty answer give `null`; the frame itself still can't fetch the address.

## Stage 4 - Offline

- Changes: `public/service_worker.js` keeps a toy's list in the toys cache when it saves the toy, renews it each time the toy's page fetches it, answers the kept one when the site does not answer within 2 seconds, and drops it with the toy. The Toys page names the address per row (`data-toy-data`), so a flag change renews the kept page.
- Verification:
  - Passed, Chrome: the list is kept before the toy is first opened; a reply written later reaches the toy and the kept list; with the server stopped the toy gets the kept list; a toy turned off keeps nothing, also after it is opened online.
  - Passed: `OfflineNavigationWorkerTest` in the smoke run below.

## Stage 5 - The operator's link, and handover

- Changes:
  - `ToyThread::startDataAddress()`; `templates/pages/toys.php`: "Start its content thread", operators only, for a toy that reads a thread and has none, with the flag on.
  - `public/assets/toys.css`: the row's links may take a second line. Three links did not fit a 375 px phone; before, the third was cut off.
  - `tests/browser/toy_update.mjs`: the every-theme pass now checks every row, with the flag on.
  - Concepts: toy pack, site-chosen thread, kept page copies, feature flags.
- Verification:
  - Passed: `./v3 test --smoke ToyPackTest ToyDataTest ToysPageTest ToyThreadTest OfflineNavigationWorkerTest FeatureFlagEvaluatorTest`: 591 run, 591 passed.
  - Passed: `tests/browser/toy_update.mjs`, Chrome: 21 themes at 375 and 1280 px, both rows, the new link showing.
  - Passed: `tests/browser/toys.mjs` with the Prayer Wheel pack loaded (`TOY_PACKS=../prayerwheel`): Chrome 28 of 28, Firefox 28 of 28.
  - Not clean: WebKit. Every check passed, but not in one run. Two full runs each had one timeout, in a different check that this work does not touch ("every toy listed plays", "installed app: toys go from the device when the site has none"); each passed twice when run alone. The two new checks passed in WebKit in both full runs.
  - Not run: the full suite (`./v3 fulltest`).
  - Not checked: a real phone; the flow by hand on zenmemes.com (the flag is off there).

## Changes from the plan

- The list's format. Step 3 said a length line per block. Built: a first line `Toy-Data: 1`, then one reply per line, with a line break inside a reply written `\n` and a backslash `\\`. Reason: a length in bytes is awkward to read in the page's JavaScript, and one line per reply can be read by eye. The first line lets the page and the worker tell a list from a sign-in or wait page.
- `resolveData()` and the tag name came in Stage 1, not Stage 2, because the pack check prints the tag.
- The row's links wrap on a phone (Stage 5). Not in the plan; found by the every-theme pass.

## For the maintainer

- To use it: turn on "Toys read a thread" on the Feature Flags page, then Toys, "Start its content thread" on a toy whose pack has a `Data:` line. No installed pack has that line yet; the Prayer Wheel gets it in epic item 3 (`prayer_wheel_site_prayers`).
- Risk named in Step 3, as built: two similar links in one row, "Start its thread" and "Start its content thread". Wording kept as approved.
- Order: replies come in the thread page's order. On a real site that is oldest first.
- Not built, not in scope: a link from the Toys row to the content thread once it is chosen. Readers reach it from the board.


*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
