> **Feature plan:** [Step 1](./speaker_byline_step1_solution_assessment.md) · [Step 2](./speaker_byline_step2_feature_description.md) · [Step 3](./speaker_byline_step3_development_plan.md) · [Step 4](./speaker_byline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/speaker_byline` ([ledger](../effort_ledger/speaker_byline.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.35** (Step 1: 0.30)
Status: approved 2026-12-30 ("approved step 2"); the four assumptions stand as written
Feedback item: none found in `docs/feedback/items/`
Storage changes: none.

# Step 2: Feature Description — Speaker byline

Approved direction: Step 1 Option A (approved 2026-12-30, commit `7a7ab8e`).

## Problem

A member posts another person's words under a line such as "bfeld:". The byline above it names the poster, so the card reads as the poster's own words for one line.

## Concepts touched

- Speaker line: proposed new entry. The first line of a post, when it is one word and a colon alone, with a blank line after it.
- [Post presentation](../../concepts/post_presentation.md): changed; the byline has a second place.
- [Post body formatting](../../concepts/post_body_formatting.md): used unchanged.
- [Feature flags](../../concepts/feature_flags.md): used; one new flag.
- [Kept page copies](../../concepts/kept_page_copies.md) and [high traffic mode](../../concepts/high_traffic_mode.md): used; saved thread pages must show the same result.

## User stories

- As a reader, I want a quoted post to open with the speaker so that I know whose words I am reading.
- As a poster, I want to write "bfeld:" and nothing else so that I do not learn a new command.
- As a poster, I want "Update:" and "Вопрос:" to stay ordinary posts so that my byline does not move by accident.
- As an operator, I want to turn the rule off, and to add an exception word without a code change.

## Core requirements

- A post has a speaker line when its first line is one word and a colon, alone on the line, with a blank line after it, and the word is not in the exception list.
- On the thread page, a post with a speaker line shows its byline under the body and above the reaction row. The byline keeps its text, link, labels and chips.
- The exception list is one plain text file in `resources/`, one word per line, with English and Russian sections. Words compare without case and without punctuation.
- The post file, its signature, its author, the `.txt` view and every list page stay as they are.
- One feature flag turns the rule on and off.

## Delivery scope

- Work type: application change, plus the concept entry.
- Out of scope: board rows, Recent, tag pages and offline lists (Step 1 Option C); a `quote:` line (Option B); a link or identity for the speaker; two-word speakers.

## Completion boundary

- Normal entry: a member writes a post that opens with a speaker line and sends it from the usual composer.
- End-to-end outcome: the thread page shows the speaker line first and the byline under the body. A post that opens with "Update:" shows the byline in its usual place.
- Recovery: a wrong match is fixed by adding the word to the list, or by turning the flag off. No post changes either way.
- Release: merged, deployed, and the bfeld post on zenmemes.com shows "bfeld:" first and "ilyag · Dec 30" under the body.

## Known user or environment

Ilya reads zenmemes.com on an iPhone SE, in Firefox and in the home-screen app. Evidence needed there: the bfeld post after deploy, on the thread page, online. A desktop check does not prove the phone layout.

## Risks

- **A merged run hides the change of speaker.** When the poster's next post follows at once, the two cards join and share one byline. The second post could read as bfeld's. Earliest validation: a test thread in Step 3. Mitigation: a post with a speaker line does not join a run.
- **Saved thread pages show the old order.** High traffic mode serves saved copies. Impact: the rule seems not to work after the flag changes. Mitigation: Step 3 names how a flag change or a list change refreshes those copies.
- **The byline carries more than the name.** Labels, the Pending chip, the state label and "Agent-authored reply" sit on the same line. Mitigation: the whole line moves as one unit; nothing is split.
- **The exception list misses a word.** Impact: one moved byline. Mitigation: the list is a text file; the fix is one line.

## Shared component inventory

- `templates/partials/post_card.php`: extend. It already draws the byline after the body for the tail of a merged run (`$metaLine` with `$isContinuation`). The speaker case uses the same place. No second byline markup.
- `templates/partials/thread_root_card.php`: extend in the same way for a thread's first post.
- `templates/pages/thread.php` (run grouping, `$rootMetaVisible`): extend for the run rule above.
- `src/ForumRewrite/Support/` directive classes (`ThemeDirective.php`, `PostAuthorDirective.php`): pattern for a small first-line reader. A new sibling class reads the speaker line; the directive classes need a value on the line and do not fit.
- `resources/` text lists (`rap_expansions.txt`, `tagsets.txt`): pattern for the exception file, with `#` comment lines.
- `Support/FeatureFlags/FeatureFlagRegistry.php`: one new flag, shown in Tools → Feature Flags.
- `public/assets/browser_signing.js`: used unchanged. After a reply it copies the byline from the server's page, so it follows the server's order.
- Themes: the byline under the body already exists in every theme for merged runs. Step 3 checks each theme once.

## Simple user flow

1. A member writes "bfeld:", a blank line, and the quoted words, then sends the post.
2. The thread page shows the card. It opens with "bfeld:".
3. The member's name and the date are under the body, above the reaction row.
4. Another member opens a post with "Update:". Its byline is in the usual place.

## Success criteria

- The bfeld post shows the speaker line first and the byline under the body.
- A post that opens with each exception word, in either language, keeps the usual order.
- `theme: gloss`, a link, and "Brad Feld:" as first lines keep the usual order.
- With the flag off, every post keeps the usual order.
- The `.txt` view and the board row for the bfeld post do not change.
- No read-model schema change.

## Assumptions to confirm

The Step 1 questions had no answer. These are the defaults I will plan with:

1. "The rule applies to a thread's first post and to replies."
2. "A speaker is one word; two words do not count."
3. "'Quote' and 'Цитата' are exception words."
4. "The flag is on for a new site."

## Effort snapshot

`v3/speaker_byline` · Step 2 handoff · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.35** (Step 1: 0.30) · scope v1 unchanged; the rise is new understanding: merged runs and saved thread pages each need a rule · reference R1 · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
