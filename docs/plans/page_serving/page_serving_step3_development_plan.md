> **Feature plan:** [Step 1](./page_serving_step1_solution_assessment.md) · [Step 2](./page_serving_step2_feature_description.md) · [Step 3](./page_serving_step3_development_plan.md) · Step 4

Debug mode: enabled ([debug log](./page_serving_debug_log.md))

Status: Approved Step 3, 2026-12-21 (approves the Fastmod table in the private database instead of the thread label field). Built on Approved Step 2, commit `866a839`. Development not started (Ilya: commit and push the plan only).

Effort study: `v3/page_serving` ([ledger](../effort_ledger/page_serving.md))

**Cycle estimate: 0.9** (this cycle's revised scope, checklist items 1–2; the original 2.6 for items 1–4 stays on record)

Storage changes: none to the read model. One new table in the private Fastmod database (`state/private/fast_scores.sqlite3`), which is outside the read model and outside every public download. This differs from Step 2's storage line; see Key Risks.

# Step 3: Development Plan — measure the render, take Fastmod off the read path

## Scope of this cycle

Checklist items 3 (never render while a visitor waits) and 4 (write-time publishing) together exceed Step 3's limit of about eight stages and a day of work, and their design depends on what item 1 measures. So this cycle builds items 1 and 2. Items 3 and 4 become their own cycles that start at Step 3 under this cycle's approved Steps 1–2, and the checklist records the split.

## Completion Contract

- Normal entry: loading any page on zenmemes.com, signed in or not, including a high-traffic miss.
- End to end: Server-Timing and the slow-page list show the renderer's inside (`hr_` steps) and the template's inside, and `fastmod_tags` is under 10 ms on every page, with the same tags shown as before.
- Recovery: if the precomputed tags are missing or out of date, pages show the tags from the current slow path until a refresh finishes; a refresh command rebuilds them.
- Deployment: deployed to zenmemes.com; numbers recorded from prod and from Ilya's iPhone (π line).
- Release: merged to `main` and deployed; checklist items 1–2 ticked with evidence.

## Key Risks

- **High risk:** tags shown differently after the change (a Fastmod tag missing or wrong on a thread). Early validation: a test compares the old and new paths on the same data, and on prod we compare `/tags/` pages before and after. Mitigation: keep the old path as the fallback whenever the precomputed table isn't current.
- Step 2 said Fastmod tags would go into the existing thread label field. Planning found that this field is in the read model, which anyone can download (`/downloads/read_model.sqlite3`) and which full rebuilds recreate from Git records alone. Putting Fastmod's private results there would leak them into the download and need the private database during rebuilds. A table in the private Fastmod database avoids both. Approving this Step 3 approves that change.
- The renderer's stderr is capped at 64 KB and parsed line by line; timings must stay one short line.
- Per-request asset hashing may itself be a cost (it hashes every referenced CSS/JS file, including the SQLite viewer on list pages). Stage 2 measures it; fixing it belongs to a later item.

## Stage 1 — The renderer reports its own steps

- Goal: split `ht_render` into named steps.
- Dependencies: none.
- Expected changes: the isolated render worker starts its own request timer (no header callbacks), records process startup (from PHP start to first stage), the page's own steps (the same `fastmod_tags`, `read_model_check`, `template` marks) and asset copying, then writes one `High-traffic timing:` line to stderr. The parent parses it and adds each as `hr_<name>` beside `ht_render`. Planned signature: `RequestTiming::fromHeaderValue(string): array`.
- Verification approach: unit test of the parse and merge; a local high-traffic render shows `hr_` steps that add up to about `ht_render`.
- Risks or open questions: a worker from older code prints no line; the parent then shows `ht_render` alone.
- Canonical components/API contracts touched: `Host/SharedRenderWorker`, `Host/HighTrafficCache::render()`, `Support/RequestTiming` (reuse its formatter).

## Stage 2 — The template's inside

- Goal: split `template` into page body, layout and asset hashing.
- Dependencies: none.
- Expected changes: marks `tpl_page` (page template), `tpl_layout` (layout and partials) and `asset_hashes` (time spent hashing assets for fingerprinted names, summed).
- Verification approach: test that the three appear and that `template` still contains them; local `/threads/` and `/recent/` loads.
- Risks or open questions: nested marks could double-count in readers' heads; the π line lists only top-level steps plus these three.
- Canonical components/API contracts touched: `View/TemplateRenderer::renderPageTemplate()`, `Host/AssetFingerprint::assetHash()`.

## Stage 3 — Deploy and measure

- Goal: numbers that plan items 3–4.
- Dependencies: Stages 1–2.
- Expected changes: deploy; over a day, collect the slow-page list and Server-Timing for the navbar pages, including at least one high-traffic miss; Ilya checks the π line on his iPhone.
- Verification approach: record a table of steps per page in the Step 4 summary; name the top three costs.
- Risks or open questions: no high-traffic miss happens that day. Mitigation: an operator purge from Tools → Operations forces one at a quiet time.
- Canonical components/API contracts touched: Tools → System status slow-page list; `quill.py deploy`.

## Stage 4 — Precomputed Fastmod tags

- Goal: a private table of each post's Fastmod tags, kept current.
- Dependencies: none.
- Expected changes: a table in the private Fastmod database: post, content fingerprint, tags, plus one row recording which mappings and rubric revision it was built for. Rows are written when a score is saved or imported. A full refresh (`./v3 fast-score refresh-tags`, also queued for the worker) runs when the mappings or revision change, and once after deploy.
- Verification approach: tests that a saved score, an import and a mapping change each produce the same tags the current per-request code computes.
- Risks or open questions: a backfill import of thousands of scores; it writes rows in the import's own transaction.
- Canonical components/API contracts touched: `Scoring/SqliteFastScoreStore::save()` and `importScoredRows()`, `Scoring/FastmodDerivedTags::candidates()` (reused as the refresh's source), `scripts/fast_score.php`, task queue.

## Stage 5 — Read tags from the table

- Goal: `fastmod_tags` under 10 ms.
- Dependencies: Stage 4.
- Expected changes: on each new read-model connection, attach the private table read-only and build the same `threads` view from it, using only rows the refresh marked current. When the table is missing or built for other mappings, use today's path and queue a refresh.
- Verification approach: the comparison test from Key Risks; timing test on a large fixture.
- Risks or open questions: checking the fingerprint while reading would bring back per-request hashing. Mitigation: the fingerprint is checked when the row is written, and Stage 6 drops a row when its post changes, so reading needs no hashing.
- Canonical components/API contracts touched: `Scoring/FastmodMetaRead::forApplication()` / `decorate()`, `Http/RouteServices::pdo()`.

## Stage 6 — Keep the table current on edits and switches

- Goal: no stale tags after a post changes, is retracted, or the flag changes.
- Dependencies: Stage 5.
- Expected changes: post edits, retractions and title changes drop that post's row (the read path then skips it until rescored); turning Automatic Fastmod tagging on queues a full refresh; off skips the attach.
- Verification approach: tests for each case.
- Risks or open questions: a write path that changes a post without passing through the shared write service. Validate by listing post-changing write paths first.
- Canonical components/API contracts touched: `Write/LocalWriteService`, `Scoring/FastmodTaggingPolicy`.

## Stage 7 — Deploy, compare tags, measure

- Goal: the Contract's evidence on prod.
- Dependencies: Stages 4–6.
- Expected changes: deploy; run the refresh; compare `/tags/` and tagged threads before and after; collect `fastmod_tags` from Server-Timing and the slow-page list; Ilya's iPhone π line.
- Verification approach: results in the Step 4 summary; checklist items 1–2 ticked.
- Risks or open questions: a mismatch means rollback through Deploy history while it's fixed.
- Canonical components/API contracts touched: deploy history and rollback, Tools → System status.

## Concepts touched

Fastmod scoring (changed: tags precomputed in the private database), high-traffic mode (renderer timing), static publication (unchanged). Proposed inventory addition: "Page timing" (Server-Timing, slow-page list, π line), from page_timing.

*— Claude (claude-opus-5-5), 2026-12-21 UTC*
