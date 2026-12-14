# Closing-a-plan help as a card at the bottom

Cycle: `v3/plans_close_help`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Effort study: `railspike-effort`, protocol P2, reference R1; standing enrollment (no separate ledger file for this 0.02 change)

Storage changes: none

**Cycle estimate: 0.02 (intake)**

Status: implemented, verified, PR opened; next action: maintainer review and merge.

## Original request

2026-12-14, with a screenshot of `/backlog/plans` on zenmemes.com, where the closing instructions sit as loose text at the top: "how can we improve on this? maybe move them to the bottom and put them into a module like all the other content?" Follows [plans_edit_links](../plans_edit_links/plans_edit_links_one_shot.md) (PR #680, merged).

## Outcome

The sentence moves from under the count line into its own card after the list, headed "Closing a plan". It uses the same card and heading as the groups. The wording now says the name links to GitHub and that the plan leaves the list after the next deploy. It shows only when the source is on GitHub, as before.

## Verification

- `./v3 test --smoke BacklogPageTest PlansOpenTest`; the test checks that the card comes after the list. Full suite not run.
- Local server screenshots at 1100 px and 390 px: the card sits under Parked and matches the other cards.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
