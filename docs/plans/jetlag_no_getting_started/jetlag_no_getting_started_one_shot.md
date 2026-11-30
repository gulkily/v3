# JetLAG HQ without Getting started

Cycle: `v3/jetlag_no_getting_started`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [mitrapclub no Getting started](../mitrapclub_no_getting_started/mitrapclub_no_getting_started_one_shot.md). Follows: [JetLAG HQ site](../jetlag_site/jetlag_site_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_no_getting_started_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_no_getting_started.md)

Extended estimates: disabled

**Cycle estimate: 0.05 (intake)**

Status: implemented and verified locally; PR pending; next permitted action: maintainer review.

## Original request

2026-11-29, in chat, about the JetLAG HQ site: "after: how do i get rid of getting started link/section?"

Feedback items: none match.

## Authorization

Asked about the jetlag site just set up; the existing `gettingStarted` profile setting does exactly this. One-shot through an open PR. Excluded: other profiles, merge and deployment.

## Outcome and work type

Application change: the `jetlag` profile sets `'gettingStarted' => false`, so the board shows no Getting started link and `/start/` answers 404. Allowed paths: `SiteProfileRegistry`, `tests/BoardListTest.php`, this folder, the plans index and the ledger.

## Approach and risks

One profile line, the same as mitrapclub. No new risk.

## Reuse decisions

Existing `gettingStarted` setting (`SiteProfileRegistry::gettingStarted()`); the existing test covers both sites.

## Completion conditions

With `FORUM_SITE_ID=jetlag`, the board shows no Getting started link and `/start/` is 404. Release condition: an open PR.

Concepts touched: none.

## Verification and recovery plan

`./v3 test --smoke BoardListTest SiteProfileRegistryTest`. Full suite not run. Recovery: remove the line.

Starting revisions and branch: `origin/main` `c694f4194`; branch `feat/jetlag-no-getting-started`.

Planning commit: `f0853a8c6`.

## Dated execution history

- 2026-11-29: record written; planning commit `f0853a8c6`.
- 2026-11-29: `'gettingStarted' => false` on the jetlag profile; `BoardListTest::testSiteWithoutGettingStartedHasNoStartPageOrLinks` now checks mitrapclub and jetlag.

## Verification

`./v3 test --smoke BoardListTest SiteProfileRegistryTest`: 510 run, 510 passed. Full suite not run.

## Outcome

Delivered: no Getting started link or /start/ page on JetLAG HQ. Commit/merge status: PR pending.

## Study history

- 2026-11-29 UTC, intake: **0.05**. Claude, single exposed rater.
- 2026-11-29 UTC, closeout: **0.05**.

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5
