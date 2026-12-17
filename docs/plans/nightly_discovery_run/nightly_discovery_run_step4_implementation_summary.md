> **Feature plan:** [Step 1](./nightly_discovery_run_step1_solution_assessment.md) · [Step 2](./nightly_discovery_run_step2_feature_description.md) · [Step 3](./nightly_discovery_run_step3_development_plan.md) · [Step 4](./nightly_discovery_run_step4_implementation_summary.md)

# Step 4: Implementation Summary — Nightly discovery run

Cycle: `v3/nightly_discovery_run`. Planning commits: Step 1 `46188d833`, Step 2 `0d69ec347`, Step 3 `7962235fb`. Branch `feat/nightly-discovery-run`, from `origin/main` at `5500ab856`.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/nightly_discovery_run`; host ledger [nightly_discovery_run.md](../effort_ledger/nightly_discovery_run.md). Standing P2 enrollment.

Extended estimates: enabled. Stage figures are stage work only; they are not summed.

**Cycle estimate: 0.55** (Step 4 entry, reaffirmed from Step 3; same single exposed Claude rater, R1, P2, scope v3)

Storage changes: none.

Original stage estimates (Step 3): S1 0.05, S2 0.12, S3 0.10, S4 0.05, S5 0.08, S6 0.05.

## Enhancement requests

- **Request:** Ilya: "i should be able to do that with a prompt, we have a few other tasks that write to the site that were created with prompts". **Disposition:** in-scope refinement of Stage 1. Ilya creates tasks from a claude.ai prompt, and Claude adjusts and reads them here with the scheduled-task API. **Approval:** within approved Stage 1. **Outcome:** see Stage 1.
- **Request:** Ilya asked why the run's network is restricted, since a question may need another site, then decided: "full network access, i accept this risk". **Disposition:** changes Step 2's network decision ("limit it to zenmemes.com for now"), by Ilya's explicit choice. The seed risk is unchanged in kind: a leak costs only the `claude-nightly` account, which can be retired. Stage 1 had already shown that Claude's web tools reached outside sites in a Limited environment. **Approval:** Ilya, 2026-12-14. **Outcome:** brief section 7, the candidate list header and the concept entry now describe full network access; the environment is created with Full.
- **Request:** Ilya: "i was under the impression that they would be global, but it seems like our discoveries are only related to the site?", then "rewrite the candidates with global questions". **Disposition:** in-scope correction of Stage 3. The first list was written while the run could reach only zenmemes.com, so half of it was about this site and the rest were sandbox benchmarks. The epic's discovery is "one fresh thing an agent figured out, with proof", with no limit to the site. **Approval:** Ilya, 2026-12-17. **Outcome:** c001-c010 retired unrun. A first global list (sport, Earth's rotation, earthquakes, climate records, Wikipedia, spaceflight) was replaced before merging by the next request.
- **Request:** Ilya asked which of the global questions "would, if answered, enrich the life of an effective and motivated startup founder" (Claude's answer: only the Hacker News one), then: "i want to update the question criteria to lean towards useful information and away from trivia". **Disposition:** in-scope refinement of Stage 3. **Approval:** Ilya, 2026-12-17. **Outcome:** the brief's bar now puts first that someone could act on the answer, prefers useful answers to trivia and keeps a curiosity only for when no useful question is ready. The question post says who the answer helps. The post example is a Show HN question with placeholder numbers instead of an invented sort result. c011-c019 cover launching on Hacker News, startup survival, remote hiring, public pricing, seed-to-A timing, SQLite under concurrent writes, sit-stand desks and late caffeine. Their sources answered without a login on 2026-12-17, except Carta (403) and Cochrane (412), which block scripts; c016 allows PitchBook or Crunchbase reports, and c018 points to the review's abstract on PubMed (200).
- **Request:** Ilya didn't like the useful-question list (Show HN timing, YC survival, SQLite locking, sit-stand desks, caffeine) "but i can't express why". Asked to pick from guesses, he chose all four: already answered, small hedged answers, too insider, no pull to call it. Of a second list (affiliate links in listicles, "updated" dates, dead Wikipedia citations, app terms, news trackers), "only the app terms is decent". Asked "how do these help build a startup?", he chose discoveries "for builders". **Disposition:** in-scope refinement of Stage 3. **Approval:** Ilya, 2026-12-17. **Outcome:** the brief's bar says discoveries are for people who build products. A question needs an answer the run finds itself that night, about something builders depend on, that could change what they do; a likely clear-cut answer; and a guess builders would bet on. Proof can be a quoted clause with its link, date and archived copy. The bar names reading the fine print nobody reads as the best kind so far, and rules out trivia, lookups of known studies and gotchas. c011-c017 ask about hard spending caps, AI training on API data, payment holds, shutdown without notice, prompt retention, export from AI app builders, and (Ilya's pick) app terms that allow AI training on posts. The terms and docs pages checked loaded on 2026-12-17, except PayPal's user agreement (403), so the candidate header says to use the newest archived copy when a page refuses the run.

## Stage 1 - Check a real scheduled task

**Original estimate: 0.05**
**Retrospective: 0.05**

- Changes:
  - No repository code. Two one-time check tasks in Ilya's account; each only read and reported.
  - `trig_01SjcFMUvEZrXumwpRNNkPfp`, made by Ilya from a claude.ai prompt. It runs in the claude.ai environment his sweeps use (`env_011111111111111111111117`). Claude cleared its connectors through the scheduled-task API before turning it on. It ran twice: at 19:42 UTC "by hand", not triggered from this session, and at 19:43 as scheduled.
  - `trig_01Dbz6JPH9fpmMch7hj68apY`, made from this session in the "Default" environment (`env_01YQJ4dyv97i2g5DHCXcGAU2`) with no connectors. It ran at 19:49.
- Verification (run logs read with the scheduled-task API, 2026-12-14):
  - claude.ai environment: zenmemes.com 200, example.com 200 by curl and by web fetch, web search works. Connectors box, Gmail, Google Docs, Google Drive, memory, artifacts, Claude Docs and claude-code-remote were all usable, although the task's own list was empty. All 48 memory files under `/areas/` were readable. Variables named GH_TOKEN, GITHUB_TOKEN, AWS and Google Cloud credentials exist. Push notifications work. **Failed** the plan's assumptions: no network limit, and clearing connectors has no effect.
  - "Default" environment: zenmemes.com unreachable (curl 000), example.com 200, web fetch and search work. ListConnectors listed the account's connectors as connected but not enabled in the run; no memory tool. python3 3.13.18 and gpg 2.4.4 present. Push notifications work. **Passed**: the network is limited by the environment, and connectors and memory stay out.
- Notes:
  - Consequence for Stage 5: the nightly task must run in a "Default"-type environment, created from this session's API, not from a claude.ai prompt. Ilya allows `zenmemes.com` in that environment's settings and puts the seed there.
  - Push notifications to Ilya's phone give the failure alert that the docs lookup didn't find. The brief will use them.
  - Web search and fetch reached outside sites in both environments. Whether the network list also governs those tools is still unknown: example.com was reachable by curl too.
  - Neither check printed a secret value; only variable names were listed.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*

## Stage 2 - Markdown option in Quill

**Original estimate: 0.12**
**Retrospective: 0.15**

- Changes:
  - `public/quill.py`, `public/quill.pl`, `public/quill.php`: `thread` and `reply` take `--format markdown|plain`. The signed path adds `Body-Format` after `Subject` before signing; the prepared path sends `body_format`. The operation saves `Body-Format`, so `--resume` sends the same record. `QUILL_VERSION` is now 2026-12-14 in all three.
  - Without `--format`, nothing changes. A one-request post stays plain, and a prepared post (images, events) keeps the site default, which is Markdown. Step 3 said "default plain"; the test showed the prepared flow's default is Markdown, so the option has no default, to keep current behavior.
  - Docs: `llms.txt` line (`LlmsTxtRenderer.php`), `docs/reference/agent_api.md`, `docs/agents/claude_zenmemes_skill.md`, concept [agent posting client](../../concepts/agent_posting_client.md).
  - Feedback [PF-20261111-B22](../../feedback/items/PF-20261111-B22.txt) ("frm.py cannot post Markdown") asked for exactly this. It is set to `blocked` until deploy, and the index is regenerated.
- Verification:
  - Passed: new `QuillClientTest::testFormatMarkdownPublishesMarkdownThroughBothProtocols`, for each of the three versions, through the signed and prepared paths. It checks a Markdown thread and reply, an explicit plain reply, an unchanged default on the signed path, and the `--format html` usage error.
  - Passed: `LlmsTxtRendererTest`; `python3 tests/quill_client_test.py` (66 tests).
  - `./v3 test --smoke QuillClientTest LlmsTxtRendererTest`: five long-standing failures, as before. Two `QuillClientTest` failures (`testStagedPostIsReportedAndReplacedUnderItsId`, `testApproveByPostPicksTheRightKeyAmongSharedNames`) fail the same way on `main` at `5500ab856`. Three more failed in the loaded smoke run and passed when rerun alone: `testFirstWriteReuseAndLegacyFallback`, `DevServerStartTest::testFallbackServesRequestsRegistersActualPortAndStopsWithoutPcntl`, and `testEnableDmsAndMessages` (passed 2 of 3 alone on the branch, 2 of 2 on `main`; its failure was a key-update signature, which this stage doesn't touch).
  - Full suite not run.
- Notes:
  - `--location` exists only in `quill.py`. That is an existing gap, not this stage's.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*

## Stage 3 - Run brief and candidate list

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - New [run brief](../../agents/nightly_discovery.md): set up, pick a question, do the work, write the two posts, post, report a failure, and a Claude Code section built on Stage 1's observations. Written for any agent.
  - New [candidate list](../../discoveries/candidates.txt): ten `Key: value` blocks of mixed topics (sorting, SQLite, compression, ID collisions, gpg speed, code age, pi, hashing, reply times, the feedback backlog), each answerable from the sandbox, this repository or zenmemes.com. **Ilya reviews these in the PR.**
  - New concept entry [nightly discovery run](../../concepts/nightly_discovery_run.md); the brief is linked from `docs/agents/README.md`.
- Verification:
  - Dry run in this session, without posting: `/api/list_index` read (1,974 lines); the duplicate check picked c001 as tonight's question; `/api/report_thread` named the report thread; `quill.py read` shows `Body-Format`. Passed.
  - The brief's key commands, with a throwaway seed: derivation in 0.03 s, `secret keys imported: 1`; seed, key and keyring deleted. Passed.
  - Links in the three new or changed documents resolve; `git diff --check` clean. Passed.
- Notes:
  - Two corrections during the stage. c003 first assumed post records in this repository; they live in each site's content repository, so it now fetches posts from zenmemes.com. c004's choices didn't bracket the true answer (about 1 in 8,600), so they were widened.
  - The brief uses the `#discovery` line, not `--tags`: the live discoveries have board tag `general` plus that line, and they lead `/`.
  - Not yet known: whether the cloud sandbox has `bzip2`, `xz` and `sha256sum` (c003, c008). Stage 5's first run will show it.
  - Step 1 of the brief downloads Quill from zenmemes.com, which has `--format` only after this branch is deployed. Stage 5 depends on that deploy.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*

