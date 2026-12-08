Cycle: `v3/mitrapclub_about_file`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [mitrapclub_about_copy](../mitrapclub_about_copy/mitrapclub_about_copy_step1_solution_assessment.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/mitrapclub_about_file`; host ledger [mitrapclub_about_file.md](../effort_ledger/mitrapclub_about_file.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.15**
Status: planned; next permitted action: implement

## Original request

2026-12-07: "please one-shot about page content for mit rap club being in a separate file that's human-editable, attach to v3 repo, make a pr"

## Authorization

The request authorizes a one-shot through to an open PR. Bounded outcome: the MIT Rap Club About page copy (paragraphs and "Find us" links) moves out of the PHP constant into a plain-text file that a person can edit without touching PHP. Excluded: changing the copy itself, other sites' About copy, the layered-interface help line and advanced links (site UI, not club copy), merge and deploy.

## Outcome and work type

Application change.

Storage changes: none (no read-model table, column or index; a new file under `resources/`).

- `resources/about/mitrapclub.txt` holds the About page: a `Schema: about-v1` header, `#` comments explaining how to edit, `Link: <label> <address>` lines for "Find us", then `---` and the paragraphs, one per blank-line-separated block. Inline HTML stays allowed (`<strong>`, `<a>`), as today.
- The `mitrapclub` editorial entry names the file (`aboutFile`) instead of carrying `shortAboutParagraphs` and `socialLinks`.
- mitrapclub.com/about/ renders exactly as before.

## Approach and risks

- Follows `resources/tour.txt` / `TourFile`: a `Schema:` line, comments, `---`, blank-line paragraphs, errors that name the file and line.
- Risk: a typo in the file breaks the About page. Mitigation: the parser names file and line; a test parses the shipped file; unknown keys and bad link addresses are errors, not silently dropped.
- Risk: raw HTML from a file. The file is in the repository like the PHP it replaces (same trust: repository write access); no runtime write path. The template comment is updated to say so.

## Reuse decisions

- Format and parser shape: `src/ForumRewrite/Tour/TourFile.php` and `resources/tour.txt` (Key: value per AGENTS.md "Human-readable formats"; no JSON).
- Rendering: `templates/pages/about.php` short variant unchanged; `ProfilePresentationContent::about()` fills `shortParagraphs`/`socialLinks` from the file when the editorial entry names one. jetlag and plain keep their PHP copy (could move later the same way).

## Completion conditions

- Normal entry: mitrapclub.com → About (footer/nav). Same paragraphs, same Find us links.
- Editing the file and reloading shows the edit; no build step (a deploy ships it).
- A broken file fails with a message naming the file and line.

## Concepts touched

Site profile presentation content: About copy source for mitrapclub becomes a resource file; used unchanged elsewhere.

## Verification and recovery plan

New `AboutFileTest` (parse, errors, shipped file); `ProfilePresentationContentTest` (mitrapclub About renders the same paragraphs and links). Run with the smoke set. Full suite not run (maintainer runs it).

Starting revision and branch: `feat/mitrapclub_about_file` from `4072d89`.
Planning commit: pending.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5*
