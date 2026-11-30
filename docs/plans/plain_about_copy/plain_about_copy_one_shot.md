Cycle: `v3/plain_about_copy`; Mode: one-shot; Record: this file · [plans index](../README.md) · predecessor [plain_default_site](../plain_default_site/plain_default_site_step4_implementation_summary.md)
Debug mode: enabled
Effort study: `railspike-effort` / `v3/plain_about_copy`; [cycle ledger](../effort_ledger/plain_about_copy.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.10**

Status: complete on `feature/plain_default_site` (PR #494); planning commit `d3d31be`; completion commit pending at writing.

## Original request

Ilya, 2026-11-30, after checking out `feature/plain_default_site` (PR #494) in a new clone:

> * the about page still has zenmemes content, let's fix that
> * the first and only post on a clean board should have more than "hello world", such as an accessible to most people prayer" (make a task)
> * if we are showing the local development page, we should make it easy to bootstrap the first root user(s) (we already do this via message import though, so maybe this should be a separate task also)
> * the local development page is not the best page for a new fresh install, let's move that to a separate task item

## Authorization

The request asks for adjustments to the checked-out PR branch. PR #494 is open and unmerged (checked 2026-11-30), so this follow-up reuses `feature/plain_default_site` under Follow-up Cycles Before Merge, with its own record.

- In scope: plain's About page carries no ZenMemes copy. File the other three points as backlog items.
- Excluded: building those three items.

## Outcome and work type

Application change.

`plain` currently inherits ZenMemes' About copy word for word: the "durable local internet" intro, the "extraordinary people: founders, creators…" community section, and the social-graph, participation and portability sections. Plain switches to the existing `short` About variant, as mitrapclub and jetlag use. It gets two neutral paragraphs: what the board is, and how to read, post and take the data. Fewer words, per the UI copy rule.

Three feedback items get filed: a richer seed post (the suggestion is a prayer most people can relate to), easy first-root bootstrap on the local development page, and a better first page for a fresh install.

## Reuse

- `about` presentation slot `short` and `ProfilePresentationContent` `shortAboutParagraphs` (trusted inline markup), as used by mitrapclub and jetlag. No template change.
- Feedback items follow `docs/specs/feedback_item_record_v1.md` and are checked with `./v3 feedback check`.

## Concepts touched

[Site profile](../../concepts/site_profile.md) and [presentation slots](../../concepts/presentation_slots.md), unchanged in substance (plain's slot choice only).

## Risks

- The short variant has no "Use with your agent" link, so `PresentationProfileMatrixTest`'s About expectation for plain changes. Agents stay reachable from the nav and Tools; the test is updated to say so.
- No other profile changes.

## Verification and completion

- Normal entry: `/about/` on a fresh `./v3 start` shows the short plain copy, with no "zen ?memes", "extraordinary people" or "durable local internet".
- Tests: `PlainSiteTest` (extended for these phrases), `PresentationProfileMatrixTest`, `ProfilePresentationContentTest` and `SiteProfileRegistryTest`, plus the smoke set. Not the full suite.
- `./v3 feedback check` passes with the three new items.
- Recovery: none needed. This is copy and a slot choice.

## Study checkpoint

2026-11-30T16:40Z; scope v1; R1; Claude, single exposed rater; intake written after reading the current About content. **0.10**. Not hours.

*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

## Development record (2026-11-30)

- **Changes:**
  - `SiteProfileRegistry`: plain's `about` slot is `short`.
  - `ProfilePresentationContent`: plain gets two `shortAboutParagraphs`, one on what the board is and how to post, one on Git, Backup, the API and llms.txt.
  - Plain still carries the long-form fields of the other profiles, but they're unused in the short variant.
- **Tests:**
  - `PlainSiteTest`: About shows the plain copy and none of "extraordinary people", "durable local internet" or "continuous social graph".
  - `ProfilePresentationContentTest`: plain counts as short, and social links follow the sites that have them.
  - `PresentationProfileMatrixTest`: the About agent link is now ZenMemes-only, since the short variant has none and agents stay reachable from the nav and Tools.
- **Backlog items** (`./v3 feedback index` refreshed `docs/feedback/README.md`):
  - PF-20261130-F08: a richer seed post, e.g. a widely accessible prayer.
  - PF-20261130-F09: bootstrap the first root user from the local page.
  - PF-20261130-F10: a better first page for a fresh install.
- **Verification:**
  - Smoke set plus `PlainSiteTest`, `PresentationProfileMatrixTest`, `ProfilePresentationContentTest` and `SiteProfileRegistryTest`: the first run had one failure (the short-variant expectation, since updated); after the update, `ProfilePresentationContentTest` and `PlainSiteTest` gave 5/5 and the rest of the run passed (525 run, 524 passed before the fix).
  - `./v3 feedback check`: 398 items, 0 problems.
  - The full suite was not run.
- **Limitations:** the About page wasn't viewed in a browser; `PlainSiteTest` renders it through the application.
- **Retrospective scope assessment:** 0.10. Maintainer judgment pending.

*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

2026-11-30 (before merge): main's triage took PF-20261130-F03 to F07 first, so this cycle's items were renumbered to F08 (seed post), F09 (first root user) and F10 (first page); references above updated.
