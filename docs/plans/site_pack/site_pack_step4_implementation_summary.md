> **Feature plan:** [Step 1](./site_pack_step1_solution_assessment.md) · [Step 2](./site_pack_step2_feature_description.md) · [Step 3](./site_pack_step3_development_plan.md) · [Step 4](./site_pack_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./site_pack_debug_log.md)

Effort study: `railspike-effort` / `v3/site_pack`; [cycle ledger](../effort_ledger/site_pack.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.95**

Storage changes: none.

Step 4 entry (2026-12-12): Step 3 approved by the maintainer (by voice, "approve step three") and committed in `e30db8a`; planning gate verified (Steps 1–3 committed in `4267226`, `12fd95b`, `e30db8a`). Step 3 projection **0.95 reaffirmed** at entry, same rater and exposure.

Chronology note: a work-in-progress commit with the `SitePack` class alone (`a8503d6`) was pushed before this summary existed, because a repository hook asked for untracked files to be committed while Stage 1 was paused. It holds no tests or wiring; Stage 1's commit below completes it. Nothing was amended.

## Stage 1 - Pack reader and check

**Original estimate: 0.15**

- Changes:
  - `src/ForumRewrite/SitePack.php`: `fromDirectory()`, `problems()`, `warnings()`, `isUsable()`, `profile()`, `themes()`, `about()`, `value()`, `assets()`, `commit()`. Reading never throws; each mistake names `pack.txt` (or `about.txt`) and its line. Unknown keys are warnings. A theme without its own stylesheet uses its counterpart's, the way Gloss Dark uses Gloss's (`themes/<name>.css`).
  - `pack.txt` keys as planned (`Schema: site-pack-v1`, `Site-ID`, `Display-Name`, `App-Name`, `Default-Theme`, `Auto-Light`, `Auto-Dark`, `Permitted-Theme`, `Theme: name | label | mode | counterpart`, `Favicon`, `Calendar-Time-Zone`, `Site-Description`, `Busy-Title`, `Busy-Text`); `about.txt` through `AboutFile`.
  - `scripts/pack_check.php` and `./v3 pack check <path>` (exit 0 usable, 1 problems, 2 usage), in `Key: value` lines; listed in `scripts/README.md` and the `./v3` usage text.
  - Fixtures: `tests/fixtures/site_pack/` (Test Garden: two themes sharing one stylesheet, two built-in themes, About, favicon) and `tests/fixtures/site_pack_broken/` (one mistake per line).
  - `commit()` asks `git rev-parse HEAD` in the pack folder (only when it has a `.git`), so worktrees and packed refs work; the first draft read `.git/HEAD` by hand.
- Verification:
  - `SitePackTest` (5 tests: good pack as a profile, every broken line named, missing folder/files and bad schema, the CLI's output and exit codes, the commit of a pack that is its own repository): passed.
  - `./v3 test --smoke SitePackTest AboutFileTest`: 530 run, 530 passed.
  - `./v3 pack check` on both fixtures by hand: the good pack lists its site, themes, About, favicon and assets; the broken one lists nine problems and one warning, exit 1.
  - `php -l`, `git diff --check`. Full suite not run.
- Notes:
  - `./v3 pack check` needs a path for now; Stage 2 can default it to `FORUM_SITE_PACK` once the key exists (`DeploymentSettings::value()` refuses unknown keys).
  - Discovery for Stage 2: `SiteProfileRegistry::validate()` rejects permitted themes `ThemeRegistry` doesn't know, and pack themes join `ThemeRegistry` only in Stage 3. Stage 2 will register the pack's themes with the registry first (moving that part of Stage 3 earlier) or validate the pack profile after them; to be decided at Stage 2's start and recorded there.
- Estimate details: original scope as Step 3 Stage 1; uncertainty low; no revisions. **Retrospective stage-work assessment: 0.15**, as planned.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
