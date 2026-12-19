Cycle: `v3/quill_report_path_note`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled (small client fix; no findings)
Effort study: `railspike-effort` / `v3/quill_report_path_note`; host ledger [quill_report_path_note.md](../effort_ledger/quill_report_path_note.md); standing P2 enrollment
**Cycle estimate: 0.03**
Status: planned; next permitted action: implement

## Original request

2026-12-19: the maintainer asked for a small fix on v3. Claude picked feedback item PF-20261129-B07 (Quill resume hint).

## Authorization and outcome

The request authorizes one small fix carried to a PR. PF-20261129-B07's 2026-11-29 replay showed Quill prints the full `operation-<id>` folder and `--resume` works; what's left is that the public trouble report shows `[path]` without saying a local path was removed, so a reader thinks the hint itself is broken. Outcome: when the scrubbed error contains `[path]`, the trouble report adds one line, `Removed: local paths, shown as [path]; the client printed them in full`, in quill.py, quill.php and quill.pl alike. Storage changes: none. Excluded: what scrub() removes, any other report field, server code.

## Reuse decisions

Extend the existing `trouble_report` / `troubleReport` / `TroubleReport` field list in `public/quill.py`, `public/quill.php`, `public/quill.pl`; no new component. Reports without a removed path keep the fixed six fields (`tests/quill_client_test.py` checks this).

## Completion and verification plan

A failed write's automatic report carries the note only when a path was scrubbed. Add a Python test for both cases; check the PHP and Perl clients by calling their report function directly. Smoke set plus `quill_client_test`; full suite not run.

Concepts touched: none.

Planning commit: pending

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*
