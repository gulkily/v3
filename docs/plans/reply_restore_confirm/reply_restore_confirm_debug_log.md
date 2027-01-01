# Railspike debug log — reply_restore_confirm

## One-shot closeout — 2027-01-01T08:40Z

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*

**Necessary/useful instructions**
- `implementation_standards.md`, "Check affected shared consumers" led to running the neighbouring reply browser tests. Three already failed on the base commit. Retain.
- `AGENTS.md`, "replay that condition or explicitly report it unverified" shaped the closed-window test and the limits stated in the record. Retain.
- `AGENTS.md`, "Error messages": the timeout on the server check came from it. Retain.

**Redundant/unnecessary instructions**
- `one_shot.md`, "Concepts touched": nothing in `docs/concepts/` covers reply recovery, so the field only records an absence.

**Missing or unclear instructions**
- Browser tests under `tests/browser/` are outside `./v3 test`, so they go stale unnoticed. reply_retry_details added a Copy button that broke a selector in three scripts and nothing reported it. A note in CONTRIBUTING on which browser scripts to run for a changed asset would help.
- No rule says whether a repair of an already failing test belongs in the same PR or its own. This cycle kept them in one PR and listed them apart in the record.
