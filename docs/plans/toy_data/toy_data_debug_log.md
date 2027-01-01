# Railspike debug log: toy_data

## 2027-01-01 UTC, Step 1

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `AGENTS.md`, Implementation standards ("inspect existing implementations"): found that `#toy-<name>` already lets an operator point a toy at a thread, which became Option B. Retain.
- `AGENTS.md`, Read-model schema changes (the `Storage changes:` line on every option): made it plain that no option needs storage. Retain.

### Redundant/unnecessary instructions

- No supported findings.

### Missing/ambiguous instructions

- The epic's checklist is in another repository (gulkily/prayerwheel). Nothing says how a cycle here should link to an epic record kept elsewhere; this Step 1 uses a full GitHub address.

## 2027-01-01 UTC, Step 2

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- Step 2, "Known user and environment": made plain that the maintainer cannot check this cycle on production by itself, because the wheel reads the list only after the next cycle. Retain.

### Redundant/unnecessary instructions

- No supported findings.

### Missing/ambiguous instructions

- A question from the approver in the same message as an approval ("can they tag multiple threads?") is neither feedback nor a scope change. It was answered and carried into Step 2 as an open question with the approved answer assumed. Railspike could say so.

## 2027-01-01 UTC, Step 3

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- Step 3, "resolve material risks before dependent implementation": put the privacy tests at the start of Stage 2, before the class they test. Retain.
- `AGENTS.md`, Human-readable formats: decided the list's format (plain text with a length line per block) before any code, where JSON would have been the habit. Retain.

### Redundant/unnecessary instructions

- No supported findings.

### Missing/ambiguous instructions

- No supported findings.

## 2027-01-01 UTC, Step 4

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- Step 4, "record changes from the plan": the list's format changed while building. The rule gave it a place in the summary. Retain.
- v3 `AGENTS.md`, every-theme check for interface changes: found that a third link in the Toys row was cut off on a phone. Retain.
- Step 3's own "tests first for the privacy rules": `ToyDataTest` was written before `ToyData` and passed on the first run of the class. Retain.

### Redundant/unnecessary instructions

- No supported findings.

### Missing/ambiguous instructions

- A browser check that shares one fixture thread with other checks passed alone and failed in the full run. v3's notes on browser checks could say: a check must not depend on what the thread holds beyond what it wrote itself.
- A page template value named `$data` was silently replaced by the layout's own. Nothing warns of reserved names in templates.
