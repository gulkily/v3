# Code untangling checklist

Coordination record for making v3 easier to change: one copy of each rule, smaller central files, and parts that depend on each other in one direction. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by Ilya on 2026-12-23 (evening, local time). Approver: Ilya.

No item changes what the site does, except items 1 and 6, which add checks. This is not a rewrite.

## Resume here

Next: item 1 `rebuild_compare` (staged), Step 2 written; waiting on "Approved Step 2". On `main`; no feature branch yet. Last session: 2026-12-24 UTC.

## What prompted it

"I also feel like everything is kind of spaghetti code mishmashed together rather than modular. Would you say so?" (Ilya, 2026-12-23)

Measured at `b963a67`:

- Of 652 PHP files in `src/`, 578 are under 300 lines. Most code already sits in small files, in folders by subject.
- `src/ForumRewrite/Write/LocalWriteService.php` has about 6,500 lines and 215 functions. It handles posts, reactions, keys, approvals, invitations, retractions and site settings.
- `ReadModelBuilder.php` and `IncrementalReadModelUpdater.php` share 18 method names. Nine bodies are identical, and the rest differ in form or error handling. No rule was found to disagree, but nothing stops one copy from changing alone.
- 29 pairs of folders under `src/ForumRewrite/` use each other in both directions. This counts name references, so some may be comments.

## Reuse inventory

Read at `b963a67`. Each item re-checks its own part before planning.

- `src/ForumRewrite/ReadModel/ReadModelCandidateBuilder.php`: builds a database beside the live one.
- `tests/Support/ReadModelSnapshot.php`: compares two databases, skipping per-build values.
- `src/ForumRewrite/Security/ApprovalTarget.php`: a rule already moved to one shared class, but the live updater still has its own copy.
- `src/ForumRewrite/Cockpit/RebuildCheck.php`: the cockpit check a nightly comparison could sit beside.

## Items

- [ ] **1. `rebuild_compare`** (staged; estimate 0.40) — rebuild beside the live database, list the differences, and leave the live one alone. [Step 1](./rebuild_compare/rebuild_compare_step1_solution_assessment.md)
  - Status: Step 1 approved 2026-12-24 UTC (Option B, a command plus a System status button). [Step 2](./rebuild_compare/rebuild_compare_step2_feature_description.md) written 2026-12-24 UTC; awaiting approval.
- [ ] **2. `shared_read_model_rules`** (one-shot or staged; estimate 0.35) — the rebuild and live updates call one copy of each shared rule. Run item 1 before and after.
  - Status: not started.
- MVP line (proposed): items 1–2.
- [ ] **3. `split_write_settings`** (staged; estimate 0.35) — move site settings (feature flags, tagsets, high traffic, attribution cutoff, operator grants) out of `LocalWriteService.php`. First because it touches posting least, so it settles the pattern safely.
  - Status: not started.
- [ ] **4. `split_write_identity`** (staged; estimate 0.45) — move keys, names, approvals and invitations out.
  - Status: not started.
- [ ] **5. `split_write_posts`** (staged; estimate 0.45) — separate posts and replies from reactions, tags and retractions.
  - Status: not started.
- [ ] **6. `folder_direction_check`** (one-shot; estimate 0.15) — a test records today's two-way folder pairs and fails when a new one appears. The list can only shrink. It can run at any time.
  - Status: not started.
- [ ] **7. `rebuild_compare_nightly`** (one-shot or staged; estimate 0.20) — run item 1 on a schedule and show a cockpit caution when something differs. Waits for a clean run on production.
  - Status: not started.
- [ ] **8. `compare_on_rebuild`** (one-shot or staged; estimate 0.25) — each rebuild compares its new copy with the database it replaces and logs the result. Keeps the old database too, if that turns out easy.
  - Status: requested for later by the maintainer, 2026-12-24 UTC. A rebuild after a schema change can't be compared row by row, so it would log that instead.

## Decisions so far

- Comparing a rebuild with the live database comes first, before merging the duplicated rules. (Ilya, 2026-12-23)
- Item 1 is a command plus a button; comparing at every rebuild comes later. (Ilya, 2026-12-23)

## Open questions

1. Is items 1–2 the right MVP line? (epic)
2. Should the split start with settings, as proposed, or with posts, where most features land? (items 3–5)

## Later, not planned

- Split `public/assets/browser_signing.js` (about 4,800 lines).
- Shrink `src/ForumRewrite/Application.php` (about 3,900 lines).
- Remove the existing two-way folder pairs one at a time.
- A plain-words map of where things live.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
