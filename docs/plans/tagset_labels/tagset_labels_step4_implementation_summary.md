> **Feature plan:** [Step 1](./tagset_labels_step1_solution_assessment.md) · [Step 2](./tagset_labels_step2_feature_description.md) · [Step 3](./tagset_labels_step3_development_plan.md) · [Step 4](./tagset_labels_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/tagset_labels`; [cycle ledger](../effort_ledger/tagset_labels.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.40**

Storage changes: none.

## Step 4 entry

- Planning gate: approved Step 1 `4bf214c`, Step 2 `66cbd62`, Step 3 `77866de` on `feat/tagset-labels`, each checked for content.
- Entry projection: 0.40, Step 3 value reaffirmed before implementation. Single exposed Claude rater.
- Feedback items: none match (searched `docs/feedback/items/` for tagset, unlock, unclaim, button word).

## Stage 1 - Tagsets v2 parsing, labels, warnings

**Original estimate: 0.12**

**Retrospective: 0.10**

- Changes:
  - `Tagsets.php`: `Schema:` accepts `tagsets-v1` and `tagsets-v2`; no line means v1.
  - `Labels: tag=word, ...` is valid only under v2. Each tag must be one the block unlocks; the word is 1 to 40 characters, no comma or `=`, kept as written.
  - In v2 an unknown key is skipped and reported by the new `Tagsets::warnings()`. `check()` keeps its signature (errors only); both share one walker, `inspect()`.
  - `parse()` stores each block's `labels`; new `labelFor()`.
- Verification:
  - `./v3 test --smoke TagsetsTest`: 518 of 518. New: `testV2LabelsNameTheButtonWord`, `testLabelMistakesAreErrors`, `testV2SkipsUnknownKeysWithAWarning`. `testCheckNamesTheLineOfEachProblem` now uses `tagsets-v9` for its bad schema line, since v2 is valid.
  - High-risk early check: `main`'s `Tagsets::check()` on a v2 text reports `unsupported schema "tagsets-v2"` and `unknown key "Labels"`. So an older install falls back to its shipped rules and names the cause on Tag Unlocks, as planned.
- Notes:
  - `parse()` stays lenient and reads labels in any text; `check()` is the gate for saved site records, and the shipped file is checked by `testCheckAcceptsTheShippedFileAndEmptyText`.
- Estimate details: original scope as in Step 3; no revisions; retrospective a little under, since the shared walker made the warning path small.

*— Claude · 2026-12-09 UTC*

## Stage 2 - Buttons use labels

**Original estimate: 0.12**

**Retrospective: 0.10**

- Changes:
  - `PostStateView::buttonLabel(string $tag, Tagsets $tagsets)` returns the label or the tag. The verb map, the state argument and `appliedLabel()` are gone.
  - `post_unlocked_tags.php`: every unlocked button (state or not) shows its label, keeps it as `data-applied-label`, and carries the tag as `data-applied-message`, which the script already uses for confirmations.
  - `thread_reactions.js`: no longer rewrites the `open` button; `stateMarkMessage(tag, approved)` shows the tag plus a period, and claimed keeps its extra sentence.
  - `resources/tagsets.txt`: `Schema: tagsets-v2`, `Labels: claimed=claim, resolved=resolve, closed=close`, and a note on `Labels:` with an example.
- Verification:
  - `./v3 test --smoke TagUnlocksTest TagsetsTest EditableTagsetsTest ReactionSendOrderTest`: 536 of 538 on the first run; the two failures were `ReactionSendOrderTest` expecting "Resolved." and "Closed. …", the old confirmation words. Updated its fixture and expectations to the approved behaviour; rerun 523 of 523 (with `TagUnlocksTest`).
  - `node tests/browser/tag_unlocks.mjs`: ok. It now checks that the open button reads "open" on a resolved reply and a claimed one.
  - `node tests/browser/editable_tagsets.mjs`: ok.
- Notes:
  - Visible change on zenmemes.com, as approved: the button that clears a state reads "open" instead of "unclaim" or "reopen".
  - Still tied to tag names in code, by design: folding (`resolved`, `closed`), "claimed by NAME", and `open` meaning no state.
- Estimate details: original scope as in Step 3; no revisions.

*— Claude · 2026-12-09 UTC*

## Stage 3 - Tag Unlocks shows labels and warnings

**Original estimate: 0.10**

**Retrospective: 0.08**

- Changes:
  - `ToolsPageController::previewTagsetsApi` adds `warnings` to its reply; `rules` already carries each block's `labels` from `Tagsets::all()`.
  - `tag_unlocks_edit.js` lists warnings under the preview (they don't block Save) and shows each labelled tag as `claimed → claim`.
  - `templates/pages/tag_unlocks.php` shows the same on the "What unlocks what" list. `tools.css`: `.tag-unlocks-label` in the soft ink colour, and the warnings list spaced like the errors list.
- Verification:
  - `./v3 test --smoke EditableTagsetsTest`: 511 of 511. New checks: a labelled preview with a v2 unknown-key warning, and a label for a tag the block doesn't unlock.
  - `node tests/browser/editable_tagsets.mjs`: ok. It now saves `Labels: attend=going`, sees "attend → going" in the preview and the rules list, sees "going" on a thread button before and after a tap, and sees a bad label keep Save off.
  - Screenshots of Tag Unlocks with the shipped labels in light (phone) and midnight (desktop): the chips wrap and stay inside the column. The browser test's own fit check passed for light, dark, gloss, word97, midnight and bubblegum at phone and desktop widths.
- Notes: none.
- Estimate details: original scope as in Step 3; no revisions.

*— Claude · 2026-12-09 UTC*

## Stage 4 - Docs and final checks

**Original estimate: 0.05**

**Retrospective: 0.08**

- Changes:
  - `docs/specs/tagsets_change_record_v1.md`: new "Tagsets Text Versions" section (v1, v2 with `Labels:` and warnings; the record stays V1; how a v1-only install reacts).
  - `docs/concepts/tagset.md` and `site_tagsets_record.md`: labels, warnings, "open" wording, sources.
  - `tests/TagUnlocksTest.php` (`testToolsPageListsTagsetsAndMarkedPosts`): expects labelled chips. Stage 3 missed this because only `EditableTagsetsTest` ran then.
- Verification:
  - `git diff --check origin/main...HEAD`: clean.
  - `./v3 test --smoke TagsetsTest TagUnlocksTest EditableTagsetsTest ReactionSendOrderTest`: 538 of 538.
  - `node tests/browser/editable_tagsets.mjs`: ok.
  - `node tests/browser/tag_unlocks.mjs`: **flaky, pre-existing**. Fails about half the time on this branch and on `main` (`origin/main` worktree: 1 pass in 3). See below. Fixed in Stage 5.
  - Grep for #issue button words in `src`, `templates`, `public/assets`: none left (remaining hits are other features).
  - Full suite not run.
- Notes:
  - **Pre-existing bug found:** `PostResolution::derive` orders marks by Action-At, then Created-At, then record ID. Taps from the thread page carry no Action-At, and Created-At has whole seconds. Two marks on one post in the same second (the test's open then claim) tie, and the random record ID decides. A real member tapping quickly can get the wrong state. Separately, a millisecond Action-At (`…:07.500Z`) sorts before a whole-second one (`…:07Z`) as a string.
  - The fix touches how taps are stamped and compared, outside the approved Step 3. Held for the maintainer's decision; the PR is not opened yet.
- Estimate details: original scope as in Step 3; over by the investigation of the flaky test.

## Closeout (provisional)

- Superseded by the final closeout below, after Stage 5.
- Approved scope complete: Stages 1 to 4 committed. Contract: labels from the tagsets text, editor preview with labels and warnings, v1 records still load (tested), #issue words only in `resources/tagsets.txt`. Deployment check pending merge.
- Retrospective scope assessment so far: **0.40**, held. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-09 UTC*

## Stage 5 - Same-second tap order

**Original estimate: 0.12** (added 2026-12-09, approved by Ilya; plan commit `086d6a8`)

**Retrospective: 0.12**

- Changes:
  - `thread_reactions.js` `signedReactionFields`: a post reaction signs `Action-At` with milliseconds, from the same clock reading as `Created-At`.
  - `LocalWriteService::signedReactionInput`: accepts that `Action-At` only within `Created-At`'s second and rebuilds the expected bytes with it. Records without it are accepted as before.
  - `PostResolution::derive`: compares times as instants (`…:07Z` as `…:07.000Z`); record ID only breaks exact ties.
  - `docs/specs/reaction_record_v1.md`: says so.
  - `tests/browser/tag_unlocks.mjs`: new `clickClear()` scrolls a folded summary to mid-screen before clicking.
- Verification:
  - New `PostResolutionTest` (2 cases; the whole-second against millisecond case fails on the old comparison) and `WriteApiSmokeTest::testSignedPostMarkKeepsItsMillisecondWithinCreatedAtSecond` (same second accepted, a minute earlier refused).
  - `./v3 test --smoke WriteApiSmokeTest BrowserSigningNormalizationTest PostResolutionTest TagUnlocksTest TagsetsTest EditableTagsetsTest ReactionSendOrderTest`: 862 of 862.
  - `node tests/browser/tag_unlocks.mjs`: 10 of 10 passes (it failed 3 of 8 with only the ordering fix in place). A kept run's records show claim and open in one second stamped `.040Z` and `.656Z`.
  - `node tests/browser/editable_tagsets.mjs`: ok.
  - Full suite not run.
- Notes:
  - The flaky test had two pre-existing causes. One was the product bug fixed here. The other was test-only: after a reply folds, its summary can sit under the sticky site header, whose New post button takes the click. `main` hits both.
  - A page still running an older cached script signs without `Action-At`; the existing per-page `waitForNewSecond` guard still applies to it.
- Estimate details: as planned; the second cause added test work but stayed within the estimate.

*— Claude · 2026-12-09 UTC*

## Closeout

- Stages 1 to 5 committed. Contract: labels come from the tagsets text; Tag Unlocks previews labels and warnings; v1 records still load; #issue words live only in `resources/tagsets.txt`; state taps keep their order within a second. Deployment check pending merge and deploy.
- Retrospective scope assessment: **0.50** (0.40 projected, plus Stage 5's approved scope). Maintainer comfortable-fit judgment: pending.
- Full suite not run.

*— Claude · 2026-12-09 UTC*
