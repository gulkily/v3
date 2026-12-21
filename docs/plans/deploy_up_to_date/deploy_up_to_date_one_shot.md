Cycle: `v3/deploy_up_to_date`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled (small UI fix; no findings)
Effort study: `railspike-effort` / `v3/deploy_up_to_date`; host ledger [deploy_up_to_date.md](../effort_ledger/deploy_up_to_date.md); standing P2 enrollment
**Cycle estimate: 0.03**
Status: implemented; PR open (merge and deploy need the maintainer)

## Original request

Feedback item [PF-20261111-F22](../../feedback/items/PF-20261111-F22.txt), the maintainer (https://zenmemes.com/posts/thread-20261108230028-1c7c26be): "On Deploy, the 'up to date' part should be highlighted when it's true so I can easily spot it."

## Authorization and outcome

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-20): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Items ranked above it on `./v3 feedback list` were passed over: PF-20261104-B08 corrects the maintainer's own cookie notice post (not a code change), PF-20261218-B01 (flaky nav_cached_copy check) has no known cause yet, PF-20261104-B31 needs a choice between counting likes per key or per person, PF-20261111-F10 needs a design choice about the Post button, PF-20261111-O03 changes agent guidance whose endorsement is unclear, PF-20261123-B01 needs a choice of fallback name for untitled images, PF-20261104-B10 was not reproduced, and PF-20261104-F76 changes what the read model stores as a thread's preview (needs a rebuild). Claimed in https://zenmemes.com/threads/thread-20261220075828-a5291b58 (zenmemes.com keeps no backlog claims thread). Excluded: merge, deploy.

Outcome and work type: UI. On Tools → Deploy, when the server is 0 commits behind origin/main, the "Behind origin/main" row shows "Up to date" as a green status chip, so it can be spotted at a glance; a commit count and "unknown" stay plain text. Storage changes: none.

## Reuse decisions

Reuse the existing status chip, `.chip.chip--approved` (public/assets/site.css), already used for Approved on user and key pages and themed in Gloss, Midnight and Word97; no new CSS and no new component. The only change is in `templates/pages/deploy.php`, where `$behind` is rendered. No script rewrites that row (`data-deploy-field="behind"` has no reader in public/assets).

## Completion and verification plan

Add a `DeployPageTest` case: a checkout level with origin/main renders the chip; one commit behind renders plain "1 commit". Screenshot the row in each theme. Smoke set plus `DeployPageTest`; full suite not run.

Concepts touched: none.

Planning commit: 4f5aff7

## Execution history

- 2026-12-20: `templates/pages/deploy.php` gives the "behind" span `class="chip chip--approved"` when `behind === 0`, and the word is capitalized to match the other chips ("Up to date"). `tests/DeployPageTest.php`: new `testUpToDateShowsAsAStatusChip`, and the incoming-commits case now checks that "1 commit" stays plain. No change from plan.

## Verification

`./v3 test --smoke DeployPageTest`: 536 run, 536 passed (DeployPageTest's 10 included). Rendered /tools/deploy/ as the operator from the test fixture and screenshotted the row in 15 themes (light, dark, gloss, glossdark, engagify, spearmint, chicago, bubblegum, midnight, word97, arena, console, zalgo, lcd, vapor): the chip reads in each. Most themes draw it in their `--status-ok` green; Midnight and Word97 draw every chip as their own grey box, and Arena's `--status-ok` is grey, so there it stands out by its outline rather than by colour. That is how Approved already looks in those themes. Full suite not run. Not checked on the live Deploy page (needs the operator's session).

## Outcome

Delivered as planned. PF-20261111-F22 moves to `blocked`/`locally-verified` until deployed and seen by the maintainer. Implementation commit: see PR.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
