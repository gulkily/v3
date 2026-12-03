> **Feature plan:** [Step 1](./jetlag_board_trim_step1_solution_assessment.md) · [Step 2](./jetlag_board_trim_step2_feature_description.md) · [Step 3](./jetlag_board_trim_step3_development_plan.md) · [Step 4](./jetlag_board_trim_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./jetlag_board_trim_debug_log.md)

Effort study: `railspike-effort` / `v3/jetlag_board_trim`; [host ledger](../effort_ledger/jetlag_board_trim.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.35**

Approved planning commits on `feat/jetlag-board-trim`: Step 1 `c3166e161`, Step 2 `6eb84e435`.

## Completion Contract

- Normal entry: with `FORUM_SITE_ID=jetlag`, a member opens `/` or `/threads/` in a browser or the installed app, online or offline.
- End-to-end outcome: all threads newest first; no Tags / All / Liked / Newest / Oldest / Top row and no View query footer in the HTML; composer after the list; a thread posted from it shows at the top of the list.
- Recovery: removing any of the four settings from the profile restores today's behavior for that part. Existing URLs (`?view=liked`, `?sort=top`, `/tags/`) still work.
- Deployment/external verification: none in this cycle; the maintainer deploys to jetlaghq.com and sets nothing new (the settings ship in the profile).
- Release condition: an open PR with smoke tests and changed-area tests passing; full suite not run.

## Key Risks

- **High risk:** pending thread placement. With the composer at the bottom, the pending-thread shell would land below the oldest thread. Validate in Stage 2 with the browser test harness before the offline work; mitigation: a `top` placement that inserts before the first thread card.
- Offline reader draws its own control row and composer position. Impact: offline/online mismatch. Validate in Stage 3 with `offline_board_toolbar.cjs`; mitigation: data attributes on the reader section, like `data-tag-links`.
- Other profiles drift. Impact: ZenMemes, chouse, mitrapclub boards change. Mitigation: every default equals current behavior; Stage 1 tests assert an unconfigured profile is unchanged.

## Stage 1

**Estimate: 0.10**

- Goal: JetLAG's online board opens on All / Newest with no control row and no View query footer.
- Dependencies: approved Step 2.
- Expected changes:
  - `SiteProfileRegistry`: optional `boardDefaultView` (`liked`|`all`, default `liked`), `boardControls` (bool, default true; covers the Tags link), `listingQuery` (bool, default true), `composerPosition` (`top`|`bottom`, default `top`); accessors `boardDefaultView(): string`, `boardControls(): bool`, `listingQuery(): bool`, `composerPosition(): string`; validation next to `gettingStarted`. Set all four on `jetlag`.
  - `BoardPageController::board()`: a URL without a view uses the profile default (no Liked fallback when it's `all`); `listingQuery` is null when off; pass `boardControls`.
  - `board.php` and `board_list.php` skip the controls card/toolbar when off.
- Verification approach: `./v3 test --smoke BoardListTest SiteProfileRegistryTest PresentationProfileMatrixTest`, plus new cases: jetlag board has no `board-controls-nav` and no `listing-query-footer`, shows an unliked thread by default; zenmemes and chouse output unchanged.
- Estimate details: driver: four validated keys and two templates; uncertainty: low.
- Risks or open questions: other profiles drift (see Key Risks).
- Canonical components/API contracts touched: `SiteProfileRegistry` (extend, same pattern as `gettingStarted`), `BoardPageController`, `BoardListingQuery::context` (unchanged, just not called), `templates/pages/board.php`, `board_list.php`, `partials/board_toolbar.php` (unchanged; not rendered).

## Stage 2

**Estimate: 0.08**

- Goal: composer after the list, and a new thread appears at the top.
- Dependencies: Stage 1.
- Expected changes:
  - `board.php` and `board_list.php` render the composer card after the threads (and after pagination) when `composerPosition` is `bottom`, with `data-pending-thread-position="top"`.
  - `browser_signing.js`: the `top` position inserts the pending shell before the first thread card (`.thread-list` / `.thread-rows`), falling back to before the composer when the board is empty.
- Verification approach: `BrowserSigningNormalizationTest` plus a browser check (Playwright) on jetlag: post a thread, pending card is first in the list; the composer stays collapsed at the bottom; empty board still works.
- Estimate details: driver: pending-shell insertion; uncertainty: the shell's later swap for the real card must keep the same spot.
- Risks or open questions:
  - Impact: the new thread jumps or appears twice when the page refreshes.
  - Early warning / validation: the browser check after posting and after reload.
  - Mitigation: reuse the existing replace-shell path; only the insertion point changes.
- Canonical components/API contracts touched: `data-pending-thread-position` contract (extend with `top`), `partials/thread_compose_form.php` (reuse).

## Stage 3

**Estimate: 0.10**

- Goal: the offline board on JetLAG matches online.
- Dependencies: Stages 1–2.
- Expected changes:
  - `offline_reader.php`: `data-board-controls`, `data-default-view`, `data-composer-position` on the reader section, filled by `TemplateRenderer` from the profile.
  - `offline_reader.js`: `appendBoardControls` draws nothing when controls are off; the default view comes from the attribute; `mountComposer("thread")` appends after the list when `bottom`.
- Verification approach: `tests/browser/offline_board_toolbar.cjs` extended for both settings; `OfflineSnapshotPresentationTest`; manual offline check in the installed-app viewport.
- Estimate details: driver: reader drawing two layouts; uncertainty: the snapshot depends on the private-site offline work, so the check may run on a local public snapshot only (recorded if so).
- Risks or open questions: offline reader mismatch (see Key Risks).
- Canonical components/API contracts touched: `appendBoardControls`, `mountComposer`, reader data attributes (extend, same as `data-tag-links`).

## Stage 4

**Estimate: 0.05**

- Goal: docs and cross-theme check, ready for PR.
- Dependencies: Stages 1–3.
- Expected changes: `docs/concepts/site_profile.md` lists the four settings; Step 4 summary; ledger closeout.
- Verification approach: screenshots of the jetlag board in JetLAG, JetLAG Night and one other permitted theme (online and offline); `git diff --check`; final diff review for duplication and scope.
- Estimate details: driver: theme screenshots; uncertainty: low.
- Risks or open questions: none beyond Key Risks.
- Canonical components/API contracts touched: concept inventory.

## Concepts touched

Site profile (four optional settings), shared composer (pending placement), offline reader (profile-driven board).

## Study checkpoint

2026-12-03T21:40Z — Step 3 handoff. Scope v1. Projected total **0.35** (revised up from 0.30: the pending-thread placement and offline reader each need their own browser check). Stage work: 1 0.10, 2 0.08, 3 0.10, 4 0.05; non-additive. Single exposed Claude rater.

*— Claude Opus 5.5 · 2026-12-03 UTC*
