> **Feature plan:** [Step 1](./tagset_labels_step1_solution_assessment.md) · [Step 2](./tagset_labels_step2_feature_description.md) · [Step 3](./tagset_labels_step3_development_plan.md) · [Step 4](./tagset_labels_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/tagset_labels`; [cycle ledger](../effort_ledger/tagset_labels.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.40**

Approved Step 1 (Option A) commit: `4bf214c`. Base: `main` at `17da672`, which includes PR #609.

## Problem

The words on unlocked-tag buttons for #issue live in `PostStateView.php` and again in `thread_reactions.js`. Operators can't change them, and a custom tagset can't give its buttons their own words.

## User stories

- As an operator, I want to name each unlocked tag's button in the tagsets text so that my site's buttons say what I mean.
- As an operator, I want the preview to show the labels and flag mistakes so that I don't save a broken rule.
- As a member, I want the same button words before and after a tap so that the page doesn't change under me.
- As a maintainer, I want no #issue words left in code so that one file holds the wording.

## Core requirements

- `tagsets.txt` gains `Schema: tagsets-v2` and an optional `Labels:` line per block: `tag=word` pairs, comma-separated, stored tag first.
- A v2 install accepts v1 and v2 text. In v2, `Tagsets::check()` reports an unknown key as a warning, not an error, and skips it. A malformed `Labels:` pair, or a label for a tag the block doesn't unlock, is an error.
- A button shows its label when one exists, else the tag as written. A tag has one label in every state, `open` included.
- The confirmation after a tap is the tag as written plus a period ("resolved.", "open."). The claim message keeps its extra sentence.
- The shipped file becomes v2 with `Labels: claimed=claim, resolved=resolve, closed=close`. The word for `open` is the open question below.

## Delivery scope

Work type: application change.

Storage changes: none. Labels live in the tagsets text, which the shipped file and the signed site record already carry.

Out of scope: "claimed by NAME", Tag Unlocks headings, and the folding and claim rules tied to tag names.

## Completion boundary

- Entry: an operator opens Tools → Tag Unlocks, edits the text, previews and saves.
- Outcome: thread buttons show the new words at once, and a tap keeps them.
- Recovery: a bad `Labels:` line shows its error in the preview and Save stays off. A saved site record that later fails falls back to the shipped rules, as today.
- Release: merged and deployed to zenmemes.com, with the #issue buttons reading from the shipped file.

## Risks

- **An older clone imports a v2 site record.** Impact: it rejects the record and falls back to its shipped rules. Validate early with a v1-era checkout reading a v2 record. Mitigation: the Tag Unlocks error names the schema; document it in the spec.
- **The script drifts from the server.** Impact: words change after a tap. Validate early with `tests/browser/tag_unlocks.mjs`. Mitigation: the script reads words from the button, never from its own copy.
- **Warnings hide typos.** Impact: `Unlcoks:` saves silently. Mitigation: the preview lists warnings beside errors, and a block with no `Unlocks:` is still an error.

## Shared component inventory

- `src/ForumRewrite/Support/Tagsets.php`: extend `check()` and `parse()`; add a label lookup. No new parser.
- `src/ForumRewrite/Support/PostStateView.php`: drop the verb map; button text comes from the tagset.
- `templates/partials/post_unlocked_tags.php`: reuse; pass the label.
- `public/assets/thread_reactions.js`: stop rewriting the `open` button and reading fixed words.
- Tag Unlocks: `ToolsPageController::previewTagsetsApi`, `templates/pages/tag_unlocks.php`, `public/assets/tag_unlocks_edit.js` gain warnings and label display. Save, reset and signing stay as they are.
- `LocalWriteService` save paths: reuse; they already call `check()`.
- `resources/tagsets.txt`, `docs/specs/tagsets_change_record_v1.md`: update the format text.

## User flow

1. The operator opens Tools → Tag Unlocks and edits the text.
2. They add `Labels: attend=going` to the #event block.
3. They tap Preview and see the rule with its label, plus any warnings.
4. They save; the signed record is written as today.
5. A member opens an #event thread and sees "going"; tapping it keeps "going" and shows "attend.".

## Success criteria

- No #issue button word remains in PHP or JS.
- The #issue buttons on zenmemes.com read from `resources/tagsets.txt`.
- A v1 site record still loads on a v2 install.
- Preview shows labels, warnings and errors; a label for a tag not unlocked blocks Save.
- `TagUnlocksTest`, `TagsetsTest`, `EditableTagsetsTest` and both tagset browser tests pass.

## Open question

Which word for `open`? It shows on claimed, resolved and closed posts alike. Candidates: "open" (no label needed), "reopen", "release", "clear". Claude suggests "open": it is the tag, so the #issue block needs no label for it.

## Approval

Approved Step 2, 2026-12-09 (Ilya). The open question was taken at Claude's suggestion: `open` shows as "open", with no label.

## Concepts touched

- [Tagset](../../concepts/tagset.md): changed (labels, v2, warnings).
- [Site tagsets record](../../concepts/site_tagsets_record.md): changed (body may be v2).

## Study checkpoint

`v3/tagset_labels`, Step 2 handoff, 2026-12-09 UTC, Claude rater, projected total **0.40**, reaffirmed. Scope v1 from `17da672`; reference R1. Single exposed rater.

*— Claude · 2026-12-09 UTC*
