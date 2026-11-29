# Post reaction feedback wrapping debug log

## 2026-11-29 UTC · one-shot closeout
*Dot, 2026-11-29 UTC*

- Reused the shared post action row and existing reaction feedback. Under the natural-row flex rule a long feedback paragraph initially exceeded the available row width. Independently confirmed at 320 px and 390 px in Chromium using the actual styles and synthetic card states. The new regression failed on the original rule at 320 px.
- Limiting the paragraph, rather than forcing a full-row flex basis, lets short feedback keep its original position. Verified row edge and text scroll extent for prose and an unbroken diagnostic token. The first-tap, focus and stacking checks in the existing post menu fixture also passed. No reaction requests were issued from either fixture.
- An initial smoke selector did not correspond to a test class; the retained comparison uses `ReactionOutboxTest`. The first exploratory smoke invocation overlapped an edit, so it was discarded; clean and patched runs were then taken separately with the same command and environment.
- Physical iPhone Safari, actual network failure and deployed behavior were not independently exercised. A readable message does not mean the Like was saved or queued.
