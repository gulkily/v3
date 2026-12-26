# Contributing

New here? The easiest way to contribute is to hand a ZenMemes thread to a coding
agent; see [Contribute with an agent](docs/contribute_with_an_agent.md). The rules
below are the project requirements that you and your agent follow.

## Human-readable formats

Canonical records and files intended for people to read or edit must use the
project's `Key: value` headers and plain-text body, not JSON. Apply this to source
views, human-facing exports, and editable configuration; keep multiline content
readable rather than embedding escaped strings. Existing JSON is migration debt,
not precedent for new formats.

JSON is appropriate for machine APIs/protocols, explicit `--json` output, and
internal caches or state. A human-facing exception requires explicit maintainer
approval. Document canonical formats in `docs/specs/`; format changes must
preserve signed bytes and trust decisions and explicitly define existing-record handling.
Track outstanding conversions in [the format audit](docs/plans/human_readable_formats_checklist.md).

## UI copy and verification

Remove explanations that repeat controls, visible results, or other feedback.
Review shared templates and browser/server messages together so removed copy
does not return through another source. Hide empty status elements and omit
routine success notices when the result already communicates success. Keep
pending, partial, and failure feedback when users need it to decide what to do.

Keep material access, privacy, and data-loss consequences beside the relevant
decision, with actionable recovery. Use contextual help only for information
the interface cannot convey, and make it accessible without hover. Preserving
a warning does not by itself require adding a confirmation step; preserve the
existing interaction unless changing it is part of the requested work.

Pages must look final on first paint. Do not add UI that appears, disappears,
resizes, or changes caption after load because data arrives late; remove such
changes where you find them. Decide viewer-specific UI before first paint in the
client, from locally available state (cookies, browser storage), so server HTML
stays identical for every viewer and shared/high-traffic pages remain fully
static. Do not add server work or cookies just to personalize markup. An in-place
update after paint is acceptable only when the client learns of a real state
change during the visit, such as sign-in, sign-out, identity switch, or approval
gained or revoked. One exception, by the maintainer's choice: the
[loading label](docs/concepts/loading_indicator.md), which sits over the page and
moves nothing.

Keep optional technical details collapsed using the shared
[progressive disclosure guidance](docs/reference/progressive_disclosure.md).
Keep primary information, essential warnings, and recovery actions visible.

Before marking a UI change complete:

- Check the rendered flow on phone and desktop in the relevant initial,
  loaded, empty, success, failure, and expanded states. Include affected shared
  views and themes, and confirm the main action remains easy to find.
- Check page overflow after real content loads, including long values,
  pagination, and expanded details. Wide tables should scroll within their
  containers. Check that initialization does not shift primary actions.
- Update affected copy assertions and run the relevant existing checks.
  Verify recovery and material consequences through the affected flow;
  source-text assertions alone do not establish that the UI works.
- Record what was verified, any limitations, and unresolved follow-ups in
  `docs/plans/ui_copy_audit_checklist.md` for copy cleanup, or the relevant
  implementation document for other UI work. Distinguish completed cleanup
  from unresolved layout or behavior issues.

## Error messages and diagnostics

Every failure a person or agent can see has two layers.

1. **The message**: one short, plain sentence saying what happened, plus the
   next step or recovery action. It stays visible. Keep it free of internals.
2. **Details**: a closed disclosure under the message, following the
   [progressive disclosure guidance](docs/reference/progressive_disclosure.md).
   It holds what someone needs to diagnose the failure without the device in
   hand:
   - the step that failed, named as in the code (for example `push subscribe`);
   - the error's name and message, or the HTTP status and the server's error
     text;
   - how long the step waited;
   - the relevant conditions: browser and OS version, installed app or browser
     tab, online state, permission state, signed in or not, the client or app
     version.

   Offer a Copy control for the details so they can be pasted to the operator
   or to an agent. Plain-text clients and APIs return the same two layers: the
   message plus a stable error code and the detail fields.

Never put secrets in the details: no private keys, session cookies, tokens,
full push endpoints or the content of private messages.

