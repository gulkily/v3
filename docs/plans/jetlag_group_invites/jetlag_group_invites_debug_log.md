# jetlag_group_invites debug log

## 2026-12-04 UTC — one-shot closeout

Attribution: Claude · 2026-12-04 UTC · Model: claude-opus-5-5

**Necessary/useful instructions**
- Shared standards, "inspect existing implementations": found Max-Redemptions, its API parameter and ledger counting already in place, so the change stayed in the browser issuance and profile.
- docs/concepts entries: `invitation_lifecycle.md` stated "Browser issuance remains single-use", which this change makes false; updated.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Known-user replay; schema, migration, dependency and deployment checks.

**Uncertain assessments**
- The smoke run's one failure was a test checking a literal caption in the template source; treated as an intended change, not a regression.
