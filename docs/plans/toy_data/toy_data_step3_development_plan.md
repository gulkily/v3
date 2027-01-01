> **Feature plan:** [Step 1](./toy_data_step1_solution_assessment.md) · [Step 2](./toy_data_step2_feature_description.md) · [Step 3](./toy_data_step3_development_plan.md) · [Step 4](./toy_data_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/toy_data` ([ledger](../effort_ledger/toy_data.md)), standing enrollment P2
Extended estimates: disabled
**Cycle estimate: 0.50**
Status: Step 3 written 2027-01-01; awaiting approval. Step 2 approved 2027-01-01, commit `304c380f7`.
Storage changes: none. No read-model table, column or index is added or changed. The list is built from what the read model already holds (threads, replies, labels) and is kept in the worker's existing toy cache.
Feature flag: `FORUM_TOY_DATA_ENABLED`, off until turned on.

# Step 3: Development Plan: site content for a toy

## Completion Contract

- Normal entry, operator: Toys page, "Start its content thread" in the toy's row, post. Or reply `#toy-data-<name>` in an existing thread.
- Normal entry, visitor: reply in that thread, open the toy.
- End to end: the toy starts with the thread's replies in `window.toyData`, also with the server gone.
- Recovery: a list that can't be fetched leaves the kept list or `null`; the toy still starts.
- External verification: the fixture toy here. On production the maintainer's own check waits for the Prayer Wheel's next cycle (gulkily/prayerwheel, checklist item 3).
- Release: PR; then the maintainer turns the flag on.

## Key Risks

1. **Something private reaches a toy.** Impact: a leak into a page that can draw it. Early validation: Stage 2 writes the tests first (a retracted reply, a hidden reply, a private site, a tag from a non-operator) and builds the list only from the read `get_thread` already uses. Mitigation: no second query for "what is public".
2. **Reply text runs as code in the toy.** Impact: a visitor's reply could take over the toy. Early validation: Stage 3's first check is a reply holding `</script><script>`. Mitigation: the escaping `withState` already uses.
3. **The list slows the toy's start.** Impact: a wait before the toy shows. Early validation: Stage 2 times the answer for 200 replies. Mitigation: the toy page waits at most 3 seconds for the list, then starts with the kept one or `null`.
4. **The worker's toy cache gains a new kind of file.** Impact: the list could be dropped with an old version, or kept after its toy is gone. Early validation: Stage 4 runs `toys.mjs`'s update and removal checks with a list present. Mitigation: the list is kept and forgotten by the same functions as the toy's page.

## Design decisions the stages share

- The list has one address per toy: `/toys/<name>/data.txt`. It answers the same for every visitor, signed in or not.
- Plain text, one block per reply. Each block starts with a `Length:` line that gives the size of its text, so a reply's own blank lines can't split it. No JSON (project rule).
- With the flag off, no `Data:` line, or an unknown toy, the address is Not Found. With no chosen thread or no replies it answers an empty list.
- `window.toyData` is an array of texts, or `null`.

## Stage 1

- Goal: a pack can say that a toy reads a thread.
- Dependencies: none.
- Expected changes: `ToyPack` reads `Data: <toy> | thread` and gains `data(string $slug): ?string`. Mistakes are named with file and line: a toy the pack does not have, a kind other than `thread`, a second line for one toy. The "unknown key" message lists `Data`. `scripts/toys_check.php` prints the line and the tag to use. `docs/reference/toy_pack.md` describes the line. The fixture pack `tests/fixtures/toy_pack` gains a `Data:` line for one toy. Storage: none.
- Verification approach: `ToyPackTest` for the good line and each mistake; `./v3 toys check` on the fixture by hand.
- Risks or open questions:
  - Impact: an installed pack written before this cycle fails to load. Early warning: `ToyPackTest` on a pack with no `Data:` line. Mitigation: the line is optional.
- Canonical components/API contracts touched: `ToyPack` (pack format `toy-pack-v1`, extended, not versioned: old packs stay valid), `toys check` output.

## Stage 2

- Goal: the site can answer a toy's list, and only with public text.
- Dependencies: Stage 1.
- Expected changes: flag `FORUM_TOY_DATA_ENABLED` in `FeatureFlagRegistry`, default off, with its entry wherever flags are listed. `ToyThread` gains the data label (`toy-data-<name>`) and its resolver, on `SiteChosenThread`. A new class builds the list: the chosen thread's replies from the read `ApiTextController::getThread` uses, oldest first, without the opening post, without replies that hold only tags, the newest 200, each cut at 2,000 characters, 256 KB in all. `ToysPageController` answers `/toys/<name>/data.txt`. Signature: `ToyData::items(string $slug): list<string>` and `ToyData::text(list<string> $items): string`. Storage: none.
- Verification approach: a new `ToyDataTest`, written before the class: three replies in order; a retracted reply and a hidden reply left out; a tag-only reply left out; a non-operator's tag ignored; a newer operator tag moves the toy to another thread; the limits; flag off is Not Found; a private site answers an empty list; the answer is the same signed in and signed out. Time the answer for 200 replies.
- Risks or open questions:
  - Impact: Key Risk 1. Early warning: any test above failing. Mitigation: stop and fix before Stage 3.
  - Impact: high-traffic mode serves a stored copy of the address. Early warning: the test with high-traffic on. Mitigation: the address is answered live, as `/api/` reads are.
- Canonical components/API contracts touched: `SiteChosenThread` (reused), `ToyThread` (extended), `ApiTextController`'s thread read (reused), `FeatureFlagRegistry` (one flag), the route table for `/toys/`.

## Stage 3

- Goal: a toy starts with the list in `window.toyData`.
- Dependencies: Stage 2.
- Expected changes: `templates/pages/toy.php` names the list's address on the toy page when the flag is on and the toy's pack has a `Data:` line. `public/assets/toys.js`: `play()` fetches the list beside the document, waits at most 3 seconds for it, reads the blocks, and `withState` writes `window.toyData` beside `window.toyState` with the same escaping. Without the address, `window.toyData` is `null`. The fixture toy shows the items it got. `docs/reference/toy_pack.md` gains "Read what people wrote". Storage: none.
- Verification approach: `tests/browser/toys.mjs` gains checks: the fixture toy shows three replies in order; after a new reply and a reload it shows four; a reply holding `</script><script>` shows as text; with the flag off the toy gets `null`; with the list address made slow the toy starts within its limit. In Chrome, Firefox and WebKit.
- Risks or open questions:
  - Impact: Key Risks 2 and 3. Early warning: the first two browser checks. Mitigation: as above.
- Canonical components/API contracts touched: `toys.js` (`withState`, `play`), the toy page's `data-toy-…` attributes, the toy contract in the reference page (`window.toyData` added; `window.toyState` unchanged).

## Stage 4

- Goal: the toy has its list with no connection.
- Dependencies: Stage 3.
- Expected changes: `public/service_worker.js`: the list's address is a toy file of its toy. `keepToys` fetches it with the toy on each run. A request for it goes to the network first and falls back to the kept copy. `forgetToy` and a removed toy drop it. A toy turned off on the device keeps none. The offline cache revision changes if the worker's contract requires it. `docs/concepts/kept_page_copies.md` and `toy_pack.md` updated. Storage: none (browser cache only).
- Verification approach: `toys.mjs`: with the server gone, the fixture toy shows the last list, in a browser tab and in the installed app; after an update of the pack the list is still there; after the toy is turned off, it is gone. `OfflineNavigationWorkerTest`. Chrome, Firefox and WebKit.
- Risks or open questions:
  - Impact: Key Risk 4. Early warning: the update and turn-off checks. Mitigation: as above.
  - Impact: Offline Reading counts the list as an unknown file. Early warning: its Toys line in `toys.mjs`. Mitigation: count it with its toy.
- Canonical components/API contracts touched: the worker's toy cache (`keepToys`, `saveToy`, `forgetToy`, `toyAddress`), `offline_health.js` if it needs the new file named.

## Stage 5

- Goal: the operator can start the content thread from the Toys page, and the cycle is handed over.
- Dependencies: Stage 2 (the link), Stage 4 (handover).
- Expected changes: `ToyThread` gains the start address for the content thread (the toy's name as the title, the tag in the text). `templates/pages/toys.php`: in the row's small line, operators only, for a toy with a `Data:` line and no chosen thread, with the flag on: "Start its content thread", with the look of "Start its thread". `public/assets/toys.css` only if the line needs it. `docs/concepts/site_chosen_thread.md` and `feature_flags.md` updated. Step 4 summary, ledger, debug log, index. PR with a checkout snippet and the maintainer's steps. Storage: none.
- Verification approach: `ToysPageTest` (the link shows for an operator only, only with the flag on, and goes once a thread is chosen). `tests/browser/toy_update.mjs`'s every-theme pass at 375 and 1280 px with the link showing. The smoke set plus `ToyPackTest`, `ToyDataTest`, `ToysPageTest`, `ToyThreadTest`, `OfflineNavigationWorkerTest`; the full suite is not run. Replay of the whole flow through the pages: start the thread from the link, reply, open the toy.
- Risks or open questions:
  - Impact: two similar links in one row ("Start its thread", "Start its content thread") are mistaken for each other. Early warning: the row read aloud in the replay. Mitigation: keep the wording approved in Step 2; report it if it reads badly, and do not rename without the maintainer.
- Canonical components/API contracts touched: the Toys row from `toy_row_plain` (merged as PR #810), `ToyThread`, the compose address (`/compose/thread`, used as it is).

Concepts touched: [toy pack](../../concepts/toy_pack.md), [site-chosen thread](../../concepts/site_chosen_thread.md), [kept page copies](../../concepts/kept_page_copies.md), [feature flags](../../concepts/feature_flags.md) (changed); [thread text API](../../concepts/thread_text_api.md) (used unchanged).

## Effort snapshot

2027-01-01: Step 3 handoff **0.50** reaffirmed, scope v2, five stages. R1/P2, single exposed Claude rater.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
