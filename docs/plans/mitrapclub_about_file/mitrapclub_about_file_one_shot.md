Cycle: `v3/mitrapclub_about_file`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [mitrapclub_about_copy](../mitrapclub_about_copy/mitrapclub_about_copy_step1_solution_assessment.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/mitrapclub_about_file`; host ledger [mitrapclub_about_file.md](../effort_ledger/mitrapclub_about_file.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.15**
Status: implemented; PR open (merge and deploy need the maintainer)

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
Planning commit: `f6bd9ce`.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5*

## Dated execution history

- 2026-12-07: New `ForumRewrite\About\AboutFile` (shape of `TourFile`): `Schema: about-v1`, `#` comments, `Link: <label> <address>` (address must start with `https://`, `http://`, `mailto:` or `/`), `---`, blank-line paragraphs with wrapped lines joined. Every refusal names the file and line.
- 2026-12-07: `resources/about/mitrapclub.txt` carries the four paragraphs and three Find us links, with a comment header on how to edit (bold, links, email). The `mitrapclub` editorial entry now has `'aboutFile' => 'mitrapclub.txt'` instead of `shortAboutParagraphs` and `socialLinks`; `about()` reads the file for the short variant and falls back to the PHP copy for sites without one (plain, jetlag unchanged). The full variant's `socialLinks` reads `?? []` so a file-backed entry can't trip it.
- 2026-12-07: The template's trusted-markup comment now names `resources/about/` files too (same trust as the PHP: repository write access, no runtime write path).

## Outcome

Delivered as planned. mitrapclub.com/about/ output is byte-for-byte the same paragraphs and links (compared `about()` before and after). Copy changes still need a deploy, like any repository file. jetlag and plain could move to files the same way later; not done here.

## Verification

- `./v3 test --smoke AboutFileTest ProfilePresentationContentTest`: 513 run, 513 passed. Full suite not run.
- New `AboutFileTest`: parsing, link and paragraph shapes, six refusals each naming file and line, every shipped `resources/about/*.txt` parses, a missing file names its path.
- `ProfilePresentationContentTest` now asserts the exact four mitrapclub paragraphs and the Facebook URL (with its `&`), and its render test still finds `mailto:rap_club_exec@mit.edu` on `/about/`.
- Before/after comparison of `ProfilePresentationContent::about()` for mitrapclub: identical.
- Not checked in a browser: the page markup is unchanged and the data is identical.

## Final review

`git diff origin/main` reviewed: no copy changed; no new dependency; no schema change; `git diff --check` clean.

## Study

2026-12-07 — Intake 0.15; closeout retrospective 0.15. See [ledger](../effort_ledger/mitrapclub_about_file.md).

Commit/merge/publication status: implementation commit and PR pending at time of writing; merge and deploy with the maintainer.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5*
