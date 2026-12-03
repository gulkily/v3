# www_redirect debug log

## One-shot closeout - 2026-12-03T18:40Z UTC

*— Claude · 2026-12-03 UTC · Model: claude-fable-5-2*

**Necessary/useful instructions**
- `implementation_standards.md`, inspect existing implementations first: found `ViewerSessionCookie::requestIsHttps()` and the high-traffic alias redirect's header pair, so the new code adds no second HTTPS check or redirect style. Retain.
- `one_shot.md`, record risks with mitigation before implementation: writing the "bare domain does not reach the site" risk led to `Cache-Control: no-cache` and to the wording of the flag description. Retain.
- v3 `CONTRIBUTING.md`, feature flag presentation order: said where the new key goes without a question to the maintainer. Retain.

**Redundant/unnecessary instructions**
- `RAILSPIKE.md` effort-estimation section is read in full on every cycle, but a one-shot needs only the one-shot checkpoint table and the visible-estimate rule. Suggest a short pointer from `one_shot.md` to exactly those two parts. Consolidate.

**Inapplicable instructions**
- Nav icon sets, theme checks, read-model schema rules: no navigation, styling or schema change.

**Uncertain assessments**
- The request did not name a direction. `www` to bare was assumed and recorded instead of asking; a one-line question might have been cheaper for the maintainer than a possible second cycle.
