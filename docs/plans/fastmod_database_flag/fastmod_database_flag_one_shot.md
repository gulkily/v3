# One switch for the Fastmod database

Cycle: `v3/fastmod_database_flag`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/fastmod_database_flag.md)

Extended estimates: disabled

**Cycle estimate: 0.25**

Status: plan written; next: implementation on `feat/fastmod-database-flag`.

Storage changes: none

## Original request

2026-12-27: "can we first please add a feature flag for using the fastmod database". Told that Automatic Fastmod tagging already covers page tags but not every use, the maintainer chose: "yes, that is the flag that i want, the full switch".

Feedback items: related to PF-20261111-B26 (first visits are slow). This gives the operator a way to remove the cost; it doesn't fix it, so the item stays open.

## Authorization

The request above: a one-shot with an open PR. Merge, deploy and turning the flag off stay with the maintainer.

## Outcome

`FASTMOD_DATABASE_ENABLED`, "Fastmod database", in the Fastmod group of Tools > Feature Flags. On by default, changeable from the site. With it off, nothing opens, creates or writes the Fastmod database. Stored scores stay, and turning it on brings them back.

Not included: making thread pages check only their own thread (the next change), and any change to scoring itself.

## Approach and reuse

`FAST_SCORING_ENABLED` depends on the new flag, using the existing `requiresEnabledFlag`. Automatic scoring and automatic tagging already depend on it, so they follow. Some code opens the database without evaluating a flag. Each of those asks one new check, `FastScoreDatabaseConfig::enabled()`, beside the existing `path()`.

| Use | With the flag off |
| --- | --- |
| Page tags (`FastmodMetaRead`) | Existing tagging policy returns first |
| Scores on a post's page (`RouteServices`, two lookups) | No score shown |
| Scoring a new post (`RouteServices`) | Not queued |
| Background scoring, both kinds (`scripts/task_queue.php`) | Task completes without work; stored work waits |
| Training (`RouteServices`, `ToolsPageController`, `scripts/task_queue.php`) | Retrain button hidden; a direct or already queued request says why |
| Backup (`ImageBackup`) | Archive has no scores |
| Import (`FastmodScoreImport`) | Posts import, scores are skipped and reported as `disabled` |
| `./v3 fast-score` | Stops and names the flag |
| System status | Existing check follows Fast scoring |

## Risks

- **An open path is missed.** Verified by searching every caller of `FastScoreDatabaseConfig::path()` and by a test that no database file is created.
- **A backup taken while off lacks scores.** Named in the PR. Nothing is deleted.
- **Already published static pages keep their tags** until rendered again, as with the existing tagging flag.
- **An invalid site flags record** falls back to the default, on, like today.

## Verification plan

Evaluator and presentation-order tests, a new `FastmodDatabaseFlagTest`, the existing Fastmod, local model, import, backup and task queue tests, and the smoke set. Pending: production.

Concepts touched: [Fastmod scoring](../../concepts/fastmod_scoring.md) and [effective tags](../../concepts/effective_tags.md) (changed).

Starting revision: `26c7c3275`

## Execution history

2026-12-27: plan written after reading every caller.

## Study history

2026-12-27 UTC: intake and plan handoff **0.25**. Single exposed Claude rater; pristine intake missing, the code was read first.

*— Claude Opus 5.6 · 2026-12-27 UTC*
