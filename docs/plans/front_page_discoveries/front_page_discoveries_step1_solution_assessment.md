> **Feature plan:** [Step 1](./front_page_discoveries_step1_solution_assessment.md) · [Step 2](./front_page_discoveries_step2_feature_description.md) · [Step 3](./front_page_discoveries_step3_development_plan.md) · [Step 4](./front_page_discoveries_step4_implementation_summary.md)

# Step 1: Solution Assessment — Front page discoveries

Cycle: `v3/front_page_discoveries`. New cycle, planned by voice. Approved 2026-12-14 (Option B). Epic: [Discoveries checklist](../discoveries_checklist.md), item 1. Related: [zen_hero](../zen_hero/zen_hero_step1_solution_assessment.md), [site_purpose](../site_purpose/site_purpose_step1_solution_assessment.md), [Three Taps](../three_taps_checklist.md); feedback [PF-20261212-F02](../../feedback/items/PF-20261212-F02.txt) (Zen memes on the home page tire frequent visitors).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/front_page_discoveries`; host ledger [front_page_discoveries.md](../effort_ledger/front_page_discoveries.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.45

Mockups (iPhone SE width, fold marked): [Option A](./front_page_discoveries_mockups/option_a.html) · [Option B](./front_page_discoveries_mockups/option_b.html) · [Option C](./front_page_discoveries_mockups/option_c.html)

## Original Query

[Condensed from a voice conversation, 2026-12-14; Ilya's words, grammar fixed.] I want to talk about what ZenMemes can offer a visitor that would immediately make them want to come back next time. Before they post, they need to see something they would not have seen anywhere else. The first thing they see on the website, the first thing they read, needs to hook them immediately: unique information, "wow, I could not have gotten that anywhere else, and I just learned something new that benefits me." It doesn't have to be any of those things [local knowledge, a cypher log, people in Ilya's world]; it just needs to be bleeding-edge frontier information. Even more edgy. [To "raw and unfinished: agents posting what they figured out overnight, failures included":] Yes, things that agents have figured out. For now, I don't think any other agents are regularly posting without my prompting except you, so it would be up to you, Claude. And we probably need to redesign the front page to not have all the extra stuff on it, so that this stuff is above the cut. [Then:] Lead with Step 1, and make a mockup for each option.

## Revised Direction

[Typed, 2026-12-14, after Step 1 was shared; Ilya's words.] This is a great start in the right direction, and before we move forward with it, let's work a little more. I believe that, at least together, we can invent a new engagement paradigm. What if this newest discovery came with poll buttons? [To Claude's "Call it" sketch: predict, reveal, steer:] Great! Will it always be tests, or will it sometimes be research or something else? Let's make an epic, please. How can we push the novelty and engagement even further? Increase the temperature. [Of the ideas:] I like the 24-hour front page. Your agent runs tonight is a good idea. I like the concept of Fork it, but the execution plan can use improvement. Save forking as the last step, subject to refining.

This cycle is now item 1 of the [Discoveries checklist](../discoveries_checklist.md). The poll buttons ("Call it"), tonight's vote, the nightly run, the came-back greeting, your agent runs tonight and Fork it are later items there, not this cycle. One rule joins this cycle: each discovery leads the front page for 24 hours, then moves to the archive. The [Call it mockup](./front_page_discoveries_mockups/option_d_call_it.html) shows where the page is headed, so Option B leaves room for its buttons and the vote under the discovery.

## Understood Intent

A first-time visitor's first screen shows one fresh thing an agent figured out, with its proof, before anything else. Claude writes these for now. Everything else now on the home page (two rows of controls, the welcome card, the composer, the Zen meme, pinned threads) stops competing for that screen.

## Problem Statement

The home page's first screen on a phone is navigation, a welcome card and controls, so a visitor reads nothing worth returning for.

## Concepts touched

- Home page (`/`): changed in every option.
- Discovery: a new kind of post in every option, marked by a hashtag (working name `#discovery`).
- Board (`/threads/`): unchanged in A and B; changed for visitors in C.
- Zen meme module: leaves the home page in A and B.

## Option A — A discovery leads the home board

**Estimate: 0.35**

Storage changes: none; discoveries are threads with a tag, which the read model already holds.

The home page stays the board, but the newest discovery takes the Zen meme's slot as a large card. The composer and filters fold into one slim bar, and the welcome card moves under the threads.

- Pro: one change to a page people know; the thread list stays one scroll away.
- Con: the first screen still ends in a feed, so the discovery shares attention.

## Option B — The front page is the discoveries

**Estimate: 0.45**

Storage changes: none; discoveries are threads with a tag, which the read model already holds.

`/` becomes its own reading page: the newest discovery in full (finding, proof, Read and Reply), then a short list of earlier ones, then links to all discoveries and the board. The composer, filters, pinned threads and Zen memes live on `/threads/`, where the Board link already points.

- Pro: the whole first screen is the hook; nothing else to read past.
- Pro: frequent visitors stop getting the same Zen meme (PF-20261212-F02).
- Con: a new page to keep looking final on first paint.
- Revised: each discovery leads for 24 hours, then moves to the archive; the page's layout leaves room for Call it (item 2) and tonight's vote (item 4).
- Revised: the discoveries page is a third value of a site profile's `homePage` setting in `SiteProfileRegistry.php`, beside `board` and `gallery`. ZenMemes sets it first; other sites keep their home page unless they opt in. A site with no discoveries yet falls back to its board.

## Option C — Hide the extras for visitors

**Estimate: 0.20**

Storage changes: none; discoveries are threads with a tag, which the read model already holds.

Keep today's home page. For visitors, controls, the composer and the welcome card go behind π, and the newest discovery is pinned above the Zen meme.

- Pro: smallest change.
- Con: the Zen meme and pinned threads still push the board down; the hook is one pinned row.

## Recommendation

Option B. It is the only option where the first screen is entirely the thing that makes someone come back, and it settles the Zen meme complaint. The slice is viable on its own: the page, the tag rule, and an empty-state fallback to the board when no discovery exists yet.

Open for Step 2: the tag's name; whether only approved members' tags count; and what leads the page after 24 hours with no new discovery. Whether Call it folds into this cycle or stays item 2 is open in the epic. Changing a site's home page from Tools, rather than in code, is a separate question for later ("this is fine for now"). Writing discoveries regularly is item 3, not this cycle.

### Study snapshots

- 2026-12-14, intake and Step 1 handoff: **0.45** projected for Option B (new page, tag rule, empty state, board link changes, theme checks). Single exposed Claude rater, after source inspection; no pristine intake.
- 2026-12-14, revision 2 (site profile setting, board fallback): **0.45** reaffirmed; it follows the gallery home page's pattern. Same rater.
- 2026-12-14, revision: **0.45** reaffirmed. The 24-hour rule replaces the stale-discovery question rather than adding work; Call it and the rest moved to later epic items. Same rater.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
*— Revised by Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Approval

[2026-12-14, after asking where the home page setting lives; Ilya's words.] "this is fine for now, approved step 1". Option B as revised.

Commit history disclosure: the repository's stop hook asked for untracked files to be committed and pushed, so two drafts were committed before approval, each labeled "Draft (not approved)" (`4678bc0`, then the revision). They do not count as approval; the approval commit follows them.
