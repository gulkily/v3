# Post "…" menu opens on the first tap

Cycle: `v3/post_menu_second_tap`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/post_menu_second_tap.md). Standing enrollment.

Extended estimates: disabled (no real alternatives or work units)

**Cycle estimate: 0.15 (clean intake, recorded before reading the implementation)**

Status: implemented and verified locally; next permitted action: maintainer review (PR), then one tap on "…" on his phone after deploy.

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

Planning commit: `5943c181e` (plan and index entry only, before any implementation).

Debug log: [post_menu_second_tap_debug_log.md](post_menu_second_tap_debug_log.md)

## Study history

- 2026-11-29 UTC, intake and execution entry: **0.15**, recorded before reading the implementation (clean intake). Claude, single exposed rater. Scope v1, reference R1, hashes not re-verified.
- 2026-11-29 UTC, closeout: retrospective scope assessment **0.15**. The fix matched intake; the extra effort went into confirming that the reply_full_card failure was there before this change. Measured time unknown.

## Dated execution history

- 2026-11-29: plan written and committed (`5943c181e`).
- 2026-11-29: new touch-reveal assertions added to `tests/browser/post_retraction_menu.mjs` first; against the old rule they fail with "touch: hovering a summary must not reveal the permalink", which confirms the cause in a browser.
- 2026-11-29: `site.css` touch reveal now reads `.post-card:hover:not(:has(a:hover, button:hover, summary:hover, label:hover))`; comment updated. The test passes.
- 2026-11-29, discovery (pre-existing, not caused by this change, not fixed here): `tests/browser/reply_full_card.mjs` fails on `origin/main` `41e5e9231005` exactly as on this branch (the optimistic reply card never appears; the reply goes through a full page submit). It already failed on 2026-11-08 at `4c4ffc3b2`, the last commit to touch the test, on a different assertion (phone card position on re-entry). Several causes, all in the reply submission flow, none in post menus or the permalink rule. Raised with the maintainer at closeout as a separate cycle instead of widening B02.

## Outcome

On touch screens, a tap on a post's "…" summary, its More summary, a resolution row summary or a label no longer counts as a card hover that reveals the permalink, so iOS Safari should open the menu on the first tap. Tapping card text still reveals the permalink; desktop hover is unchanged. Not checked on an iPhone.

## Verification

- `node tests/browser/post_retraction_menu.mjs`: PASS (new assertions fail on the old rule, pass on the new one).
- `./v3 test --smoke PostActionThemeTest AssetFingerprintTest`: 502 run, 502 passed.
- `node tests/browser/post_reaction_feedback.mjs`: PASS; `node tests/browser/prompt_card_like.mjs`: ok.
- `node tests/browser/reply_full_card.mjs`: fails on base and branch alike (see discovery).
- `./v3 feedback check`: 0 problems; `./v3 feedback index` rewritten.
- Full suite not run. iOS Safari's hover-tap heuristic not replayed; Playwright touch emulation checks the computed opacity it depends on.
- Themes: no theme sheet overrides the touch reveal (`content-interactions.css` only hides the permalink under a closed resolution row).

## Final review

Diff is one selector and its comment in `site.css`, one test block, the item file, the feedback index and this cycle's docs. No new component, no copy change, no nav change.

## Commit/merge/publication status

Completion commit: `0f7f765cb`. PR: https://github.com/gulkily/v3/pull/481 (open). Thread reply: https://zenmemes.com/threads/thread-20261128211836-cd173774#reply-20261129210701-cebf8ee552eee2282404ef981074947c. Not merged, not deployed.

## Attribution

Claude, 2026-11-29 UTC, model claude-opus-5-5.
