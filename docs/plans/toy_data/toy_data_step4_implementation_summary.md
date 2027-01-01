> **Feature plan:** [Step 1](./toy_data_step1_solution_assessment.md) · [Step 2](./toy_data_step2_feature_description.md) · [Step 3](./toy_data_step3_development_plan.md) · [Step 4](./toy_data_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/toy_data` ([ledger](../effort_ledger/toy_data.md)), standing enrollment P2
Extended estimates: disabled
**Cycle estimate: 0.50**
Status: Step 4 in progress on `feat/toy-data`. Step 3 approved 2027-01-01, commit `2acc4be2c`.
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

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
