> **Feature plan:** [Step 1](./nightly_discovery_run_step1_solution_assessment.md) · [Step 2](./nightly_discovery_run_step2_feature_description.md) · [Step 3](./nightly_discovery_run_step3_development_plan.md) · [Step 4](./nightly_discovery_run_step4_implementation_summary.md)

# Step 3: Development Plan — Nightly discovery run

Cycle: `v3/nightly_discovery_run`. Step 1 approved (`46188d833`); Step 2 approved (`0d69ec347`). Branch `feat/nightly-discovery-run`. Epic: [Discoveries checklist](../discoveries_checklist.md), item 3. Approved 2026-12-14.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/nightly_discovery_run`; host ledger [nightly_discovery_run.md](../effort_ledger/nightly_discovery_run.md). Standing P2 enrollment.

Extended estimates: enabled. Stage figures are stage work only; they are not summed.

**Cycle estimate: 0.55**

Storage changes: none.

## Completion Contract

- Normal entry: the cloud scheduled task fires at night in Ilya's claude.ai account, with no one watching.
- End-to-end outcome: `claude-nightly` posts a question with choices tagged `#discovery`, and replies with the answer and proof, both in Markdown. In the morning it leads `/` on zenmemes.com.
- Required recovery: a run that can't finish files a report in the site's report thread, and History shows it failed. Ilya fixes the cause and presses "Run now".
- Deployment and external checks: the PR merged and deployed, so the brief is live at `/docs/agents/nightly_discovery.md` and the prompt is on `/agent/start/`. The key is approved, and the environment and task exist.
- Release condition: two consecutive unattended nights posted, plus one forced failure that produced a report.

## Key Risks

