> **Feature plan:** [Step 1](./speaker_byline_step1_solution_assessment.md) · [Step 2](./speaker_byline_step2_feature_description.md) · [Step 3](./speaker_byline_step3_development_plan.md) · [Step 4](./speaker_byline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/speaker_byline` ([ledger](../effort_ledger/speaker_byline.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.35** (Step 4 entry, reaffirmed from Step 3)
**Cycle retrospective: 0.30** (not a projection; maintainer judgment pending)
Status: built, awaiting merge; Stage 5's phone check is pending
Feedback item: none found in `docs/feedback/items/`
Storage changes: none.

# Step 4: Implementation Summary — Speaker byline

Approved Step 3 commit: `8cfe321`. Branch: `feature/speaker-byline`.

## Stage 1 - The rule and the exception list

**Original estimate: 0.08**
**Retrospective: 0.06**

- Changes:
  - New `src/ForumRewrite/Support/SpeakerLine.php`: `speakerOf(string $body): ?string`, `has()`, `normalize()`, `exceptions()`.
  - New `resources/speaker_exceptions.txt`: 142 words in English and Russian sections, with `#` comments.
  - New `tests/SpeakerLineTest.php`.
- Verification:
  - `./v3 test SpeakerLineTest`: 4 run, 4 passed.
  - Covered: "bfeld:", CRLF, spaces, Cyrillic names, every list word in lower, upper and title case, "TL;DR", `theme: gloss`, a link, two words, no blank line, body that is only the line, a missing list file.
- Notes:
  - A word with a colon inside it ("hn:dang:") is not a speaker. The word and one colon must be alone on the line.
  - A word longer than 40 characters is not a speaker.
  - Reuse: file reading follows `View/RapExpansions::starters`; the class sits beside the directive classes in `Support/`.
- Estimate details: original scope unchanged; no revision.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Stage 2 - Replies: byline under the body, and no merged run

**Original estimate: 0.10**
**Retrospective: 0.09**

- Changes:
  - `FeatureFlagRegistry`: new flag `FORUM_SPEAKER_BYLINE_ENABLED`, on by default, site-changeable, group Rendering.
  - `ThreadAndPostPageController`: passes `speakerBylineEnabled` to `thread.php`.
  - `templates/pages/thread.php`: a post with a speaker line is not a continuation, and the next post is not a continuation of it. One change, in the flag computation.
  - `templates/partials/post_card.php`: the existing `$metaLine` prints in its after-body place for such a post. No new markup or class.
  - New `tests/SpeakerBylinePageTest.php`; `FeatureFlagEvaluatorTest` lists the new flag.
- Verification:
  - `./v3 test --smoke SpeakerBylinePageTest SpeakerLineTest LocalAppSmokeTest::testThreadMergesSameAuthorQuickRepliesIntoContinuations FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest`: 550 run, 549 passed. The one failure was `testRegistryListsCurrentPublicFlags`, which lists every flag by name; fixed by adding the new flag, then 34 of 34 passed on rerun of the flag tests.
  - Covered: speaker reply; "Update:" and `theme: gloss` replies; flag off; plain-speaker-plain-plain by one author inside 15 minutes with collapsing on; the same with the speaker flag off.
  - Full suite not run.
- Notes:
  - The single post page (`/posts/<id>`, `post.php`) uses the same card but is not passed the flag. It keeps the usual order. This matches the approved scope (thread page). See Notes for review.
  - Retracted posts and pledge rows are unchanged: a retracted post has no byline, and a pledge row already stands alone.
- Estimate details: original scope unchanged; no revision.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Stage 3 - A thread's first post

**Original estimate: 0.07**
**Retrospective: 0.02**

- Changes:
  - No template change. `thread_root_card.php` already prints the first post's byline under the body, for every thread. The plan assumed it was above.
  - The Stage 2 change in `thread.php` already covers the first post: the run check compares each reply with the post before it, and the first post is the first "post before". So a speaker root keeps its own byline and no reply joins it.
  - Tests added to `SpeakerBylinePageTest`: speaker root then a quick reply; a label-word root then a quick reply; a speaker root with the flag off.
- Verification:
  - `./v3 test SpeakerBylinePageTest`: 5 run, 5 passed.
- Notes:
  - Not tested apart: a root with labels and the Pending chip, and an event root. The byline line for a root did not move, so these are as before.
- Estimate details: new understanding, scope unchanged. The stage was smaller than planned because the root card needed no change.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Stage 4 - Themes and saved pages

**Original estimate: 0.05**
**Retrospective: 0.05**

- Changes:
  - New `tests/browser/speaker_byline.mjs`. No stylesheet change was needed.
- Verification:
  - `node tests/browser/speaker_byline.mjs`: 21 themes, each at 375 px and 1280 px, passed. For the speaker reply it checks that the byline is visible, under the body, above the buttons, inside the card, lined up with the body, and 0 to 40 px from it. For the "Update:" reply it checks that the byline is above the body.
  - Screenshots of Gloss, Word97, Bubblegum and Midnight at 375 px were looked at. The card opens with "bfeld:" and ends with the byline.
  - Saved pages, by reading: `Host/HighTrafficSafety::beforeWrite` withdraws high traffic mode on any write under `feature-flags`, and `HighTrafficTest` (line 352) and `HighTrafficAutomationTest` already test that. So a change to this flag cannot leave an old saved thread page. No code change.
  - `browser_signing.js`, by reading: after a reply it copies the byline from the server's page at the server's position (`insertBefore` at the same child index). Not run in the browser check.
- Notes:
  - Not checked: a change to `resources/speaker_exceptions.txt` while high traffic mode is on. The list changes only with a deploy, and saved pages refresh by age. A saved page can show the old order until then.
  - Firefox was not run. The check uses Chrome.
- Estimate details: original scope unchanged; no revision.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Stage 5 - Concept entry and the check on the phone

**Original estimate: 0.05**
**Retrospective: pending** (the phone check has not happened)

- Changes:
  - New `docs/concepts/speaker_line.md`; one line added to `docs/concepts/post_presentation.md`.
  - No user-facing text was added to any page. The one new string is the flag's label and description in Tools → Feature Flags.
- Verification:
  - Concept paths checked: every linked source file exists.
  - **Pending:** the bfeld post on zenmemes.com on the iPhone SE, in Firefox and in the home-screen app, after merge and deploy. Only Ilya can do this. A desktop check does not count.
- Notes:
  - The home-screen app shows its kept copy first; check again after it refreshes.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Completion Contract

- Normal entry: passed (page tests post through records; the composer was not driven in a browser).
- End-to-end outcome: passed locally, in tests and in the browser check.
- Recovery: passed (flag off; a list word).
- Deployment check: pending (Stage 5).
- Release: pending merge, deploy and Stage 5.

## Final verification

- `./v3 test --smoke SpeakerLineTest SpeakerBylinePageTest FeatureFlagEvaluatorTest`: 543 run, 543 passed (smoke set plus these). `ThreadPortPageTest ThreadActivityTest PledgeCampaignTest ThreadRootCardRepeatedTitleTest`, which draw the same cards: 45 run, 45 passed. The full suite was not run.
- Final diff reviewed: 2 new source files, 3 changed source files, 3 new test files, 1 changed test, 2 concept files. No stylesheet, no script, no read-model change.
- Stage commits after the rebase on main: `435c664`, `036b7e5`, `474f5bc`, `cc28932`, `ce58c76`.

## Notes for review

- The post's own page (`/posts/<id>`) uses the same card and keeps the usual order, because the approved scope is the thread page. Passing the flag there is a one-line change if wanted.
- Same-author collapsing is off by default (`FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED`). The run rule only matters where it is on.
- The offline reader keeps the usual order (Step 3, Enhancement Requests).

## Effort snapshot

`v3/speaker_byline` · Step 4 entry · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.35** reaffirmed · scope v1 from `8cfe321` · reference R1.

`v3/speaker_byline` · Step 4 closeout, retrospective · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.30** for the delivered scope · smaller than projected because the first post's card needed no change and no theme needed a fix · Stage 5 phone check pending · maintainer comfortable-fit judgment pending · measured time unknown.

## Enhancement Requests

- Offline reader and list pages: not in this cycle (carried from Step 3).

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
