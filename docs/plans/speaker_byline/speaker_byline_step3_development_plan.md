> **Feature plan:** [Step 1](./speaker_byline_step1_solution_assessment.md) · [Step 2](./speaker_byline_step2_feature_description.md) · [Step 3](./speaker_byline_step3_development_plan.md) · [Step 4](./speaker_byline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/speaker_byline` ([ledger](../effort_ledger/speaker_byline.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.35** (Step 2: 0.35; Step 1: 0.30)
Status: approved 2026-12-30 ("approved step 3")
Feedback item: none found in `docs/feedback/items/`
Storage changes: none. One new text file in `resources/`. Any read-model table, column or index is a stop-and-ask.

# Step 3: Development Plan — Speaker byline

Approved Step 2 commit: `4f0f2e6`.

## Concepts touched

- Speaker line: new entry `docs/concepts/speaker_line.md` (Stage 5).
- [Post presentation](../../concepts/post_presentation.md): one line added on the second byline place (Stage 5).
- [Feature flags](../../concepts/feature_flags.md), [high traffic mode](../../concepts/high_traffic_mode.md): used unchanged.

## Completion Contract

- Normal entry: the usual composer; a post that opens with a speaker line.
- End-to-end outcome: on the thread page the card opens with the speaker line, and the byline is under the body, above the reaction row.
- Recovery: add a word to `resources/speaker_exceptions.txt`, or turn the flag off. No post changes.
- Deployment check: the bfeld post on zenmemes.com, on the iPhone SE (Stage 5).
- Release: merged, deployed, Stage 5 passed.

## Key Risks

- **High risk:** a moved byline next to a merged run makes a post read as the wrong person's. Validation: Stage 2 tests every order of speaker post and plain post by one author. Mitigation: a speaker post never joins a run and no post joins it.
- Saved thread pages in high traffic mode keep the old order after a flag change. Validation: Stage 4 reads how `HighTrafficSafety` withdraws on a feature change and tests it. Mitigation: if a flag change does not withdraw the saved pages, Stage 4 adds this flag to the existing withdrawal rule.
- The offline reader (`public/assets/offline_reader.js`) draws thread posts on the device with its own markup. It is outside the approved scope, so a post read offline keeps the usual order. See Enhancement Requests.

## Stage 1

**Estimate: 0.08**

- Goal: decide, from a post body alone, whether it has a speaker line.
- Dependencies: none.
- Expected changes: new `Support/SpeakerLine` with `speakerOf(string $body): ?string`. It returns the word when the first line is one word and a colon alone, the next line is blank, and the word is not an exception. New `resources/speaker_exceptions.txt`: one word per line, `#` comments, English and Russian sections from Step 1. Words compare in lower case with punctuation removed.
- Verification approach: unit tests: "bfeld:"; every list word in both languages and in mixed case; "TL;DR:"; `theme: gloss`; a link; "Brad Feld:"; no blank line; an empty body; a body that is only "bfeld:"; CRLF line ends; Cyrillic case.
- Estimate details: driver: Unicode case and punctuation rules; uncertainty: low.
- Risks or open questions:
  - Impact: lower-casing Cyrillic fails without the multibyte functions.
  - Early warning / validation: the Cyrillic tests.
  - Mitigation: use the same multibyte calls as `Support/ThreadTitle`.
- Canonical components/API contracts touched: `Support/` directive classes (pattern only; a new sibling, because they need a value on the line); `resources/` text lists (pattern).

## Stage 2

**Estimate: 0.10**

- Goal: a reply with a speaker line shows its byline under the body, and stands alone.
- Dependencies: Stage 1.
- Expected changes: flag `FORUM_SPEAKER_BYLINE_ENABLED` in `FeatureFlagRegistry`, on by default, listed in Tools → Feature Flags. `thread.php`: a post with a speaker line is never a continuation, and the next post is never a continuation of it. `post_card.php`: for such a post the existing `$metaLine` prints in its after-body place. No new markup or class.
- Verification approach: page tests: speaker reply alone; plain then speaker, and speaker then plain, by one author inside 15 minutes; flag off; a retracted speaker post (no byline, as now); a pledge row. Smoke set.
- Estimate details: driver: the run grouping in `thread.php`; uncertainty: medium.
- Risks or open questions:
  - Impact: the hover time and reply count depend on the continuation flags.
  - Early warning / validation: the existing continuation tests still pass.
  - Mitigation: change only the flag computation, in one place.
- Canonical components/API contracts touched: `templates/pages/thread.php` (`$isThreadPostContinuation`, `$replyContinuationFlags`), `templates/partials/post_card.php` (`$metaLine`), `FeatureFlagRegistry`.

## Stage 3

**Estimate: 0.07**

- Goal: a thread's first post follows the same rule.
- Dependencies: Stage 2.
- Expected changes: `thread_root_card.php`: the byline line, with its labels, state label and agent label, prints under the body when the root has a speaker line. `thread.php`: no run starts at such a root (`$rootMetaVisible` stays true).
- Verification approach: page tests: speaker root alone; speaker root then a quick reply by the same author; a root with labels and the Pending chip; an event root; flag off.
- Estimate details: driver: the root card has more parts around the byline than a reply; uncertainty: medium.
- Risks or open questions:
  - Impact: the root card's title, photo or event block sits between the byline and the body in some layouts.
  - Early warning / validation: read the card top to bottom before changing it.
  - Mitigation: move the one line only; if a layout needs more, stop and report.
- Canonical components/API contracts touched: `templates/partials/thread_root_card.php`, `templates/pages/thread.php`.

## Stage 4

**Estimate: 0.05**

- Goal: the result looks right in every theme and on saved pages.
- Dependencies: Stage 3.
- Expected changes: none expected in themes, because the after-body byline already exists for merged runs. A spacing fix only if a theme shows a fault. Confirm that a change to this flag withdraws saved thread pages; add the flag to the existing rule if it does not.
- Verification approach: a browser check at 375 px width and at desktop width, in each theme, for a speaker root and a speaker reply. A high traffic test: flag change, then the saved thread page.
- Estimate details: driver: the number of themes; uncertainty: low.
- Risks or open questions:
  - Impact: a theme styles the first child of a card and the byline is no longer first.
  - Early warning / validation: the per-theme check.
  - Mitigation: fix in the shared stylesheet, not per theme, where possible.
- Canonical components/API contracts touched: theme stylesheets (checked), `Host/HighTrafficSafety` (read; extended only if needed), `public/assets/browser_signing.js` (checked: a new reply copies the server's byline place).

## Stage 5

**Estimate: 0.05**

- Goal: record the concept and prove the result where Ilya reads.
- Dependencies: Stage 4; merge and deploy.
- Expected changes: `docs/concepts/speaker_line.md`; one line in `post_presentation.md`; the Step 4 summary. No user-facing text is added anywhere.
- Verification approach: after deploy, open the bfeld post on zenmemes.com on the iPhone SE, in Firefox and in the home-screen app, online. Record what shows. A desktop check does not count for this stage.
- Estimate details: driver: waits on deploy; uncertainty: low.
- Risks or open questions:
  - Impact: the home-screen app shows its kept copy first.
  - Early warning / validation: the copy refreshes within 5 minutes or on the new-version notice.
  - Mitigation: check again after the refresh before reporting a fault.
- Canonical components/API contracts touched: `docs/concepts/`.

## Effort snapshot

`v3/speaker_byline` · Step 3 handoff · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.35** (Step 2: 0.35, reaffirmed) · scope v1 unchanged · stage work 0.08, 0.10, 0.07, 0.05, 0.05 (annotations, not summed into the cycle value) · reference R1 · measured time unknown.

## Enhancement Requests

- Found while planning, not requested: the offline reader draws thread posts on the device, so it needs its own copy of the rule and the word list. Disposition: not in this cycle. It belongs with Step 1 Option C (lists and offline) as a later cycle, if wanted.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