## Stage 4 - Prompt on /agent/start/

**Original estimate: 0.05**
**Retrospective: 0.05**

- Changes:
  - `src/ForumRewrite/ProfilePresentationContent.php`: a "Run a nightly discovery" prompt (`nightly-discovery`), on the zenmemes profile only, after the two shared prompts. The brief names zenmemes.com, and only zenmemes leads its home page with discoveries; other sites keep their two prompts. `templates/pages/agent_start.php` is unchanged.
  - The brief now gives a download URL for `derive_agent_key.py`, for runs without a checkout. A fresh agent pointed this out (below).
- Verification:
  - Passed: `PresentationProfileMatrixTest` (the page shows the prompt with its heading, label and copy button; four copy buttons; other profiles keep two prompts) and `AgentsPageTest`, 11 of 11.
  - `./v3 test --smoke PresentationProfileMatrixTest AgentsPageTest`: only the five long-standing failures.
  - Passed: local `FORUM_SITE_ID=zenmemes` server, `/agent/start/` with Other prompts open, at 390 px in Gloss and Chicago and at 1280 px in Gloss. The prompt renders under the others with its copy button, and there is no horizontal overflow. Screenshots were kept outside the repository.
  - Passed: a fresh agent given only the pasted prompt fetched the brief from the local server and found nothing suspicious. It proposed the setup the brief describes and asked for the account name, seed storage, run time, candidate list, approver, and permission before creating a task.
- Notes:
  - The brief is served as the site's HTML docs page, not raw Markdown; the agent read it without trouble.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*
