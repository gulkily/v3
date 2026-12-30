> **Feature plan:** [Step 1](./speaker_byline_step1_solution_assessment.md) · [Step 2](./speaker_byline_step2_feature_description.md) · [Step 3](./speaker_byline_step3_development_plan.md) · [Step 4](./speaker_byline_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/speaker_byline` ([ledger](../effort_ledger/speaker_byline.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.35** (Step 4 entry, reaffirmed from Step 3)
Status: in progress
Feedback item: none found in `docs/feedback/items/`
Storage changes: none.

# Step 4: Implementation Summary — Speaker byline

Approved Step 3 commit: `8cfe321`. Branch: `feature/speaker-byline`.

## Stage 1 - The rule and the exception list

**Original estimate: 0.08**
**Retrospective: 0.06**

- Changes:
  - New `src/ForumRewrite/Support/SpeakerLine.php`: `speakerOf(string $body): ?string`, `has()`, `normalize()`, `exceptions()`.
  - New `resources/speaker_exceptions.txt`: 151 words in English and Russian sections, with `#` comments.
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
