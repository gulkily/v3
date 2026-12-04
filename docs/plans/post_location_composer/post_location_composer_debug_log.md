# post_location_composer debug log

## 2026-12-04 UTC — one-shot closeout

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*

### Necessary/useful instructions
- One-shot planning commit gate: missed at first (implementation began before the record); the record discloses it and the plan was committed before the implementation commit, without backdating.

### Redundant/unnecessary instructions
- No supported findings.

### Inapplicable instructions
- Navigation icon updates: no nav destination changed.

### Uncertain assessments
- `maximumAge: 0` trades a slower first fix for freshness; right for a moving car, maybe slow indoors.
- The browser test found that a cached position was returned on the second tap; that is why `maximumAge` is 0.
