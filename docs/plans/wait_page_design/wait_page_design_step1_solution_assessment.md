> **Feature plan:** [Step 1](./wait_page_design_step1_solution_assessment.md) · [Step 2](./wait_page_design_step2_feature_description.md) · [Step 3](./wait_page_design_step3_development_plan.md) · [Step 4](./wait_page_design_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/wait_page_design`; host ledger [wait_page_design.md](../effort_ledger/wait_page_design.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.8**

Epic: cycle 3 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Predecessors: [rebuild_liveness](../rebuild_liveness/rebuild_liveness_step4_implementation_summary.md) (#573) and [rebuild_resume](../rebuild_resume/rebuild_resume_step4_implementation_summary.md) with its [fixes](../rebuild_resume_fixes/rebuild_resume_fixes_one_shot.md) (#576). Base: `main` at `905350355`.

# Step 1: Solution Assessment — Wait page design

Storage changes: none in any option. No read-model table, column or index is added, changed or removed, and the task-queue database is unchanged. The saved meme (every option) and the saved page (Option C) are plain files beside the read model, written at the end of a rebuild. If Step 3 finds an option needs more, it stops and asks.

## Original Query

Next: cycle 3, wait_page_design (section "## 3. `wait_page_design`" in the checklist). Mode: staged Railspike cycle. Nothing is approved for it yet: write Step 1 (solution assessment) only, then stop for "Approved Step 1". Include its "Storage changes:" line (read AGENTS.md "Read-model schema changes are loud"). The wait page now also covers page-request slices on hosts with no worker (cycle 2), and the failed state from cycle 1.

## Understood Intent

The "Back in a moment" page should look like the site, not like an error. It says what is happening and how far along it is, shows the top Zen meme with a time-left estimate, and offers what still works. Ilya's decisions at the top of the checklist apply.

## Problem Statement

During a rebuild, signed-in members and the installed app get a plain, unthemed page that says nothing about progress or what still works.

## What the code does now (`905350355`)

- `FrontController::renderWaitPage()` builds the page as a string: `site.css` only, the site name, one heading, one sentence, a looping bar. Busy, updating, failed and maintenance share it.
- **Most visitors who see it are signed in.** A GET with no cookies is answered from the static release before the read model is touched, so logged-out readers already see the normal board. Any cookie at all (session, theme hint) skips that path.
- The installed app's service worker shows a 503 as it is; it falls back to its offline reader only when the network fails.
- Platform Docs are already served from the static release, before the read model.
- Live progress ("Posts (12400/30000).", phase names), attempts and each finished rebuild's total time are in the task-queue database, not the read model.
- The top Zen meme (`ZenStrip::load()`) needs the read model. Whether `/images/` answers during a rebuild is unverified.

This is from reading the code.

## Concepts touched

- [Busy page](../../concepts/busy_page.md): redesigned in every option.
- [Zen strip](../../concepts/zen_strip.md): the featured meme is saved as a file; every option.
- [Static publication](../../concepts/static_publication.md): signed-in readers browse the saved release; every option.
- [Internal task queue](../../concepts/internal_task_queue.md): its progress lines feed the page; every option.
- [Page theme](../../concepts/page_theme.md): the wait page picks a theme before paint; B and C.

## Shared by every option

- **Plain words and progress:** "The site got an update and is re-reading its history", the current step and count, when it started, and time left from the last finished rebuild's total.
- **Top Zen meme:** saved to a small file at the end of each rebuild, with its image, shown beside the time left.
- **What still works:** a "Read the saved copy" button lets a signed-in reader browse the static release's public pages until the update ends. The installed app shows its kept copy instead of the wait page. Platform Docs are linked. Members-only boards get none of the saved-copy browsing.
- **States:** updating, failed (reason and next automatic try) and maintenance each get their own heading; busy stays short. Details stay closed and copyable. Meta refresh stays for no-JavaScript visitors.

## Option A — Restyle the hand-built page

**Estimate: 0.6**
Driver: the shared items. Uncertainty: the saved-copy browsing.

Keep the string page and add the default theme's stylesheet (Gloss on zenmemes.com), a hand-built copy of the header, and the shared items.

- Pro: smallest; nothing new can fail on a struggling host.
- Con: a second header that drifts from `layout.php`, against the reuse rule.
- Con: no reader's own theme; only the site default.

## Option B — Render through the real layout, live

**Estimate: 0.75**
Driver: keeping `layout.php` off the read model. Uncertainty: what the layout reads (operator fingerprints, support thread).

Render a new wait template through `TemplateRenderer` with no viewer. The header, nav and pre-paint theme choice are the real ones.

- Pro: one header; the reader's own theme.
- Con: a full layout render on every reload, while the host is busiest.
- Con: each layout change risks a read-model call that turns the wait page into an error.

## Option C — Saved page with live slots (recommended)

**Estimate: 0.8**
Driver: the saved page and its slots. Uncertainty: a saved page from older code after a schema bump.

At the end of each rebuild, while the read model works, render the wait page through the real layout and save it, with the meme. During the next rebuild, fill a few marked slots (state, progress, time left) and send it. With no saved page yet, fall back to Option A's page.

- Pro: the real header and themes; no rendering or read-model risk during the wait.
- Pro: the meme and page come from one moment.
- Con: the saved page carries the previous release's markup; stale asset links rely on the existing redirect.
- Con: the first rebuild after this ships shows the fallback.

## Recommendation

Option C. Vertical slice: start a schema rebuild locally as a signed-in member. The wait page shows Gloss, the header, the meme, "Posts (n/N)" and time left. "Read the saved copy" opens the board. Page-request slices and the failed state show the same page. The three previews pass on an iPhone SE width and without JavaScript. Dropping the saved-copy browsing saves about 0.15 in every option; it is the largest shared item.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Study checkpoint

2026-12-07 — Step 1 handoff, `v3/wait_page_design`, scope v1 (Option C), R1/P2; R1 hashes not re-verified. Starting revision `905350355`. Single exposed Claude rater; no pristine intake: the front controller, layout, service worker, Zen strip and task-queue code were read before rating, and the epic checklist was written earlier by Claude. Intake and projected total **0.8**; option estimates A 0.6, B 0.75, C 0.8, non-additive.
