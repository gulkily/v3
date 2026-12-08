Cycle: `v3/mitrapclub_about_no_show`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [mitrapclub_about_file](../mitrapclub_about_file/mitrapclub_about_file_one_shot.md)
Debug mode: enabled (project marker `.railspike_debug_on`); no findings beyond the predecessor's log
Effort study: `railspike-effort` / `v3/mitrapclub_about_no_show`; host ledger [mitrapclub_about_no_show.md](../effort_ledger/mitrapclub_about_no_show.md); standing P2 enrollment
**Cycle estimate: 0.02**
Status: implemented; PR open (merge and deploy need the maintainer)

## Original request

2026-12-08: the maintainer shared the mitrapclub Deploy page: the deploy of #586 was refused because the server has a local edit to `src/ForumRewrite/ProfilePresentationContent.php`, the file #586 moved the About copy out of.

## Authorization and outcome

Follow-up to #586 (merged). The live About page shows no "Next show" paragraph, so the server edit removed it after the Dec 4 show. This one-shot carries that edit into `resources/about/mitrapclub.txt` so the server's local edit can be discarded without losing it. Storage changes: none. Excluded: any other copy change; the server checkout itself (the maintainer discards the local edit over SSH).

## Verification

Live page read 2026-12-08 (paragraphs: intro, Cyphers, Contact). `./v3 test --smoke AboutFileTest ProfilePresentationContentTest`. Full suite not run.

Planning commit: none separate; a one-line copy change, plan and change committed together (disclosed deviation from the one-shot planning gate).

*— Claude · 2026-12-08 UTC · Model: claude-opus-5-5*