**Nothing waits forever.** Every network request, service-worker call and
browser API that can stall gets a time limit. When it runs out, the flow ends in
the failure state with the step named in the details. "Working…" or a spinner
always ends in success or a message.

**Keep the error.** Carry the original error object or response through to the
details. Don't replace it with a generic string partway up the chain, and
don't catch and ignore it.

**Report what the person can't.** When a flow mostly fails on other people's
devices, which the operator can't inspect, send the same details to the server
as a best-effort report the operator can read. Choose the mechanism in the
cycle that builds the flow.

**Verify the failure path.** Failure states are part of
[UI verification](#ui-copy-and-verification). Make each step fail or time out,
check the message, expand the details, and confirm they name the step.

## Tests

| Command | Runs | When |
| --- | --- | --- |
| `./v3 test` | the smoke set in `tests/smoke.txt` (about a minute) | quick check |
| `./v3 test --smoke FooTest Bar::testX` | smoke set plus the named classes or methods | during every task |
| `./v3 test FooTest` | only the named tests | iterating on one area |
| `./v3 fulltest` | the full suite on every core (`--all --jobs=<cores>`) | periodically, by the maintainer |
| `./v3 test --all` | the full suite in one process | when a parallel failure needs ruling out |

During a task, run the smoke set plus the tests covering what you changed (the classes for the code you touched and any area runner such as `./v3 agent-reply test-local`). Do not run or wait for `--all`; the maintainer runs it periodically and follows up on failures. Records, commits and PRs list what ran and state that the full suite was not run.

A new `tests/FooTest.php` runs without being added anywhere; the list in `tests/run.php` only fixes the order of the files it names. A test named on the command line must exist: an unknown class or method stops the run with `Test not found`.

`--jobs=N` works with any selection. Each worker is an ordinary runner process given whole classes or, for classes whose recorded time is long, chunks of their methods; the slowest work starts first, using durations kept in test history. Each worker gets its own temporary folder (`TMPDIR`, removed when the worker exits) and its own task queue, so workers never share a lock file or a queue heartbeat. Write tests so they can run at the same time as any other test: use a fresh temporary directory for anything a test writes, and keep a test's read-model database in its own directory rather than directly in the system temp folder, because the rebuild lock (`forum-rewrite.lock`) sits beside the database and would otherwise be shared with every other test doing the same, including serial runs in other checkouts.

The smoke set is curated, not derived from timings: each entry is a fast class (or method) covering a main path. Keep the whole set near one minute on a 2-core workspace. When you add a main path, add one fast test for it; when a smoke test gets slow, replace it with a faster one rather than growing the set. The runner fails if an entry no longer exists. Only a full `--all` run prunes test history.

### Browser tests

`tests/browser/` holds Playwright scripts (`.mjs` and `.cjs`) that `./v3 test` does not run. Run the ones covering a UI change by hand:

```bash
npm install                              # once per clone: installs playwright-core from package.json
node tests/browser/forte_activity_parity.mjs
```

- `playwright-core` brings no browser. Most scripts launch `/opt/google/chrome/chrome` and a few `/usr/bin/google-chrome`; set `CHROMIUM_PATH` to use another Chromium, for example the one a global Playwright install downloaded: `CHROMIUM_PATH=$(node -e "console.log(require('playwright').chromium.executablePath())")`.
- The scripts import `playwright-core` from the repository's own `node_modules`, so a global install alone is not enough (ES modules ignore `NODE_PATH`). Without `npm install`, a symlink `node_modules -> <global node_modules>` works; remove it afterwards.
- `loose_elements.mjs` checks that nothing on the main pages sits outside a card. It runs against this checkout's own local instance and seeds it; the first lines give the command.
- Most scripts build their own page (`page.route()`, `page.setContent()`) or start a PHP server themselves. A few, such as `docs_landing.mjs`, expect a running instance at an address read from an environment variable; the first lines of the script name it.

## Render definitions

Some templates are written once and compiled for both the server and the browser, so the device can draw the same rows from its own data ([concept](docs/concepts/render_definitions.md)). Each `templates/definitions/NAME.html` compiles to `templates/partials/NAME.php` and to `forumRender.definitions.NAME` in `public/assets/render/definitions.js`.

- Edit the definition and run `./v3 render-definitions`; commit the definition with both compiled files. `./v3 render-definitions --check` and `RenderDefinitionCompilerTest` fail on a stale or hand-edited compiled file.
- A row's HTML is deliberate: `RenderDefinitionsGoldenTest` compares rows with `tests/fixtures/render_definitions/`. For an intended change, rerun it with `V3_UPDATE_RENDER_GOLDEN=1` and review the diff. Add a fixture case for a new branch.
- Helpers are listed in `HelperRegistry`. A twinned helper exists in PHP (`Runtime` or a `TemplateRenderer` closure) and in `public/assets/render/helpers.js`; change both and keep `RenderDefinitionsParityTest` passing. Logic that leans on large server code (titles, Markdown, media embeds) stays server-only and is read with `server('key', ...)`.
- Keep the language small: add a feature only when a definition needs it.

## Feature flag presentation order

`FeatureFlagRegistry::PRESENTATION_ORDER` is the canonical UI order: Access and
identity, Authored content, Forum experience, Site rendering, Backups, Fastmod,
Agent replies, then LLM exchanges. The page uses `presentationGroups()` rather
than definition insertion order, labels, status or configuration source.

Every registered flag must appear exactly once in its assigned group. Append new
flags to that group's list by default; place dependent controls together immediately
after their parent (after existing siblings). Add new groups at the end unless an
explicit UI change approves another position. Reordering existing controls is an
intentional UI change, not a side effect of registering a flag. Search and status
filters must preserve this order. Keep the registry completeness/dependency and
rendered-order checks current; do not bypass them for new flags.

Give every new flag `releasedOn:` with the date it ships (`YYYY-MM-DD`). Feature
Flags opens with a "Recently released" list built from these dates, and
`FeatureFlagsBehaviorTest` fails for a flag without one.

## Operator CLI

Inspect comparable `v3` commands before designing a command. Use readable output
by default and `--json` for automation. Include actionable setup/recovery guidance,
keep top-level help current, and follow existing subcommand meanings: `cron`
prints installation instructions; `run` executes the scheduled worker. Verify
help, output modes and required next steps in the relevant implementation plan.

`./v3` instance arguments accept known names, bare hostnames (HTTPS by default)
and explicit HTTP(S) URLs through `InstanceSourceResolver`; use an explicit
`http://` URL for HTTP. Show the resolved repository path when a command reads
or changes canonical records. In the implementation record, name the comparable
command and explain intentional differences. Verify its real usage examples and
the reported checkout and data source before handoff.

## Private runtime configuration

Register new private-config/environment settings in `PrivateConfigSchema`, with
an explicit decision about inclusion in `templateDefaults()`. Template settings
are emitted automatically by the private-config writer; add dedicated comments
and examples when operators need guidance. Do not maintain a separate key list.
Verify creation and `private-config refresh-template` preserve every template
setting and existing custom values with `PrivateConfigCommandTest`; run the
schema and affected configuration-consumer checks as well.

## SQL inserts name their columns

Write `INSERT INTO t (a, b) VALUES (?, ?)`, never `INSERT INTO t VALUES (?, ?)`. The same goes for `REPLACE INTO` and `INSERT ... SELECT`, and for inserts inside triggers. The rule covers test fixtures too. An insert without a column list breaks as soon as its table gains a column. That makes a rollback to older code fail, and it makes newer code fail against a table it hasn't migrated yet.

For the same reason, add a column to a SQLite store outside the read model only with a default (or as nullable), so code that doesn't know the column can still insert. A stored trigger keeps its old text, so a migration that changes a table a trigger writes to must recreate that trigger.

`SqlInsertColumnsTest` enforces the first rule across `src/` and `scripts/`, with no exceptions.

## Read-model schema changes

`state/cache/post_index.sqlite3` is a disposable derived read model, rebuilt
from canonical records by `ReadModelBuilder`. A schema change is any change
to its core tables, columns, indexes, constraints, or a query that depends on
one of them.

The procedure below is how to make a justified schema change. It is not
permission to make one.

### Justify new storage

Before adding a column, table or index, check what the read model already holds
and use it. The plan must name the existing tables and fields checked and say why
none of them can serve. A column for a single attribute or a single tag is not
allowed when tag data (`posts.post_tags_json`, `viewer_tags`) can answer the
question. Read it from there instead, even if the query is a little longer. The
cost of a column is paid in every rebuild path (`ReadModelBuilder`, the incremental
updater, scoped updates) and in every future reader of the schema.

### Make it visible

A schema change must never ride inside another approval:

- Plans: every Step 1 option and every Step 3 plan or one-shot record has a
  `Storage changes:` line near the top. It says `none`, or names each table,
  column and index added, changed or removed, in a `⚠ READ-MODEL SCHEMA CHANGE`
  callout. The message asking for approval repeats it.
- Implementation: a storage change that differs from the approved plan,
  including an extra column or index, stops dependent work until it is approved
  again. Recording it in the summary afterward is not enough.
- Commits and pull requests: the PR title starts with `⚠ Schema N:` (the new
  version), and the PR body and commit message open with a callout naming the
  storage change and saying that deployed sites rebuild.

### Required in the same change set

When making a read-model schema change, the same change set must:

1. Increment `ReadModelMetadata::SCHEMA_VERSION`. Always move forward, including
   when reverting a schema change.
2. Update `docs/specs/read_model_schema_v1.md` with a `## Version N` section
   whose `Fingerprint:` line is the new `ReadModelSchema::fingerprint()`.
   `ReadModelSchemaVersionTest` fails until both exist.
3. Add or update a regression test that starts with the prior schema version
   and verifies that normal application startup rebuilds the read model before
   the changed query runs.
4. Verify `./v3 rebuild` and the affected normal UI or API flow.

Do not rely on a repository-head change to rebuild deployed read models: the
canonical-record repository and application code can be deployed separately.

## Third-party dependencies and copied code

Prefer existing project code and supported platform facilities. Before adding or
updating any external library, framework, plugin, asset, copied source, generated
vendor tree, package-manager manifest/lock or externally hosted runtime component,
disclose the exact proposed change and obtain explicit user approval for that
dependency change. This covers runtime, build and development dependencies, direct
and transitive packages, and delivery through downloads, CDNs, subtrees or submodules.

Present component names, versions, full resolved transitive additions/changes,
purpose, origin, licenses, delivery method, affected paths, approximate size/file
count, maintenance obligations, and a dependency-free alternative or reduced scope.
A formatting/functionality request, generic Approved Step N, successful tests,
permissive license or instruction to reuse components does not substitute for this
approval. Explicit dependency approval may accompany a step approval; record its
scope in the plan and carry it forward without asking again for the same approved
action. A changed dependency tree or delivery method requires renewed approval for
that change. Existing approved dependencies may be used within their approved scope;
their presence does not authorize additional packages or upgrades.

A pack that an operator installs, such as a [site pack](docs/reference/site_pack.md)'s
fonts or a [toy pack](docs/reference/toy_pack.md)'s code, brings its own components and
licences and is not a v3 dependency. Copying any of it into this repository is.

Research may inspect metadata and run disposable evaluations outside the repository
using existing approved tools. Do not copy or install an evaluated component into
the repository, load it into the application, commit it or publish it until approved.
Temporary evaluations must not alter project manifests, locks or generated artifacts.

Before completion, compare actual file/manifest/lock changes against the approved
inventory and report the dependency delta, including zero. With Railspike, include
the inventory and explicit approval record in the approved planning artifact; do not
leave the decision solely in linked evaluation notes.

## Pagination

For new bounded lists, use the shared page-number controls (`?page=N`, `?with=<ID>`)
described in [Implementing pagination](docs/reference/pagination.md). Recent is
the worked example. Keep each list's query/access rules separate; existing list
migrations require their own scoped review. Forte retains its append behavior.
