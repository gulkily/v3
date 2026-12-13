> **Feature plan:** [Step 1](./forte_device_list_step1_solution_assessment.md) · [Step 2](./forte_device_list_step2_feature_description.md) · [Step 3](./forte_device_list_step3_development_plan.md) · [Step 4](./forte_device_list_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/forte_device_list; ledger [`docs/plans/effort_ledger/forte_device_list.md`](../effort_ledger/forte_device_list.md); standing P2 enrollment
Extended estimates: enabled
Branch: `forte-device-list`, fast-forwarded from `e6fe7de` to `34059bc` (Approved Step 3)
Planning history: Step 1 approved `e6fe7de`; Step 2 approved `230c863`; Step 3 approved `34059bc`. Contents checked.
Status: Stages 1–2 done; Stage 3 next

**Cycle estimate: 1.10** (Step 4 entry: Step 3 projection reaffirmed, unchanged)

# Step 4: Implementation Summary — Forte board list on the device

Storage changes: none.

Stage estimates below are copied from Step 3 (rater Claude, 2026-12-13, R1, exposed). Copying is not a new rating.

## Stage 1 - iPhone memory probe

**Original estimate: 0.10**

- Changes:
  - None in the repository. The probe is a private page, kept outside the repository ("Forte memory probe", published 2026-12-13).
  - It builds 14,903 rows of made-up data with 22 tag sets as JSON text (2.01 MB, against 1.9 MB measured on qdb.us). It parses the text into columns and draws a windowed list.
  - "Run the test" sorts five times and scrolls to the end. A tab-load counter in session storage shows whether Safari reloaded the page.
- Verification:
  - Headless Chromium, 390 px wide: passed. Parse 81 ms; sorts 5–9 ms; 16 rows drawn; heap 13 MB; no script errors.
  - Ilya's iPhone (iOS 18.7, Safari 26.5), 2026-12-13: passed. Reloads mid-test 0; run 2.7 s; parse 24 ms; sorts 4/3/5/24/8 ms; 9 rows drawn; heap not reported by Safari.
  - An earlier run on probe version 1 scrolled one screenful at a time and took several minutes on the phone's small list strip. The tab held the data throughout without reloading.
- Notes:
  - "Add another copy" adds a further 14,903 rows, to show how much headroom the iPhone has.
  - Safari doesn't report heap size, so the mid-test reload counter is the pass signal there.
  - Probe fixes during the run (versions 2–4): count only reloads during a test, jump through the list in 60 steps, and show the result above the readout where the phone shows it.
  - The "Add another copy" headroom check was not run.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.10** (three probe fixes, offset by no repository changes)

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - List data endpoint

**Original estimate: 0.15**

- Changes:
  - New `src/ForumRewrite/Http/ForteThreadList.php`: compact rows (id, title, author, date, replies, score, tags), the one list sort, and the endpoint body. Titles use the same expression as `TemplateRenderer`'s `threadTitle`; tags follow the row template's rule.
  - The sort compares strings byte by byte after lower-casing and numbers by value. Ties keep list order, and a descending sort reverses the ascending one, as `applySort` did. Strings no longer compare as numbers ("9" now sorts after "10"), which the browser can't copy.
  - `score` is now a server sort column too; before, only the browser sorted by score.
  - `ForteBoardController`: `board()` sorts through `ForteThreadList`; new `threadList()`; the old private `resolveSort`/`sortValue` are gone.
  - `RouteServices::sendRevalidatedJson()`: ETag over the body, `Cache-Control: private, no-cache`, `Vary: Cookie`, 304 on a match. It mirrors `sendFeed`.
  - `/api/forte_thread_list` routed in `Application.php` and listed in `ApiRouteCatalog.php`.
- Verification:
  - `./v3 test --smoke ForteThreadListTest ForteBoardReaderTest ApiRouteCatalogTest LocalAppSmokeTest::testForteThreadDetailApiRendersOneRequestedThread LocalAppSmokeTest::testForteInitialPageOmitsUnselectedThreadContent`: 529 run, 529 passed (smoke set included). Full suite not run.
  - New `ForteThreadListTest`: sort ties and direction, text comparison, sort resolution, shared tag sets, endpoint order equal to the `/forte` page, and 304 on a matching ETag.
  - Size at qdb.us scale (14,903 synthetic rows): 2.22 MB JSON, 0.46 MB gzipped; subject sort 27 ms in PHP. Real titles measured 0.66 MB gzipped in Step 1.
  - Members-only access: inspected, not tested. `membersOnlyRequestAllowed` denies every path not on its list to unapproved viewers, and the endpoint isn't on it, the same as `/api/forte_thread_detail`. Step 3 planned a guest test; it was dropped as duplicating that gate's own tests.
- Notes:
  - The payload is JSON, like the other Forte APIs. It is a wire format, not a record, so the `Key: value` rule doesn't apply.
  - The browser sort (Stage 6) compares UTF-16 strings; it differs from PHP's byte order only for characters beyond U+FFFF against U+E000–U+FFFF. Accepted.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
