> **Feature plan:** [Step 1](./device_lists_step1_solution_assessment.md) · [Step 2](./device_lists_step2_feature_description.md) · [Step 3](./device_lists_step3_development_plan.md) · [Step 4](./device_lists_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/device_lists; ledger `docs/plans/effort_ledger/device_lists.md` (written at approval); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), cycle 2
Status: Step 1 approved 2026-12-09 (revision 1, Option D, split into D1/D2/D3)

**Cycle estimate: 2.30** (recommended Option D, unsplit; see the split under Recommendation)

# Step 1: Solution Assessment — lists from the device

## Original Query

From the device-first checklist, item 2: board, tag, Recent and Music lists render in the browser from the on-device database; server HTML stays the basic level.

Logged from `instant_taps` Step 1, Option C: "Skip ahead: the board, tag and Music lists render in the browser from the on-device snapshot." Ilya, 2026-12-08: "log a future task for c, agree with b for now."

## Revised direction

Ilya, 2026-12-09, on the first draft: "two renderers that we prevent from drifting apart by maintaining them together?" Then: "revise step 1, and let's talk about considering render definitions that we compile into the renderers?" Revision 1 adds a parity guard to Option A and a new Option D.

## Understood Intent

`instant_taps` made every visited address answer from a kept copy. A kept copy is only as new as the last visit, and an address never visited still waits on the server. This cycle makes list addresses answer from the device's database: any tag, sort or page, visited or not, online or offline, with the newest posts the device holds.

Problem: list pages come from the server or from old kept copies, though the device already holds the data for them.

## What we found

Read at `main` `ec7747b` (PR #601 merged).

- `snapshot.sqlite3` holds the 200 newest threads plus pinned ones, with every post in them. Liked is a site-wide `like` label, so the snapshot can answer it.
- The snapshot lacks pledge progress, event blocks, thumbnails and Music audio.
- ZenMemes draws board rows with `thread_row.php`; the Rap Club uses cards. Music adds a player (`MediaEmbedRenderer.php`, 328 lines). Recent uses `recent_entry.php`, one row per post.
- The row templates change often. In three months: `thread_row.php` 11 commits, `thread_card.php` 13, `music.php` 14, `recent_entry.php` 5.
- Rows call PHP helpers: `ThreadTitle` (132 lines), `PostText` (52), the author line with its pending chip, `PledgeLines`.
- A page looks final on first paint (`CONTRIBUTING.md`), so the service worker must build the page before the browser shows it.
- Item 4, `device_pages`, renders thread pages from the device. Stored HTML does not scale to posts, replies and reactions, so the epic likely needs rendering in the browser anyway.

## Concepts touched

[Kept page copies](../../concepts/kept_page_copies.md) (changed, every option); [not-on-device page](../../concepts/not_on_device_page.md) (used unchanged); [music section](../../concepts/music_section.md) (changed in A, B and D); [presentation slots](../../concepts/presentation_slots.md) (used unchanged); *device lists* (proposed, every option); *render definitions* (proposed, D).

## Option A — Two renderers, kept in step by a parity test

**Estimate: 2.00**

Storage changes: snapshot file only (columns for pledge, event, thumbnail and audio data; `snapshot_version` bump). Read model: none.

The service worker fills each list page's shell with rows drawn by a JavaScript copy of each row template. A smoke test feeds the same fixture rows through PHP and JavaScript and compares the HTML. `AGENTS.md` pairs each template with its twin, so a change to one includes the other.

- Pros: drift fails a test instead of shipping; rows show what only the device knows, such as your unsent post.
- Cons: every row change, about one a week, is two edits. The helpers exist twice. Driver: four row shapes on two sites; uncertainty: worker start time on an iPhone SE.

## Option B — Rows the server rendered, stored in the snapshot

**Estimate: 1.45**

Storage changes: snapshot file only (a table of rendered rows; `snapshot_version` bump). Read model: none.

The snapshot builder renders each row with the site's PHP template and stores the HTML. The worker picks, sorts and pages rows from the data, then inserts the stored HTML.

- Pros: one renderer; pledge, event and audio rows come along at no cost.
- Cons: the snapshot grows; rows cannot show device-only state; item 4 still needs another approach. Driver: page composition in the worker; uncertainty: snapshot size.

## Option C — Swap only inside a page

**Estimate: 0.60**

Storage changes: none

Extend `board_view_switch.js` to tag filters and page links. Taps between pages still use kept copies.

- Pros: small.
- Cons: Board to Music still shows an old copy; rows appear after paint. It does not deliver the item.

## Option D — One render definition, compiled into both renderers

**Estimate: 2.30**

Storage changes: snapshot file only (as A). Read model: none.

Each row's markup is written once, as a render definition in a small template language of our own: fields, conditions, loops and named helpers. A compiler in the repo turns each definition into a PHP template and a JavaScript function. Both outputs are committed, so they stay inspectable, and a test fails when a definition and its compiled files disagree. Helpers such as `ThreadTitle` remain in both languages, with a parity test. Heavy parts such as the Music player stay as server-rendered pieces in the snapshot.

- Pros: markup has one source, so a row change is one edit. It extends to item 4's thread pages. There are no new dependencies.
- Cons: we write and maintain a compiler; helpers still exist twice; converting templates must keep every byte the themes rely on. Driver: the template language's scope; uncertainty: how many template features the four rows need.

## Recommendation

Option D. Drift is the cost that grows with the epic, and D removes it for markup, where most row changes land. B is cheaper now but leaves item 4 without a renderer. A works, at the price of two edits for every change.

D is above 1.0, so we suggest three cycles inside the epic:

- **D1 `render_definitions`** (0.90): the compiler, shared helpers with parity tests, and the two board rows converted. The server uses the compiled PHP. Pages look unchanged.
- **D2 `device_lists`** (0.85): the worker composes Board and tag pages with the compiled JavaScript.
- **D3 `device_lists_more`** (0.60): Recent and Music rows.

Questions for Step 2:

1. Split as above?
2. The template language: the smallest set that covers the four rows, growing per cycle? We propose yes.
3. When the kept copy is newer than the snapshot, the newer answers?
4. Snapshot budget under 3 MB on ZenMemes?

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
*— Revised by Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Approval

Ilya, 2026-12-09: "split as above", then "approved step 1". Option D is chosen, split into three cycles of the epic: D1 `render_definitions`, D2 `device_lists`, D3 `device_lists_more`. D1 starts next at Step 2, with this assessment as its Step 1. Step 2 questions 2–4 stay open for the cycles they belong to.

## Study snapshots

Scope: v1/B (unsplit); baseline `ec7747b`. Intake: 1.60, inherited from `instant_taps` Step 1 Option C (2026-12-09, same rater, exposed to the source). No pristine intake for this cycle; not reconstructed. Single exposed rater. Step 1 handoff: 1.45 for B unsplit; B1 0.95 and B2 0.60 are split candidates, not summed.

Revision 1 (2026-12-09): scope v2/D (unsplit), projected total 2.30. Reason: Ilya asked for render definitions compiled into both renderers; this is changed scope, not new understanding of B. Option A rerated 1.90 to 2.00 for the parity guard. D1 0.90, D2 0.85 and D3 0.60 are split candidates, not summed. Same exposed rater.

*— Claude (Opus 5.5) · 2026-12-09 UTC*
