Cycle: `v3/code_complexity_scan`; Mode: one-shot; Index: [plans README](../README.md)

Debug mode: disabled

Effort study: `railspike-effort` / `v3/code_complexity_scan`; [cycle ledger](../effort_ledger/code_complexity_scan.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.10**

Status: locally complete; next permitted action: maintainer review of the PR.

# Code complexity scan findings

## Original request

"Can you also please save our findings in the docs." Ilya asked this on 2026-12-10, together with "Approved Step 3" for `v3/about_template_readability`.

## Authorization

The request authorizes saving the scan findings from that conversation in the repository's docs. The findings are a ranked list of the most tangled PHP files, then a second list for templates. The request falls outside `v3/about_template_readability`, so it runs as this separate one-shot cycle on its own branch, `code-complexity-scan`. The request does not authorize any code change based on the findings.

## Outcome and work type

- Work type: documentation only.
- Allowed files:
  - `docs/plans/code_complexity_scan/`, holding this record, `code_complexity_scan_findings.md` and `complexity_scan.php`.
  - `docs/plans/README.md`, for the index entry.
  - `docs/plans/effort_ledger/code_complexity_scan.md`.
- `complexity_scan.php` is the measuring script the findings came from. It ships as evidence so anyone can rerun the scan. No application code, test or command calls it.
- No application source, tests, CI, deployment or generated files change.
- Reader outcome: a developer picking cleanup work can see which files are most tangled, why, and how the ranking was made.

## Approach and risks

- Write the findings at `main` `e99985c`, the commit the scan ran against. Then name the file and template that later work changed: `about.php`, in PR #623.
- Risk: the numbers look more precise than they are. Mitigation: the findings explain each measure, call the score a ranking aid, and name the false positives.
- Risk: a PHP file under `docs/` trips a repository-wide test. Mitigation: run the smoke set before the completion commit.

## Concepts touched

None.

## Study history

- 2026-12-10 intake: **0.10** whole cycle, scope v1, R1, P2. Prior exposure: Claude ran the scan and wrote both lists in this conversation. Claude is the single exposed rater. No measured labor.

## Execution and verification

- 2026-12-10: planning commit `1965e1e`, before any findings were written.
- Delivered `code_complexity_scan_findings.md`:
  - the 20 most tangled PHP files
  - the worst partials and the 10 worst pages
  - false positives, and a suggested order for cleanup
- Delivered `complexity_scan.php`. It is a tidied single script that replaces the two throwaway scripts used in conversation.
  - Template scores match the earlier scripts exactly on `e99985c`.
  - Code scores match on 870 of 876 files. The other 6 differ by 0.1, because PHP and Python round halves differently.
- One decision: `pages/about.php` changed on the `about-template-readability` branch. The findings link PR #623 instead of that branch's plan files, which do not exist on `main` yet.
- Passed: `git diff --check`.
- Passed: every local link in both documents resolves.
- Passed: changed files stay within the allowed documentation scope.
- Passed: both scanner modes run from the repository root.
- Passed: the smoke set, with `./v3 test` running 507 tests, all passing. This checks that a PHP file under `docs/` breaks no repository-wide test. The full suite was not run.
- Inapplicable: runtime, UI, deployment and migration checks, because no application code changed.

## Closeout

- Outcome: the findings and the scanner are in `docs/plans/code_complexity_scan/`.
- Commit status: the completion commit is pending as this record is written, and its hash is reported in the handoff.
- Study: retrospective scope 0.10, matching intake. Maintainer acceptance is pending.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*
