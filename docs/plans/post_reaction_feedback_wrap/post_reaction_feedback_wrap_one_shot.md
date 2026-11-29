# Post reaction feedback wrapping

Cycle: `v3/post_reaction_feedback_wrap`; Mode: one-shot; [Plans index](../README.md)
Debug mode: enabled (project marker)
Effort study: standing R1/P2; [ledger](../effort_ledger/post_reaction_feedback_wrap.md) at closeout.
Extended estimates: enabled (one bounded change, no separate options).

**Cycle estimate: 0.10**

Status: scoped to display only; branch `fix/post-reaction-feedback-wrap` starts at `dcfb654f9`.

## Scope and authorization

The [slow-connection report](https://zenmemes.com/threads/thread-20261129052252-3619689e) and [earlier report](https://zenmemes.com/threads/thread-20261121094029-5cb3096a) distinguish clipped feedback from its cause. Only the visual overflow is in scope. The user authorized straightforward, bounded ZenMemes fixes with draft PRs, not production test votes, posts, merge or deploy. Outbox persistence, retries, vote outcome and error wording are unchanged. No matching feedback item found in main; no corresponding open PR.

Claude identified the non-shrinking layout in the newer report. A disposable local fixture independently reproduced overflow on main at 320 and 390 px. Reuse the existing shared reaction feedback and natural-width action row in the root and reply cards and standalone post. Constrain the existing direct child to the row width and allow long tokens to break. Avoid forcing short feedback onto a new line when it fits. No markup, dependencies or migration. [Reaction record concept](../../concepts/reaction_record.md) used unchanged; no inventory change.

## Acceptance and verification

Through the usual action row, existing failure feedback remains readable in the card and does not scroll sideways. An ordinary short message can remain inline; initially hidden feedback stays hidden. Reuse public styles and synthetic fixture states at 320, 390 and 1280 px across Gloss, Ochre and Zalgo, plus focused verification/smoke with PHP 8.4. The fixture does not submit or queue a reaction. Original iPhone and its network failure remain deployment checks; the test does not establish delivery or recovery. No full suite.

Intake: 0.10 after exploratory reproduction, not pristine. Entry: 0.10; scope v1; single exposed Dot rater; R1/P2.
Planning commit: pending.

*Dot, 2026-11-29 UTC*
