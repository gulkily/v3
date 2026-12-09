# Fresh install checklist

Coordination record for a fresh v3 install that is good out of the box: a new `./v3 start` opens on a page meant for someone who just installed v3, with welcoming first content, an easy way to become the first operator, and no ZenMemes material. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by the maintainer on 2026-12-01. Approver: the maintainer; no delegation.

Started from [plain_default_site](plain_default_site/plain_default_site_step4_implementation_summary.md) (accepted 2026-12-01). Record of this checklist's creation: [fresh_install_epic](fresh_install_epic/fresh_install_epic_one_shot.md).

## Resume here

Next: item 1 `fresh_install_first_page` waits for "Approved Step 2". [Step 1](fresh_install_first_page/fresh_install_first_page_step1_solution_assessment.md) was approved on 2026-12-09: Option B, a welcome page at `/` while the copy is fresh; the Local development page moves to `/local/` only; "Go to the board" stores nothing. The [Step 2 draft](fresh_install_first_page/fresh_install_first_page_step2_feature_description.md) is pushed on branch `feat/fresh-install-first-page` (from `edf2e45`) as a draft commit. Its "Fit with basic-first item 8" requirement keeps the welcome readable before styling. Last session: 2026-12-09.

## Reuse inventory

Read at `71ff272`; re-checked for item 1 at `edf2e45` (no entries changed; `getting_started_links.php` is now shared by `/start/` and `/local/`, and Tools has a Developer group). Each item re-checks its own part before planning.

- `src/ForumRewrite/Http/LocalDevelopmentPageController.php` with `LocalDevelopmentImport` and `LocalDevelopmentRemote`: the local development page that replaces `/` on a local server, including "Import public content" and its status card.
- `src/ForumRewrite/SiteProfileRegistry.php`: the `plain` default profile; `gettingStarted` (the `/start/` page) and `tour` flags as the pattern for per-profile pages.
- `resources/local_seed/` and `LocalRepositoryBootstrap`: what a new install's repository starts with (one demo thread "Hello world", a reply, a demo operator key).
- `resources/known_instances.txt`: import sources offered locally (zenmemes.com for now; meant to grow into a list of common providers).
- Approval: `./v3 approval seed` and `./v3 approval approve`, `ApprovalRootSuggestions` (`./v3 approval suggest-roots`), the one-click local trust from `local_pull_simple`, and `TestingSelfApproval` (test-only marker; not a model for production).
- `ProfilePresentationContent`: plain's short About copy.
- [Basic-first checklist](basic_first_checklist.md) item 8: the first visit as a signal test page; overlaps item 1 here.

## Items

Estimates are whole-cycle projections and are never summed. Mode leans are plans, not authorization.

- [ ] **1. `fresh_install_first_page`** (staged) — a fresh `./v3 start` opens on a page chosen for someone who just installed v3; the local development page stays reachable for development work. PF-20261130-F10.
  - Why staged: which page, and how it relates to basic-first's signal page, is the maintainer's choice.
  - Status: Step 1 approved 2026-12-09 (Option B, estimate 0.6); Step 2 written, approval pending.
- [ ] **2. `first_root_bootstrap`** (staged) — on a fresh local install, the first person makes their browser key a root key from the page in a click or two, without importing content first. PF-20261130-F09.
  - Why staged: what proves "first person" on a local install, and how it differs from a public server, needs a decision. Likely lives on item 1's page.
  - Status: not started.
- [ ] **3. `seed_first_post`** (one-shot) — the seeded first post says more than "hello world", for example a prayer most people can relate to; text chosen with the maintainer. PF-20261130-F08.
  - Status: not started.
- MVP line: items 1–3.
- [ ] **4. `site_packs`** (staged; estimate 1.60 at plain_default_site Step 1, Option B) — per-site folders, so a default checkout carries only `plain` and ZenMemes material (including `/favicon.ico`'s ensō) lives in its own pack.
  - Status: saved for a later round on 2026-11-30.

## Decisions so far

- `plain` keeps its name for now; `default` and `stark` were considered (2026-11-30).
- zenmemes.com stays offered as the import source on the local page; the list should grow into common providers (2026-11-30).
- Plain has no tour; Engagify stays in plain for now, though the maintainer questions it (2026-11-30).

## Open questions

1. Does Engagify stay permitted in plain? (item 4, or sooner)
2. ~~Which first page: the board, a welcome page, or basic-first's signal page? (item 1)~~ Answered 2026-12-09: a welcome page while the copy is fresh (Step 1 Option B).

## Later, not planned

- Grow `known_instances.txt` into a pre-provided list of common providers.
- PF-20261130-F11: improve same-author collapsing (not a fresh-install item; listed so it isn't lost).
