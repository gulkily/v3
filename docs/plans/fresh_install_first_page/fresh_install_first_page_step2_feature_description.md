> **Feature plan:** [Step 1](./fresh_install_first_page_step1_solution_assessment.md) · [Step 2](./fresh_install_first_page_step2_feature_description.md) · [Step 3](./fresh_install_first_page_step3_development_plan.md) · [Step 4](./fresh_install_first_page_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./fresh_install_first_page_debug_log.md)

Effort study: `railspike-effort` / `v3/fresh_install_first_page`; host ledger [fresh_install_first_page.md](../effort_ledger/fresh_install_first_page.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6**

Approved Step 2 (Ilya, 2026-12-09): "approved step 2", as written.

Epic: item 1 of the [fresh install checklist](../fresh_install_checklist.md). Feedback: PF-20261130-F10. Approved direction: Step 1 Option B (`82d5bdc`). Branch `feat/fresh-install-first-page` from `main` at `edf2e45`.

# Step 2: Feature Description — Fresh install first page

## Problem

Under `./v3 start`, `/` always shows the Local development page. Someone who just installed v3 sees import and message-pull cards instead of a page that tells them their board is running and what to do first.

## Concepts touched

- [Local development import](../../concepts/local_development_import.md): changed. The page answers `/local/` only, no longer `/`.
- [Local development server](../../concepts/local_development_server.md): changed. The terminal header also names the development page.
- [Site profile](../../concepts/site_profile.md): reused. A profile without `gettingStarted` gets no welcome; `/` is then the board.
- [Zen strip](../../concepts/zen_strip.md): corrected. Its note that local `/` is the development page goes away.
- Proposed addition: *fresh install welcome*, a new concept entry. While a local copy is fresh, `/` shows the Getting started page; fresh ends at the first import or the first new thread.

## User stories

- As someone who just ran `./v3 start`, I want the first page to say my board is running and offer a few first steps, so that I know what to do.
- As that person, I want one obvious way to the board itself, so that the welcome never traps me.
- As someone who has used their copy, I want `/` to be my board, like on a deployed site.
- As a developer, I want the Local development page one click away, so that imports and message pulls stay easy.

## Core requirements

- On the loopback dev server, `/` with no query shows the welcome while the copy is fresh, and the ordinary home page after. Fresh means no import has finished and no thread exists other than the seed thread "Hello world".
- The welcome is the reworked Getting started page (`/start/`), the same page at both addresses. It says v3 is running and offers: start a thread, import content, pick a theme, read the docs, and "Go to the board". It leaves room for item 2's first-operator button.
- The Local development page answers `/local/` only. Tools → Developer links to it on a local server, the welcome's import step links to it, and `./v3 start` prints it under the main address.
- The welcome reads well before styling: headings and plain links, no controls that start hidden, no dropdowns (basic-first item 8 fit).
- Deployed servers do not change, apart from the reworked `/start/` text.

## Delivery scope

- Work type: application change.
- Storage changes: none. The fresh rule reads the newest import report and the read model's threads; nothing new is stored.
- Out of scope: the first-operator button (item 2); a new seed post (item 3); a stored "welcome done" setting; any basic-first stylesheet or upgrade logic; fresh installs on deployed servers.

## Completion boundary

- Normal entry: a fresh clone, `./v3 start`, open the printed address.
- End-to-end outcome: the welcome shows; posting a first thread, or finishing an import, turns `/` into the board; `/local/` keeps every card it has today.
- Recovery: "Go to the board" and the Board nav work at every moment; a failed or interrupted import keeps the copy fresh, and `/local/` shows Retry and Resume as today.
- Release: merged; a fresh clone shows the welcome, and an existing clone with imported content opens on its board.

## Known user and environment

Ilya on his laptop, running a fresh clone with `./v3 start` in a desktop browser. Mismatch to handle: he expects the development page at `/` out of habit. Next action unaided: the terminal header and Tools → Developer both show `/local/`. He verifies by opening `/` on a fresh clone and on his existing clone. Evidence: browser checks on a fresh checkout and on one after an import.

## Risks

- **The fresh rule misjudges a copy.** Impact: the welcome sticks after use, or never shows. Early validation: check what the import report holds after a failed or partial import, and what a deleted seed thread does. Mitigation: the rule needs both conditions; "Go to the board" always works.
- **Something relies on `/` being the development page.** Impact: a broken check, doc or message-pull handoff. Early validation: search tests and docs for local `/`; confirm the key handoff window returns by origin, not path. Mitigation: move them to `/local/` in the same cycle.
- **A saved copy of `/` outlives fresh mode.** Impact: the offline app or a kept page copy shows the welcome after it has ended. Early validation: check how `/` is cached on a local server. Mitigation: treat the local `/` like the development page today (not stored), or rely on the copy's normal refresh.

## Shared component inventory

- `templates/pages/getting_started.php` and `renderGettingStarted()`: extend into the welcome; no new page.
- `templates/partials/getting_started_links.php`: reuse for the welcome's links; the development page keeps using it.
- `LocalDevelopmentImport::isEntry()` and `LocalDevelopmentPageController`: narrow the entry to `/local/`; the page itself is unchanged.
- `LastImportSummary` and the read model's threads: read for the fresh rule.
- `ToolsPageSupport` Developer group: add the development page there on a local server.
- `scripts/dev_server.php` terminal header: add the `/local/` address.
- `KnownInstances`: unchanged; the welcome's import step uses it as `/start/` does now.

## User flow

1. Clone v3 and run `./v3 start`; open the printed address.
2. The welcome says v3 is running and lists first steps.
3. Start a thread, or follow "Import content" to `/local/`.
4. Back at `/`, the board shows.
5. For development work, open `/local/` from the terminal or Tools → Developer.

## Success criteria

- A fresh clone's `/` shows the welcome; an existing clone with imported content shows the board.
- One new thread, or one finished import, ends the welcome.
- `/local/` keeps import, status and message pull working, and the moved checks pass.
- The welcome reads in order with CSS off.
- A profile with `gettingStarted` off opens on the board.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*

## Study checkpoint

2026-12-09 — Step 2 handoff, `v3/fresh_install_first_page`, scope v1 (Option B), R1/P2; R1 hashes not re-verified. Starting revision `edf2e45`. Single exposed Claude rater. Projected total **0.6** reaffirmed: the cached copy of `/` adds a check, but no new work beyond Step 1's scope.
