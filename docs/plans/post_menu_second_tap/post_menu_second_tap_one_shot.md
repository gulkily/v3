# Post "…" menu opens on the first tap

Cycle: `v3/post_menu_second_tap`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/post_menu_second_tap.md). Standing enrollment.

Extended estimates: disabled (no real alternatives or work units)

**Cycle estimate: 0.15 (clean intake, recorded before reading the implementation)**

Status: planned; next permitted action: implement and verify.

## Original request

Feedback item PF-20261129-B02, "Post "..." menu needs a second tap on iPhone": "On iPhone, the item's "..." menu appears only after a second tap." Source: https://zenmemes.com/posts/reply-20261128211931-818afac3

## Authorization

The maintainer, in this session, 2026-11-29: "Please work on this v3 backlog item as one Railspike cycle, one-shot or staged as AGENTS.md says. ... Go all the way to an open pull request, or as close as you can get." Under [backlog to pull request](../../agents/backlog_to_pr.md), this authorizes a one-shot through pushing the branch, opening the PR and replying in the source thread. Exclusions: merging, deploying, other card hover effects.

The prompt had no `Claims:` line, so no claim was posted; the branch and open-PR search found no other work on B02 (`fix/post_menu_outside_close` is an older, merged branch about outside clicks).

## Outcome and work type

Application change. On a touch screen, one tap on a post's "…" summary opens its menu. The same holds for the card's other `<summary>` toggles (More, resolution rows) and labels. The permalink still shows when you tap elsewhere on the card; desktop hover is unchanged.

## Approach and risks

- Cause, from the source: `site.css` reveals `.post-card-permalink` (opacity 0 → 1) on `.post-card:hover` under `(hover: none), (pointer: coarse), (pointer: none)`. PF-20261111-B16 (commit `1e8b2498d`) skipped that reveal when the hover comes from `a` or `button`, which fixed Like. The "…" trigger is a `<summary>`, which is in neither list, so a tap on it still changes the card's visible content and iOS Safari spends the first tap as a hover. This matches the item's triage note.
- Fix: extend the same `:has()` exclusion to `summary:hover` and `label:hover`. One selector, same rule, no script.
- Considered: removing the touch reveal altogether. Simpler, but B16's reconciliation note says the touch reveal was deliberately restored, so it stays.
- Risk: browsers without `:has()` drop the whole rule and show no touch reveal. That is unchanged from today; the permalink is still shown on `:focus-within`.
- Not replayable here: iOS Safari's hover-tap heuristic. Playwright with touch emulation can check the computed style the heuristic depends on, but not the heuristic itself. Reported unverified on a device.

## Reuse decisions

- `public/assets/site.css` touch-reveal rule (around line 1992), extended in place; its comment updated.
- `tests/browser/post_retraction_menu.mjs` already builds a post card with the "…" menu under `site.css` in touch emulation; extend it rather than add a new test.

## Completion conditions

Touch emulation (390 px, `hasTouch`, `isMobile`): hovering or tapping the "…" summary leaves the permalink at opacity 0 and the menu opens on one tap; a tap on card text still reveals the permalink. Desktop (fine pointer): card hover still reveals it. No other file changes. Deploy with Deploy now; no schema change.

## Concepts touched

None.

## Verification and recovery plan

- `node tests/browser/post_retraction_menu.mjs`, with new assertions; confirm the new assertion fails against the old rule.
- `./v3 test --smoke` plus `PostActionThemeTest`.
- `./v3 feedback check` and `./v3 feedback index`.
- Not checked here: an actual iPhone. Maintainer next action: on the phone, tap "…" on a post once after deploy.
- Recovery: revert the commit.

## Starting revisions and branch

`fix/post_menu_second_tap` from `origin/main` `41e5e9231005`.

Planning commit: pending.

## Study history

- 2026-11-29 UTC, intake and execution entry: **0.15**, recorded before reading the implementation (clean intake). Claude, single exposed rater. Scope v1, reference R1, hashes not re-verified.

## Dated execution history

- 2026-11-29: plan written.
