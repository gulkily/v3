# activity_like_dates debug log

## 2026-12-04T08:50Z · one-shot closeout
*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*

- Reactor dates come from the record files `reactionRecordIds()` already parsed (`Created-At`); no read-model column was needed, so `viewer_tags` stays as is.
- The like/flag separator inside a reaction row had to change (` · ` → `; `) once each name carries its own ` · date`, otherwise "Liked by a · Nov 28 · Flagged by b" reads as one list.
- No friction otherwise.
