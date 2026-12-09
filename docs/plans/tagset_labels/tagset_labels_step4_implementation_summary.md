> **Feature plan:** [Step 1](./tagset_labels_step1_solution_assessment.md) · [Step 2](./tagset_labels_step2_feature_description.md) · [Step 3](./tagset_labels_step3_development_plan.md) · [Step 4](./tagset_labels_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/tagset_labels`; [cycle ledger](../effort_ledger/tagset_labels.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.40**

Storage changes: none.

## Step 4 entry

- Planning gate: approved Step 1 `4bf214c`, Step 2 `66cbd62`, Step 3 `77866de` on `feat/tagset-labels`, each checked for content.
- Entry projection: 0.40, Step 3 value reaffirmed before implementation. Single exposed Claude rater.
- Feedback items: none match (searched `docs/feedback/items/` for tagset, unlock, unclaim, button word).

## Stage 1 - Tagsets v2 parsing, labels, warnings

**Original estimate: 0.12**

**Retrospective: 0.10**

- Changes:
  - `Tagsets.php`: `Schema:` accepts `tagsets-v1` and `tagsets-v2`; no line means v1.
  - `Labels: tag=word, ...` is valid only under v2. Each tag must be one the block unlocks; the word is 1 to 40 characters, no comma or `=`, kept as written.
  - In v2 an unknown key is skipped and reported by the new `Tagsets::warnings()`. `check()` keeps its signature (errors only); both share one walker, `inspect()`.
  - `parse()` stores each block's `labels`; new `labelFor()`.
- Verification:
  - `./v3 test --smoke TagsetsTest`: 518 of 518. New: `testV2LabelsNameTheButtonWord`, `testLabelMistakesAreErrors`, `testV2SkipsUnknownKeysWithAWarning`. `testCheckNamesTheLineOfEachProblem` now uses `tagsets-v9` for its bad schema line, since v2 is valid.
  - High-risk early check: `main`'s `Tagsets::check()` on a v2 text reports `unsupported schema "tagsets-v2"` and `unknown key "Labels"`. So an older install falls back to its shipped rules and names the cause on Tag Unlocks, as planned.
- Notes:
  - `parse()` stays lenient and reads labels in any text; `check()` is the gate for saved site records, and the shipped file is checked by `testCheckAcceptsTheShippedFileAndEmptyText`.
- Estimate details: original scope as in Step 3; no revisions; retrospective a little under, since the shared walker made the warning path small.

*— Claude · 2026-12-09 UTC*
