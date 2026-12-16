# registration_speed debug log

## 2026-12-16T06:30Z — Step 1
Attribution: Claude · Model: claude-opus-5-5

**Necessary/useful instructions**
- `AGENTS.md` "search `docs/feedback/items/` and existing plans first": led to the [rebuild triggers checklist](../rebuild_triggers_checklist.md) and [profile registration checklist](../profile_registration_fix_checklist.md), which already name both costs. Without them the assessment would have re-derived October's work. Retain.
- `./v3 plans open` at session start: confirmed no open cycle already covers name saves. Retain.
- Read-model schema section: forced an explicit `Storage changes:` line; checking it showed the author indexes from REG-04/05 already exist. Retain.

**Redundant/unnecessary instructions**
- None noted.

**Inapplicable instructions**
- Navigation icons, render definitions, UI copy: no UI change in any option.

**Uncertain assessments**
- Intake estimate could not be pristine: the cause had to be found before the scope existed. Recorded as exposed.
- Production timing comes from record and metadata timestamps (name `Created-At` vs `rebuilt_at`), not from stage timings, because the name save returns none. Option A's first question proposes adding them.
- zenmemes.com was unreachable from the workspace sandbox; the copy was downloaded and measured on a separate cloud machine. Its canonical files were committed as one Git commit, so history-dependent rebuild work (feature-flag replay) is cheaper there than on production.

## 2026-12-16T06:05Z — Step 2
Attribution: Claude · Model: claude-opus-5-5

**Necessary/useful instructions**
- Shared implementation standards, "identify all existing surfaces that already render the data": found three more copies of the name beyond profiles and post labels (`approved_by_label`, `activity.author_username_token`, name-change activity rows) and that the rebuild assigns shared-name routes by file order. Both raised the estimate. Retain.
- Step 2 "Known user or environment": forced the DreamHost fallback and live-check evidence to be stated. Retain.

**Redundant/unnecessary instructions**
- None noted.

**Inapplicable instructions**
- Documentation-only scope fields: application change.

**Uncertain assessments**
- The live check needs a fresh key on zenmemes.com, which leaves a test member behind; Step 3 should say who runs it and how the key is retired.

## 2026-12-16T06:25Z — Step 3
Attribution: Claude · Model: claude-opus-5-5

**Necessary/useful instructions**
- Step 3 "replay the known environment as acceptance": led to a live check that re-saves Claude's own name instead of creating a throwaway member, which also exercises the heaviest rename. Retain.
- Shared standards "inspect existing surfaces": found `ReadModelSnapshot::differences` and `invalidateRemovedPost()`'s top-level/offline set to reuse, and that the prebuild catch-up deliberately falls back for names (`PrebuildSwitchTest`), now recorded as out of scope. Retain.

**Redundant/unnecessary instructions**
- None noted.

**Inapplicable instructions**
- Documentation-only scope fields.

**Uncertain assessments**
- Stage 3 may exceed 50 lines (two callers, a sync method, an invalidator method, tests); kept whole because splitting wiring from clearing would ship a save that clears nothing. Raised in the handoff.

## 2026-12-16T07:20Z — Step 4
Attribution: Claude · Model: claude-opus-5-5

**Necessary/useful instructions**
- Step 3's "tests first, equal to a full rebuild": the whole-database snapshot comparison was the one check that mattered; a mutation (approver label skipped) failed it at once. Retain.
- AGENTS.md test rule (smoke plus touched tests, no full suite): kept each stage's run under three minutes. Retain.
- AGENTS.md feedback-item rule: filed PF-20261216-B01 with `Workflow: blocked` until deploy. Retain.

**Redundant/unnecessary instructions**
- "Stage 1 tests fail until Stage 2" in the plan was wrong for a refactor of a path that already rebuilds; the failing assertions only come with the new path. A plan template line asking "what makes this test fail today?" would catch it.

**Inapplicable instructions**
- Navigation icons, render definitions, UI copy: no UI change. Schema-change checkpoints: no storage change.

**Uncertain assessments**
- Stage 3 ran to about 180 lines with tests, over the 50-line guide, as flagged at Step 3.
- The production timing is still inferred; the live check (Stage 5) is pending deploy.
