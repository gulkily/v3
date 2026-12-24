# RAP expansions from posts

Cycle v3/rap_bucket · One-shot with approval · [Plans](../README.md)

Effort study: `railspike-effort` / `v3/rap_bucket`; host ledger [rap_bucket.md](../effort_ledger/rap_bucket.md). Standing P2 enrollment. Extended estimates: disabled.

**Cycle estimate: 0.1**

Status: implemented, PR open; next permitted action: maintainer merge. Approved by Ilya, 2026-12-24, as cycle 2 of [rap_wordmark](../rap_wordmark/rap_wordmark_one_shot.md#cycle-2-rap_bucket).

Storage changes: none

## Original request

"anticipate that this will come from user content later, basically if there's any comment or thread that is just 3 words that begin with r a p, we add it to the bucket" (Ilya, 2026-12-24). "please go ahead, i merged" (same day, after PR #732).

## Outcome

A comment or thread that is just three words starting with r, a and p joins the lines the MIT Rap Club home page stacks where "rap" goes. The rules are the approved ones in the parent record.

## Approach

- The posts are found with `RecentPostRepository::since()`, which already leaves out hidden, retracted, flagged and identity posts, narrowed to approved authors. Existing fields used: `posts.subject`, `posts.body`, `posts.created_at`, `posts.attribution_counted`, `profiles.is_approved`.
- The starter list stays in the bucket next to the posts.
- A line posted today shows today, ahead of the daily turn, so its author sees it.
- The stack carries its date. `FrontController` already redraws a saved page whose markup is out of date; yesterday's stack becomes one more such case.

## Completion conditions

Tests for the matching rules, guests, pending and removed posts, repeats, today's line, and a saved home page from yesterday. Smoke set plus affected tests. PR open.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*

## Verification

- Passed: `./v3 test --smoke SiteWordmarkTest SiteProfileRegistryTest GalleryPageTest BoardListTest RecentPostTest` (569 run, 569 passed).
- Local mitrapclub instance with sample rows added to its read model: three lines by an approved member led the stack that day, starters filled the rest, a guest's line stayed out. Checked in Chrome at 375 and 1000px, with one very long line.
- Not run: the full suite, posting through the composer, a saved page served across midnight on a real server, Safari or Firefox.

## Limits

- High-traffic mode serves the home page straight from Apache, so there the day changes at the next cron refresh.
- At most 500 matching posts are read, oldest first.

## Study history

- 2026-12-24 UTC, execution entry: **0.1**. Closeout: retrospective **0.1**. Claude, single exposed rater. R1 not reverified this session.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
