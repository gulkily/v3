> **Feature plan:** [Step 1](./device_lists_step1_solution_assessment.md) · [Step 2](./device_lists_step2_feature_description.md) · [Step 3](./device_lists_step3_development_plan.md) · [Step 4](./device_lists_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/device_lists; ledger `docs/plans/effort_ledger/device_lists.md` (written at approval); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](./device_first_checklist.md), cycle 2
Status: Step 1 draft, not approved

**Cycle estimate: 1.45** (recommended Option B, unsplit)

# Step 1: Solution Assessment — lists from the device

## Original Query

From the device-first checklist, item 2: board, tag, Recent and Music lists render in the browser from the on-device database; server HTML stays the basic level.

Logged from `instant_taps` Step 1, Option C: "Skip ahead: the board, tag and Music lists render in the browser from the on-device snapshot." Ilya, 2026-12-08: "log a future task for c, agree with b for now."

## Understood Intent

`instant_taps` made every visited address answer from a kept copy. A kept copy is only as new as the last visit, and an address never visited still waits on the server. This cycle makes list addresses answer from the device's database instead: any tag, sort or page, visited or not, online or offline, with the newest posts the device holds.

Problem: list pages come from the server or from old kept copies, though the device already holds the data for them.

## What we found

Read at `main` `ec7747b` (PR #601 merged).

- `snapshot.sqlite3` holds the 200 newest threads plus pinned ones, with every post in them. Liked is a site-wide `like` label, not a per-viewer list, so the snapshot can answer it.
- The snapshot lacks what some rows show: pledge progress, event blocks, thumbnails and attached audio on Music.
- The two sites draw board rows differently: ZenMemes uses `thread_row.php`, the Rap Club uses `board.php` cards. Music adds a player; Recent uses `recent_entry.php`, one row per post.
- `offline_reader.js` already reads the snapshot with `sql-wasm` (660 KB), but its cards are its own, not the server's.
- `CONTRIBUTING.md` says a page looks final on first paint. Rows inserted by page script after paint would break that, so the service worker must build the page before the browser shows it.
- Row dates are fixed text ("Mar 3"), so a row rendered earlier stays correct.

## Concepts touched

[Kept page copies](../concepts/kept_page_copies.md) (changed, every option); [not-on-device page](../concepts/not_on_device_page.md) (used unchanged); [music section](../concepts/music_section.md) (changed in A and B); [presentation slots](../concepts/presentation_slots.md) (used unchanged); *device lists* (proposed, every option).

## Option A — The worker builds list pages, with rows drawn in JavaScript

**Estimate: 1.90**

Storage changes: snapshot file only (new columns for pledge, event, thumbnail and audio data; `snapshot_version` bump). Read model: none.

The service worker opens the snapshot and keeps it open while it lives. On a tap to a list address, it takes the kept copy of that page's shell and fills the list section with rows drawn by a JavaScript copy of the row templates. A parity check compares its rows with the server's on fixtures.

- Pros: small snapshot; rows follow the device's data exactly.
- Cons: two renderers for every row shape, on two sites, that drift apart. Driver: row shapes (four, plus pledge and event blocks); uncertainty: worker start time on an iPhone SE.

## Option B — The worker builds list pages from rows the server rendered

**Estimate: 1.45**

Storage changes: snapshot file only (a new table of rendered rows; `snapshot_version` bump). Read model: none.

When the server builds the snapshot, it renders each thread's row with the same PHP template the site uses, and stores that HTML beside the data. The worker picks, filters, sorts and pages rows from the data columns, then inserts the stored HTML into the page shell. A list page the snapshot cannot fully cover goes to the network or the kept copy, as today.

- Pros: one renderer, so rows look exactly like the server's on both sites. Pledge, event and audio rows come along at no extra cost.
- Cons: the snapshot grows, mostly from Recent rows (one per post). Driver: page composition in the worker; uncertainty: snapshot size and worker start time.

## Option C — Swap only inside a page

**Estimate: 0.60**

Storage changes: none

Extend `board_view_switch.js` to tag filters and page links, drawing rows from the snapshot in the page. Taps between pages still use kept copies.

- Pros: small; builds on Stage 6 of `instant_taps`.
- Cons: Board to Music still shows an old copy; a tag never visited still fails offline; rows appear after paint. It does not deliver the item.

## Recommendation

Option B. It keeps one renderer, and the server stays the basic level. A duplicates every row template; C does not meet the item.

B is above 1.0, so we suggest a split inside the epic:

- **B1 `device_lists`** (0.95): worker composition, the rows table, Board and tag lists.
- **B2 `device_lists_more`** (0.60): Recent and Music, which need per-post rows and the audio player.

Questions for Step 2:

1. Split as above, or one cycle?
2. When the kept copy is newer than the snapshot, which answers? We propose the newer of the two.
3. A size budget for the snapshot: we propose under 3 MB on ZenMemes.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study snapshots

Scope: v1/B (unsplit); baseline `ec7747b`. Intake: 1.60, inherited from `instant_taps` Step 1 Option C (2026-12-09, same rater, exposed to the source). No pristine intake for this cycle; not reconstructed. Single exposed rater. Step 1 handoff: 1.45 for B unsplit; B1 0.95 and B2 0.60 are split candidates, not summed.

*— Claude (Opus 5.5) · 2026-12-09 UTC*
