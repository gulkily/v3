# Visitor chart colors debug log

## 2026-12-01T08:05:00Z · one-shot closeout
*Claude · 2026-12-01 UTC · Model: claude-opus-5-5*

### Necessary/useful instructions
- One-shot planning commit gate: committing the record before touching CSS kept the colour choice and its exclusions (stacked strips) fixed before work began. Retain.
- CONTRIBUTING UI verification across themes: swapping each theme stylesheet into the real rendered page and reading computed colours showed the `light-dark()` choice works for every theme family, and found Bubblegum's own bar override. Retain.

### Redundant/unnecessary instructions
No supported findings.

### Inapplicable instructions
- Navigation icon updates: no navigation destination changed.
- Migration and deployment dependencies: CSS only.

### Uncertain assessments
- No browser without `light-dark()` was available to confirm the `@supports` fallback path; it is plain CSS and falls back to the light pair.
