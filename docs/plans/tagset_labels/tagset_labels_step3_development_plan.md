> **Feature plan:** [Step 1](./tagset_labels_step1_solution_assessment.md) · [Step 2](./tagset_labels_step2_feature_description.md) · [Step 3](./tagset_labels_step3_development_plan.md) · [Step 4](./tagset_labels_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/tagset_labels`; [cycle ledger](../effort_ledger/tagset_labels.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.40**

Approved Step 2 commit: `66cbd62`. Branch: `feat/tagset-labels`.

## Completion Contract

- Entry: an operator opens Tools → Tag Unlocks, adds a `Labels:` line, previews and saves. A member opens a thread tagged with that block's parent.
- Outcome: the buttons show their labels before and after a tap. The confirmation shows the tag as written. The #issue buttons read claim, resolve, close and open from `resources/tagsets.txt`.
- Recovery: a bad `Labels:` line is an error in the preview and Save stays off. Unknown keys in a v2 text are warnings. A v1 site record still loads.
- Deployment: after merge and deploy, `/tools/tag-unlocks` on zenmemes.com lists the #issue labels, and an #issue thread shows the new words.
- Release: PR merged and deployed by Ilya. Claude may deploy if asked.

## Key Risks

- **High risk:** a v2 site record on an older clone. Impact: that clone falls back to its shipped rules. Early validation: run the `main` version of `Tagsets::check()` on a v2 text in Stage 1. Mitigation: the error names the schema; the spec says so.
- The script and server disagree on words. Impact: a button changes after a tap. Early validation: the browser test in Stage 2. Mitigation: the script reads words from the button only.
- Warnings hide a typo. Impact: `Unlcoks:` saves without effect. Mitigation: warnings show in the preview; a block without `Unlocks:` stays an error.

## Stage 1

**Estimate: 0.12**

- Goal: `Tagsets` reads v2 text with `Labels:` and reports warnings.
- Dependencies: none.
- Expected changes:
  - `Schema:` accepts `tagsets-v1` and `tagsets-v2`; no schema line means v1.
  - `Labels:` is valid only under v2. Each pair is `tag=word`. The tag must be in that block's `Unlocks:`. The word is 1 to 40 characters, with no comma, `=` or line break, kept as written.
  - In v2, an unknown key is skipped and reported by a new `Tagsets::warnings(string $text): list<string>`. In v1 it stays an error. `check()` keeps its signature and returns errors only.
  - `parse()` stores each block's labels. New `Tagsets::labelFor(string $tag): ?string`.
- Verification approach: new `TagsetsTest` cases for v2 parsing, each label error, warnings, and a v1 site record still loading. Run `main`'s `check()` on a v2 text to confirm the fallback error.
- Estimate details: driver: `check()` and `parse()` are separate walkers that both need the rule; uncertainty: low.
- Risks or open questions: see the high risk above.
- Canonical components/API contracts touched: `src/ForumRewrite/Support/Tagsets.php` (extended, no new parser).

## Stage 2

**Estimate: 0.12**

- Goal: buttons show labels, and no #issue words remain in code.
- Dependencies: Stage 1.
- Expected changes:
  - `PostStateView::buttonLabel(string $tag, Tagsets $tagsets): string` returns the label or the tag. The verb map and the state argument go.
  - `appliedLabel()` is removed. The partial sets the applied label to the button word, and the applied message to the tag.
  - `thread_reactions.js` stops rewriting the `open` button. `stateMarkMessage` shows the tag plus a period. Claimed keeps its extra sentence.
  - `resources/tagsets.txt` becomes v2 with `Labels: claimed=claim, resolved=resolve, closed=close`. Its notes explain `Labels:`.
- Verification approach: update `TagUnlocksTest` and `tests/browser/tag_unlocks.mjs`. Check that an open button reads "open" on claimed and resolved posts, and that words hold after a tap and a reload.
- Estimate details: driver: the script's state code; uncertainty: low.
- Risks or open questions: the visible change on zenmemes.com is "open" in place of "unclaim" and "reopen", as approved.
- Canonical components/API contracts touched: `PostStateView.php`, `templates/partials/post_unlocked_tags.php`, `public/assets/thread_reactions.js`, `resources/tagsets.txt`.

## Stage 3

**Estimate: 0.10**

- Goal: the Tag Unlocks page shows labels and warnings.
- Dependencies: Stage 1.
- Expected changes:
  - `previewTagsetsApi` adds `warnings` and each rule's labels to its reply.
  - `tag_unlocks_edit.js` lists warnings beside the rules. Warnings don't block Save; errors still do.
  - The rules list on the page and in the preview shows `claimed → claim` where a label exists.
- Verification approach: `EditableTagsetsTest` for the preview reply. Extend `tests/browser/editable_tagsets.mjs`: save a label, see it on a thread, and see a bad label block Save.
- Estimate details: driver: the browser test fixture; uncertainty: low.
- Risks or open questions: none beyond Key Risks.
- Canonical components/API contracts touched: `ToolsPageController::previewTagsetsApi`, `templates/pages/tag_unlocks.php`, `public/assets/tag_unlocks_edit.js`.

## Stage 4

**Estimate: 0.05**

- Goal: the docs match, and the work is reviewed and opened as a PR.
- Dependencies: Stages 1 to 3.
- Expected changes: `docs/specs/tagsets_change_record_v1.md` says the body may be v2 and how older installs react. Update `docs/concepts/tagset.md` and `site_tagsets_record.md`. Write the Step 4 summary.
- Verification approach: smoke set plus `TagsetsTest`, `TagUnlocksTest`, `EditableTagsetsTest`; both browser tests; grep for leftover #issue words in PHP and JS. Review the whole diff. Full suite not run.
- Estimate details: driver: final diff review; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: the spec and concept docs.

## Approval

Approved Step 3, 2026-12-09 (Ilya).

## Stage 5

**Estimate: 0.12**

Added 2026-12-09 after Stage 4 found a pre-existing bug behind the flaky `tests/browser/tag_unlocks.mjs`. Approved by Ilya the same day ("please go ahead").

Storage changes: none. Reaction records already carry an optional `Action-At`, and the read model already reads it.

- Goal: the later of two state taps on a post always wins, even within one second.
- Dependencies: Stage 2.
- Expected changes:
  - `thread_reactions.js` `signedReactionFields`: a post reaction signs an `Action-At` with milliseconds, from the same clock reading as `Created-At`.
  - `LocalWriteService::signedReactionInput`: accepts that `Action-At` when it falls in the same second as `Created-At`; any other value is refused. Records without it are accepted as today.
  - `PostResolution::derive`: compares times as instants, so `…:07Z` counts as `…:07.000Z`. The record ID still breaks exact ties.
- Verification approach: unit cases for `PostResolution` (millisecond against whole-second, same-second order) and for a signed tap with a good and a bad `Action-At`. Run `tag_unlocks.mjs` repeatedly on the branch.
- Estimate details: driver: the signed-record check is shared by likes and state taps; uncertainty: low.
- Risks or open questions:
  - Impact: a tap signed by an older cached script has no `Action-At` and still ties within a second. Mitigation: the existing per-page `waitForNewSecond` guard stays.
  - Impact: a signer could backdate a mark through `Action-At`. Mitigation: it must share `Created-At`'s second.
- Canonical components/API contracts touched: `public/assets/thread_reactions.js`, `src/ForumRewrite/Write/LocalWriteService.php`, `src/ForumRewrite/ReadModel/PostResolution.php`, `src/ForumRewrite/Canonical/ReactionRecordParser.php` (reused `build()` with its `actionAt` argument).

*— Claude · 2026-12-09 UTC*

## Concepts touched

- [Tagset](../../concepts/tagset.md): changed (Stage 4).
- [Site tagsets record](../../concepts/site_tagsets_record.md): changed (Stage 4).

## Study checkpoint

`v3/tagset_labels`, Step 3 handoff, 2026-12-09 UTC, Claude rater. Projected total **0.40**, reaffirmed. Stage work 0.12, 0.12, 0.10, 0.05, non-additive. Reference R1. Single exposed rater.

*— Claude · 2026-12-09 UTC*
