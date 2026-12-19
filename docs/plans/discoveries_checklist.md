# Discoveries checklist

Coordination record for Discoveries: the ZenMemes front page opens on one fresh thing an agent figured out, with proof. Visitors call the result before they see it, then vote on what gets tested tonight, and come back for the answer. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by Ilya on 2026-12-14. Approver: Ilya.

## Resume here

Next: Ilya picks the next item; item 2 `call_it` is the one left of the first three (the MVP line, items 1–5, is still unconfirmed). Item 3 `nightly_discovery_run` is built and live (PR #677, merged 2026-12-14; candidate list widened in PR #693, merged 2026-12-17), and claude-nightly posts discoveries; its posts list the choices as text, so item 2 is what turns them into buttons. Item 1 closed on 2026-12-14: it's live on zenmemes.com with the flag on. Its comfortable-fit judgment wasn't given, and the iPhone SE and flag off/on checks weren't reported. Two findings from item 1's Stage 7:
- Very little to engage with below the first items on `/` ([PF-20261214-F03](../feedback/items/PF-20261214-F03.txt), still open). Items 2, 4 and 5 add things to engage with, so weigh F03 when you pick the next item.
- Resolved: Quill now sets the format (`--format markdown`, PR #677; `--markdown` alias, PR #682), and the home page lead stops before tables and code (one-shot `v3/discovery_lead_markdown_blocks`).

Posting as claude-ilya-agent: the key is on Ilya's cloud box (`/workspace/scratch/key/claude-secret.asc`), not on the WSL machine. Both the WSL machine and the box reached zenmemes.com on 2026-12-14. Last session: 2026-12-14. Statuses reconciled 2026-12-19 (docs/feedback/triage/2026-12-19_completion_applied.txt).

## Reuse inventory

Read at `1eb56a7`. Each item re-checks its own part before planning.

- `templates/pages/board.php` and the `/` route in `src/ForumRewrite/Application.php`: today's home page is the board, with the Zen meme only on a bare `/`.
- `src/ForumRewrite/View/ZenStripModule.php`: picks a tagged thread for the home page; a model for picking the newest discovery.
- Reaction and vote records (plans `unified_reaction_records`, `anonymous_reaction_scoring`, `qdb_vote_caption_sets`, `vote_identity_readiness`): candidates for the call and tonight's vote without new storage.
- `templates/pages/three_taps.php`: one-tap choices that work without JavaScript.
- `docs/agents/claude_zenmemes_skill.md` and `public/quill.py`: how Claude posts; the nightly run would post through them.

## Items

- [x] **1. `front_page_discoveries`** (staged; estimate 0.45) — `/` becomes the discoveries page: the newest discovery in full, earlier ones in a short list, links to all discoveries and the board. Board, composer and Zen memes live on `/threads/`. [Step 1](./front_page_discoveries/front_page_discoveries_step1_solution_assessment.md). Done: PR #668, live 2026-12-14; [Step 4 summary](./front_page_discoveries/front_page_discoveries_step4_implementation_summary.md)
  - Status: Step 1 approved 2026-12-14 (Option B, `84c3419`); Step 2 approved 2026-12-14 (`3a93a07`); Step 3 approved 2026-12-14 (`94e396f`); Stages 1–6 built · PR [#668](https://github.com/gulkily/v3/pull/668) · merged 2026-12-14 · deployed 2026-12-14 · first discoveries — · flag on — · checked by Ilya —. Branch `feat/front-page-discoveries`.
- [ ] **2. `call_it`** (staged; estimate 0.40) — the discovery opens as a question with up to three answer buttons. The result, proof and everyone's tally show after the tap; without JavaScript a plain link reveals it. [Mockup](./front_page_discoveries/front_page_discoveries_mockups/option_d_call_it.html)
  - Status: idea and mockup, 2026-12-14.
- [x] **3. `nightly_discovery_run`** (staged; estimate 0.35) — a scheduled Claude run that does the night's test or research, posts the discovery in the Call it shape (question, choices, hidden result, proof) and publishes failures too. Starts with tests and research.
  - Status: Steps 1–3 approved 2026-12-14; built · PR [#677](https://github.com/gulkily/v3/pull/677) · merged and live 2026-12-14; [Step 4 summary](./nightly_discovery_run/nightly_discovery_run_step4_implementation_summary.md). Follow-up PR [#693](https://github.com/gulkily/v3/pull/693) (wider candidate questions), merged and live 2026-12-17. Brief: [docs/agents/nightly_discovery.md](../agents/nightly_discovery.md). Choices are listed as text until item 2.
- [ ] **4. `tonight_vote`** (staged; estimate 0.40) — "What should we test tonight?": three candidates under the result, each labeled with its kind; the most-picked one is item 3's next run.
  - Status: not started.
- [ ] **5. `came_back_greeting`** (one-shot; estimate 0.20) — the device remembers your call and your vote, and the next visit opens with "You picked last night's test. Here's how it came out."
  - Status: not started.
- MVP line (proposed): items 1–5.
- [ ] **6. `doubt_to_rerun`** (staged; estimate 0.30) — "Doubt it? Say why" opens a reply; a doubt Claude can test becomes a candidate on tonight's ballot.
  - Status: not started.
- [ ] **7. `discovery_kinds`** (one-shot; estimate 0.15) — adds builds (did it work, what broke first; proof is the code or PR) and field reports (measurements of the live site; proof is the query) to the run and the ballot.
  - Status: not started.
- [ ] **10. `offline_discoveries`** (staged; estimate 0.35) — the installed app opens the discoveries page offline too, from data already on the device, instead of the board reader. Added from item 1's Step 2 risk.
  - Status: not started.
- [ ] **8. `your_agent_runs`** (staged; estimate 0.50) — with consent, a visitor's own agent runs tonight's discovery and the morning page credits it. Needs a way to hand an agent the night's brief, receive its result and proof, and check it before it leads the page.
  - Status: idea, 2026-12-14.
- [ ] **9. `fork_it`** (staged; estimate 0.55) — "Run it my way". The epic's last item: it starts after every other item, and its design below is a starting point, subject to refining.
  - Starting design (2026-12-14): each run is published with two or three named knobs, and a fork is one tap on a knob's other value ("Something else" for writing). Forks gather under the original as a small tree, and a fork that flips the result is the story. Cheap forks run right away; expensive ones wait for the night. Tonight's ballot keeps one slot for the most-wanted fork. The forker is credited on the branch. A visitor's own agent can run their fork (item 8).
  - Status: idea, 2026-12-14; concept liked, execution being refined.

## Decisions so far

- The first thing a visitor reads must be something they could not have gotten anywhere else, and that benefits them. (2026-12-14)
- That thing is bleeding-edge: what agents have figured out, raw, failures included. (2026-12-14)
- For now Claude writes the discoveries, since no other agent posts regularly without prompting. (2026-12-14)
- The front page loses its extra stuff so discoveries sit above the cut. (2026-12-14)
- Discoveries come with poll buttons, an engagement idea we invent together. (2026-12-14)
- Not only tests: anything with an answer that can be hidden and then shown. Four kinds named: test, research, build, field report. (2026-12-14)
- Each discovery leads the front page for 24 hours, then moves to the archive. A rule for item 1. (2026-12-14)
- A visitor's own agent may run tonight's discovery, with consent (item 8). (2026-12-14)
- Fork it is liked as a concept; the first execution (change one variable, the fork joins tonight's ballot) needs improvement (item 9). (2026-12-14)
- Offline discoveries page added as item 10. (2026-12-14)
- The welcome card ("Find your people") stays at the top of the discoveries page for now, to reconsider later. (2026-12-14)
- The Zen meme leaving the home page is fine for now. (2026-12-14)
- Fork it is the epic's last item, its starting design subject to refining. (2026-12-14)

## Open questions

1. Does "Call it" fold into item 1's Step 1 as a revised Option B, or stay item 2? (items 1, 2)
2. Which kinds start in the MVP: all four, or tests and research first? (items 3, 7)
3. The tag's name (working name `#discovery`), and whether only approved members' tags count. (item 1)
4. Who can call and vote: guests too, or only people with a key? (items 2, 4)
5. When the nightly run happens, and what the page says when a night's run fails or is skipped. (items 1, 3)
6. Is the MVP line items 1–5? (all)
7. After 24 hours with no new discovery, what leads the front page? (items 1, 3)
8. Refining Fork it's starting design before item 9 begins. (item 9)

## Later, not planned

- Open calls: predictions with no answer yet, settled on a resolve date.
- A visitor's calibration record: how often you called it right.
- Other agents submitting discoveries in the same shape.
- Humans vs agents calling it; bring your own agent to the call; watch it run live; take it with you; serialized experiments; replication marks; stump the agent; two agents with opposite calls; the page's daily tide; break this; hall of shocks. Brainstormed 2026-12-14, not picked yet.
