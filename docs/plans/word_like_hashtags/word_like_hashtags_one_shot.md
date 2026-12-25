# #dad is a tag, not a colour

Cycle: v3/word_like_hashtags; Mode: one-shot; [Plans index](../README.md); follows [hashtag self tags](../hashtag_self_tags/hashtag_self_tags_step2_feature_description.md)
Debug mode: enabled (project marker; [log](word_like_hashtags_debug_log.md))
Effort study: railspike-effort, R1/P2 scope v1; [ledger](../effort_ledger/word_like_hashtags.md)
Extended estimates: enabled; one bounded change, no separate work units

**Cycle estimate: 0.10**

Status: built and locally verified; next permitted action: maintainer review of the PR.

Storage changes: none. The Activity drawer reads labels the thread row already carries.

Original request: the maintainer asked why searching "dad" doesn't find [this thread](https://zenmemes.com/threads/thread-20261204153517-fbb5d963) after he replied `#dad` three times. Feedback: PF-20261225-B01.

Authorization: on 2026-12-24 (America/New_York) the agent explained the cause, proposed the two changes below with their trade-off, and asked "Want me to build both changes as a one-shot and open a PR on gulkily/v3?" He answered "yes, please." Merging, deploying and posting on the site are excluded.

## Cause

`ThreadLabels::selfTags` skips hashtags shaped like a colour (three or six hex digits). d, a and d are hex digits, so the four `#dad` replies saved without a label. [Search by tag](../search_tags/search_tags_one_shot.md) had nothing to match and `/tags/dad` is a 404. The Activity drawer names a reply's hashtags with the older `fromBody` rule, so it still said "ilyag tagged #dad" and linked the 404.

## Outcome

Application change.

1. On a line made only of hashtags, a colour-shaped hashtag made only of letters is a word and tags: #dad, #bad, #facade. Still skipped there: any with a digit (#c0ffee, #008080) and one letter repeated (#fff). In the closing run after other text ("paint it #bad"), all colour-shaped hashtags stay references, as now.
2. The Activity drawer says "tagged" and links a hashtag only when the thread carries it. Any other hashtag is shown as text after "posted".

This revises the colour rule approved in hashtag_self_tags Step 2.

Excluded: adding labels for posts already saved (one new `#dad` reply does it), and searching reply text ([board search checklist](../board_search_checklist.md) item 2).

## Approach and risks

- **Letters-only colours.** `#abc` or `#decade` alone on a line becomes a tag even if a colour was meant. Accepted: a hashtag-only line is a deliberate act. A word list was rejected: it needs upkeep and fails on other languages.
- **Drawer checks the thread, not the rule.** Applying the new rule in the drawer would make the old `#dad` replies claim a tag they never added. The thread's own labels and board tags are the truth, for either setting of the flag and after a label is removed.
- **PHP and JavaScript drift:** both read the shared examples file.

Reuse: `ThreadLabels::selfTags`, its twin `hashtag_tags.js`, the shared examples, `ThreadActivity` and the drawer partial. No new component, CSS or route.

Concepts touched: [Thread labels](../../concepts/thread_labels.md) and [Thread activity](../../concepts/thread_activity.md), changed.

## Verification and recovery plan

- Shared examples for word-like, colour and closing-run cases in both languages; drawer cases for carried, missing and mixed hashtags; an end-to-end reply of `#dad` found by search.
- Smoke set plus the affected tests. Full suite not run, per AGENTS.md.
- Recovery: revert the commit. Labels already written stay valid.

Starting revision: fdd39584ab3aa74574e2d1176f1fdd799dc269a3 on main; branch fix/word_like_hashtags.
Planning commit: 2aad4b27c0b1aa60d279616c73dbedb9ccc45bf7.

## Study history

- Intake and execution entry, 2026-12-25: 0.10 whole-cycle projection, scope v1, R1/P2. One exposed rater (Claude), after diagnosing the cause in the source, so no pristine intake exists.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Dated execution history

- 2026-12-25: built as planned; no scope change. The thread page passes the thread's board tags and labels to `ThreadActivity::partition`.
- 2026-12-25, correction: the drawer test's first new expectation was wrong, because its fixture thread already carries both hashtags. The test now adds `#fff` for the "posted" case.

## Outcome

Delivered as scoped. Replies saved before the change stay unlabelled, so the reported thread needs one new `#dad` reply after deployment. Until then its Activity entries read "posted #dad".

## Verification

| Check | Result |
| --- | --- |
| New and changed cases on the old code | 5 of 5 failed, as expected |
| `./v3 test --smoke` with `ThreadLabelsTest`, `HashtagTagsTest`, `ThreadActivityTest`, `PostSignalsTemplateTest`, `BoardSearchTest`, `TagPaginationTest` and two `WriteApiSmokeTest` cases | 554 of 554 passed (PHP 8.3 CLI) |
| Reported case: reply `#dad`, then `/search?q=dad` and `/tags/dad` | Both list the thread, in a test instance |

Not verified: the full suite, a real browser or the themes (no CSS or markup structure changed), and the live site after deployment.

Final review: diff limited to the rule and its JavaScript twin, the drawer and its caller, tests, concepts and this cycle's records.
Commit/merge/publication status: completion commit pending; not merged or deployed.

- Closeout, 2026-12-25T03:35Z: scope v1 delivered. Retrospective scope assessment 0.10, same rater; maintainer acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
