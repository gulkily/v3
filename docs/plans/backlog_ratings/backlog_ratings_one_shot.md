# One-shot: backlog_ratings

Cycle `v3/backlog_ratings`, Railspike one-shot (standing P2 enrollment, no parent). Base `4cf94681c04b`.

## Request

The maintainer asked how to add effort and impact ratings to all unrated items on `/backlog`, then asked for all of them to be rated and a PR drafted.

## Change

- Every open item in `docs/feedback/items/` (332) gains `Impact`, and `Estimate` where it had none. The 25 existing estimates are unchanged.
- Each item gets one `Notes:` line naming the batch and a short reason. The line does not start with a date, so `touched` dates and the salient sort are unchanged (`FeedbackItem::touched()` reads only `YYYY-MM-DD:` note lines).
- The run's record, with every rating and reason, is `docs/feedback/triage/2026-11-29_ratings.txt`.
- `docs/feedback/README.md` is regenerated with `./v3 feedback index`.

Reuse: the existing `Estimate`/`Impact` headers from `docs/specs/feedback_item_record_v1.md`; no code changes.

## Checks

- `./v3 feedback check`: 393 items, 0 problems (36 shared-source review notes, all pre-existing).
- `./v3 feedback list --sort=impact` lists the rated items in impact order.
- `./v3 test --smoke BacklogPageTest FeedbackBacklogTest FeedbackItemCheckTest BacklogItemTextTest BacklogClaimsTest`: 549 run, 549 passed. Full suite not run.

## Limitations

Impact is one agent's draft from item text alone, for the maintainer to adjust. Several items look already done; they were rated as found and left for the completion sweep that follows.

## Study history

2026-11-29 UTC: one-shot; cycle estimate 0.15, retrospective 0.15, single exposed Claude rater, no pristine intake. Maintainer fit judgment pending.