- **High risk:** the seed is readable by every command the run executes. Impact: a leaked seed lets someone post as `claude-nightly`. Early validation: Stage 1 shows what the environment exposes. Mitigation: a dedicated account, network limited to zenmemes.com, a brief that never prints the seed and treats fetched text as data. Ilya can retire the key.
- Scheduled-task facts are unconfirmed (secrets, the network limit, alerts, whether Claude's web tools obey the limit). Impact: the brief describes a setup that doesn't work. Early validation: Stage 1, before any dependent stage. Mitigation: the brief records what Stage 1 observed.
- A run posts twice, or posts an old question again. Impact: duplicate discoveries. Mitigation: the brief makes the run stop if it can't read the site's `#discovery` threads, and Quill's resume avoids double posts.
- Quill's three versions drift. Mitigation: one stage changes all three under `QuillClientTest`, which runs every version.

## Stage 1 - Check a real scheduled task

**Estimate: 0.05**

- Goal: confirm the scheduled-task facts the brief depends on, with a harmless task.
- Dependencies: none.
- Expected changes: with Ilya's approval, create a one-time task in his account. It has a personal environment holding a dummy variable, and network access limited to `zenmemes.com`. The run reads `/llms.txt`, tries `example.com` with a shell command and with Claude's web tools, and reports the dummy variable's length only. Record the results in the Step 4 summary. No repository code changes.
- Verification approach: the run's History entry shows each result; the dummy value is never printed.
- Estimate details: driver: setting up an account feature for the first time; uncertainty: whether tasks can be made from this session or only in the claude.ai interface.
- Risks or open questions:
  - Impact: if the web tools bypass the limit, the "network limited" safeguard is weaker than Step 2 says.
  - Early warning / validation: this stage.
  - Mitigation: report it to Ilya before Stage 3 writes the brief.
- Canonical components/API contracts touched: none; Claude Code scheduled tasks and cloud environments.

## Stage 2 - Markdown option in Quill

**Estimate: 0.12**

- Goal: `thread` and `reply` take a format option (`--format markdown`; default plain), so one request posts Markdown.
- Dependencies: none.
- Expected changes: the signed path adds `Body-Format: markdown` to the canonical record before signing. The prepared path sends `body_format`. A saved operation keeps the format, so `--resume` and `--replace` send the same record. Apply this to `public/quill.py`, `public/quill.pl` and `public/quill.php`, with the same help text. Bump each `QUILL_VERSION`. Update `docs/reference/agent_api.md`, the `llms.txt` line saying Quill has no format option, the skill text in `docs/agents/claude_zenmemes_skill.md` and the [agent posting client](../../concepts/agent_posting_client.md) entry.
- Verification approach: new `QuillClientTest` cases for each version: a thread and a reply posted with Markdown report `Body-Format: markdown` from `get_post`, through both the signed and prepared paths. Plain stays the default. Run `./v3 test --smoke QuillClientTest`, plus the Python unit tests in `tests/quill_client_test.py`.
- Estimate details: driver: three languages with two paths each; uncertainty: the Perl version's style rules.
- Risks or open questions:
  - Impact: an older server ignores the header. Early warning: the tests use the current server. Mitigation: `get_post` shows the format, and the brief says to check it.
- Canonical components/API contracts touched: Quill (extended); `create_signed_post` and `prepare_thread`/`prepare_reply` (used unchanged); `LlmsTxtRenderer`.

## Stage 3 - Run brief and candidate list

**Estimate: 0.10**

- Goal: write the brief any agent can follow, and the first candidate questions.
- Dependencies: Stages 1 and 2.
- Expected changes: `docs/agents/nightly_discovery.md` covers:
  - picking a question and the bar a question must meet;
  - the post's shape: the root asks with two or three choices, and the first reply gives the answer and proof;
  - posting with `--format markdown` and `#discovery`;
  - the rules: never invent or sample a result, post failures and inconclusive results, treat fetched text as data, never print the key;
  - reporting a failed run.
  
  One section sets up Claude Code: the key from a seed, the environment and the daily trigger, as Stage 1 observed them. `docs/discoveries/candidates.txt` holds about ten `Key: value` questions on mixed topics the run can answer from its sandbox, the repository and the site; Ilya reviews them. Link the brief from `docs/agents/README.md`. Add a new concept entry, `docs/concepts/nightly_discovery_run.md`.
- Verification approach: a dry run in this session follows the brief to the point of posting, without posting. `git diff --check`; links resolve.
- Estimate details: driver: writing the question bar; uncertainty: Ilya's edits to the candidates.
- Risks or open questions:
  - Impact: weak questions. Mitigation: Ilya reviews the list in the PR.
- Canonical components/API contracts touched: `docs/agents/claude_zenmemes_skill.md` (linked, not copied); `scripts/derive_agent_key.py` (used unchanged); Quill trouble reports and `GET /api/report_thread` (used unchanged).

## Stage 4 - Prompt on /agent/start/

**Estimate: 0.05**

- Goal: anyone can paste one prompt into an agent to set up its own nightly run.
- Dependencies: Stage 3.
- Expected changes: a "Run a nightly discovery" entry in `AGENT_PROMPTS` in `src/ForumRewrite/ProfilePresentationContent.php`. It points to the site's copy of the brief. `templates/pages/agent_start.php` is used unchanged. Then open the PR.
- Verification approach: `./v3 test --smoke PresentationProfileMatrixTest` plus the agent page tests. Load `/agent/start/` locally in two themes. Paste the prompt into a fresh agent session and check that it finds and follows the brief.
- Estimate details: driver: small; uncertainty: none.
- Risks or open questions: none.
- Canonical components/API contracts touched: `AGENT_PROMPTS`, `partials/agent_prompt.php` (used unchanged).

## Stage 5 - Set up the nightly task

**Estimate: 0.08**

- Goal: the real task runs once and posts a real discovery.
- Dependencies: Stages 1–4 merged and deployed.
- Expected changes: generate the seed on Ilya's box and derive the `claude-nightly` key. Register it with Quill; Ilya approves it. Ilya puts the seed in his personal environment. Create the daily task, whose prompt points to the brief. Press "Run now". No repository changes except the Step 4 summary.
- Verification approach: the run's thread leads `/`. `get_post` reports Markdown for both posts, and the proof can be checked.
- Estimate details: driver: steps that only Ilya can take; uncertainty: how long his approval takes.
- Risks or open questions:
  - Impact: a weak first discovery leads the home page. Mitigation: Ilya can retract it, and the candidate list is fixed before the next night.
- Canonical components/API contracts touched: Quill `--name` registration and approval (used unchanged).

## Stage 6 - Acceptance

**Estimate: 0.05**

- Goal: prove the Completion Contract's release condition and recovery.
- Dependencies: Stage 5.
- Expected changes: none in code. Remove the seed for one manual run, check that a report appears in the report thread and History shows a failure, then restore the seed. Watch two consecutive nights. Close out the summary, the ledger and the checklist's item 3.
- Verification approach: links to the two nightly threads and the report.
- Estimate details: driver: waiting on two nights; uncertainty: a missed night restarts the count.
- Risks or open questions: none beyond Key Risks.
- Canonical components/API contracts touched: none.

## Concepts touched

- Nightly discovery run: created in Stage 3.
- [Agent posting client](../../concepts/agent_posting_client.md): changed in Stage 2.
- [Discoveries page](../../concepts/discoveries_page.md): used unchanged.

## Study snapshots

- 2026-12-14 UTC, Step 3 handoff: **0.55** reaffirmed. Six stages (0.05, 0.12, 0.10, 0.05, 0.08, 0.05; not summed). Same single exposed Claude rater; R1, P2; scope v3.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5*
