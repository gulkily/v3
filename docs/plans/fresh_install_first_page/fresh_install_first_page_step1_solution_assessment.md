> **Feature plan:** [Step 1](./fresh_install_first_page_step1_solution_assessment.md) · [Step 2](./fresh_install_first_page_step2_feature_description.md) · [Step 3](./fresh_install_first_page_step3_development_plan.md) · [Step 4](./fresh_install_first_page_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./fresh_install_first_page_debug_log.md)

Effort study: `railspike-effort` / `v3/fresh_install_first_page`; host ledger [fresh_install_first_page.md](../effort_ledger/fresh_install_first_page.md). Standing P2 enrollment. New cycle.
Extended estimates: enabled

**Cycle estimate: 0.6**

Approved Step 1 (Ilya, 2026-12-09): "approved step 1", the recommendation as written. Option B; the open question was not answered, so "Go to the board" does not end fresh mode and nothing is stored.

Epic: item 1 of the [fresh install checklist](../fresh_install_checklist.md). Feedback: PF-20261130-F10. Base: `main` at `edf2e45`.

# Step 1: Solution Assessment — Fresh install first page

Storage changes: none in any option. No read-model table, column or index is added, changed or removed. Option B reads what the copy already holds: the newest import report (`LastImportSummary`) and the thread count in the read model.

## Original Query

Next is item 1, `fresh_install_first_page` (staged, PF-20261130-F10): a fresh `./v3 start` should open on a page chosen for someone who just installed v3, with the local development page still reachable for development work. Before writing Step 1, read item 8 (`basic_first_signal_page`) of docs/plans/basic_first_checklist.md and keep the two consistent. Re-check the reuse inventory in the checklist, then write Railspike Step 1 on a new branch from origin/main.

## Problem Statement

Under `./v3 start`, `/` always shows the Local development page, which talks about imports and private-message pulls to someone who just wants to see their new board.

## What the code does now (`edf2e45`)

- `LocalDevelopmentImport::isEntry()` claims `/` (no query) and `/local/` on the loopback dev server. Every visit to `/` gets the Local development page, fresh copy or not. Deployed servers are unaffected.
- The page has four cards: a short intro with browse links, Import public content, Your messages, and Try the forum.
- `/start/` (Getting started) exists on `plain`. It shares the link partial `getting_started_links.php` with the local page and lists import commands for the terminal.
- The board lives at `/threads/`, where the Board nav already points. The visitor intro card greets a browser with no saved key.
- A new copy holds one seed thread, "Hello world", and a demo operator key (`resources/local_seed/`).
- `./v3 start` prints `http://127.0.0.1:8000/` in its terminal header. Tools has a Developer group (Backlog).

## Fit with basic-first item 8

Item 8 is about every first visit on any instance: a bare page that says the site can be reached, then a smart upgrade. This cycle is about the installer's first page on a new local copy. Every option keeps them consistent this way:

- No separate signal page here. Item 8's treatment will apply to the chosen page like any other page.
- The chosen page reads well before styling: headings, plain links, no controls that start hidden, no dropdowns. It needs no rework when item 1's gate arrives.
- No new stylesheet or upgrade logic. `bare.css`, the client check and the Basic / Full switch stay with basic-first items 1, 6 and 8.

## Concepts touched

- [Local development import](../../concepts/local_development_import.md): its entry moves off `/`; every option.
- [Local development server](../../concepts/local_development_server.md): the terminal header names the development page; every option.
- [Site profile](../../concepts/site_profile.md): the `gettingStarted` page; B and C.
- [Visitor intro](../../concepts/visitor_intro.md): the greeting on the board; A.

## Option A — The board, as on a deployed server

**Estimate: 0.3**
Driver: moving the local page to `/local/` only and updating its tests. Uncertainty: none of note.

`/` shows the ordinary home page on every copy. The Local development page lives at `/local/` only. Tools → Developer links to it on a local server, and `./v3 start` prints it under the main address.

- Pro: the smallest change; a local copy behaves like the site it will become.
- Pro: item 8 later applies to `/` with no special case.
- Con: a new installer lands on "Hello world" with no hint of what to do next. The visitor intro helps only a little.

## Option B — A welcome page while the copy is fresh

**Estimate: 0.6**
Driver: the "fresh" rule and reworking `/start/`. Uncertainty: what counts as fresh.

As A, plus: while the copy is fresh, `/` shows a reworked Getting started page instead of the board. Fresh means the copy never imported and holds only the seed thread. The page says v3 is running and offers a few next steps: start a thread, import content, pick a theme, read the docs. Item 2's "become the first operator" button later goes here. The first import or new thread ends it, and `/` becomes the board. A "Go to the board" link is always there.

- Pro: the installer gets a page made for them, and it reuses `/start/` instead of adding one.
- Pro: gives item 2 its home.
- Con: `/` changes meaning once, which needs a clear rule.

## Option C — Build item 8's signal page now, as the welcome

**Estimate: 0.9**
Driver: a bare page with its own small stylesheet, before item 1 settles `bare.css`. Uncertainty: rework when items 1 and 8 land.

As B, but the welcome is written as the signal page: "This v3 is running, and this page reached your browser." The upgrade waits for item 8.

- Pro: one page for both ideas, and an early look at item 8.
- Con: front-loads basic-first decisions; the stylesheet would likely be replaced.

## Recommendation

Option B. Vertical slice: on a fresh clone, `./v3 start` and open the printed address. The welcome page shows. After posting a first thread or importing, `/` shows the board. The Local development page stays at `/local/`, linked from Tools → Developer and the terminal. Recovery: the "Go to the board" link works at every moment, and deployed servers do not change.

Open question for you: should "Go to the board" also end fresh mode for good? That would store one plain setting, so B leaves it out.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*

## Study checkpoint

2026-12-09 — Step 1 handoff, `v3/fresh_install_first_page`, scope v1 (recommended: Option B), R1/P2; R1 hashes not re-verified. Starting revision `edf2e45`. Single exposed Claude rater; no pristine intake: `LocalDevelopmentPageController`, `LocalDevelopmentImport`, the routing for `/` and `/start/`, both page templates and `dev_server.php` were read before rating, and the epic checklist was written earlier by Claude. Intake and projected total **0.6**; option estimates A 0.3, B 0.6, C 0.9, non-additive.
