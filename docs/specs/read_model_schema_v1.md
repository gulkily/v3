# Read-Model SQLite Schema Reference

This documents the actual current table/column structure of the primary
SQLite database, as a living reference (not a feature-history narrative like
`docs/plans/php_incremental_read_model_write_slices_v1.md`, which describes
*how* incremental updates were built, not what the schema currently is).

If this drifts from the code, the code wins — regenerate this from
`ReadModelBuilder::createSchema()` and the individual store classes listed
below rather than trusting this file blindly.

## Where it lives

The default path is `state/cache/post_index.sqlite3`, overridable via
`FORUM_DATABASE_PATH`. It's a derived artifact: fully disposable and rebuilt
from canonical repository records (`ReadModelBuilder`, `./v3 rebuild`) or
updated incrementally on writes (`IncrementalReadModelUpdater`). See
`docs/specs/php_forum_rewrite_spec_v1.md` §6 for the design principles
behind this layer.

## Schema-change contract

Version 59 removes `posts.agent_declared`, `posts.agent_tagged` and the
`posts_agent_declared_idx` index that version 58 added (agent opt-out, reverted);
the tables are otherwise version 57's. Prior-version startup rebuild is required.

Version 57 adds nullable `threads.event_end_time` from the root's `Event-End-Time`;
prior-version startup rebuild is required.

Version 56 adds `posts.ported_from`, `ported_author`, `ported_created_at` and
`ported_by`, from a ported post's `Ported-*` headers ([ported thread](../concepts/ported_thread.md));
prior-version startup rebuild is required.

Version 55 adds `posts.resolution_state`, `resolution_set_at` and `resolution_set_by`
(tag unlocks); prior-version startup rebuild is required.

Version 54 adds `threads.event_when`, the root's `Event-When` phrase; prior-version
startup rebuild is required.

Version 53 removes the Codex handoff Activity view (`codex_handoff`) and its
`activity_counts` row; prior-version startup rebuild is required.

Version 52 adds `posts.theme`, the post's hidden `Theme:` header, so a thread page can
find its own theme without reading record files; prior-version startup rebuild is required.
The feature branch used version 51 locally; main's 51 (Inbox's `posts_parent_idx`) is
retained, and integration advances to 52 so either lineage rebuilds before the column is read.

Version 47 adds the board thread search query without changing tables; see
[Version 47](#version-47--board-thread-search).

Version 46 adds `threads.subject_author_identity_id` (who set the effective
title through a `title:` reply, null for the root's own or a system-fetched
subject) and `viewer_tags.eligible` (0, 1 or 2: not counted, counted in claimed totals,
also counted in verified totals). Thread titles now derive from [thread-subject records](thread_subject_record_v1.md)
with latest-authored-wins precedence; prior-version startup rebuild is required.
The feature branch used version 44 locally; main's 44 (key retirement) and 45
(post body format) are retained, and integration advances to 46 so either
lineage rebuilds before the new columns are read.

When changing a core read-model table, column, index, constraint, or a query
that requires one, increment `ReadModelMetadata::SCHEMA_VERSION` in the same
change. Application startup uses that version to identify an incompatible
derived database and rebuild it before queries run. Also update this reference
and add a regression test for startup from the prior schema version. See
[`CONTRIBUTING.md`](../../CONTRIBUTING.md) for the complete contributor
checklist.

Adding a **table** needs only its `CREATE TABLE` statement in
`ReadModelSchema::statements()`: the rebuild drop step
(`ReadModelBuilder::dropSchema()`) derives the tables to drop from
`ReadModelSchema::tableNames()` (parsed from those statements), so a new table is
dropped-and-recreated on in-place rebuild automatically — there is no separate
drop list to keep in sync. Shared schema helpers must emit plain `CREATE TABLE` for this read-model path, rather than `CREATE TABLE IF NOT EXISTS`, so the table-name parser includes their tables. (A forgotten entry previously caused in-place rebuilds
to fail with `table <name> already exists`.) Indexes need no drop step; dropping
a table drops its indexes. Read-model tables declare no foreign keys, so drop
order is immaterial.

## Core read-model tables

Version 38 adds bulk root/content matching for score-derived effective tags. It changes the core-dependent read query, not persistent table shape; startup rebuilds prior identities before that query. Private scores remain on a separate read-only connection and only public labels enter temporary request-local state.

Version 37 combines stored activity evidence and projections with verified-attribution columns. Startup rebuilds prior schemas before either activity reader queries the combined shape.

Version 36 bounds signature lookups to pending evidence sources and batches index-time commit file reads; prior-version startup rebuild is covered before serving either reader.

Version 35 switches Forte initial/selected/compatibility details and category/commit counts to stored projections. RSS and full commit inspection retain their independent contracts; older schema startup rebuilds before the changed queries.

Version 34 switches standard Activity to the indexed-evidence read contract; startup rebuilds prior versions before rendering it.

Version 33 adds `activity_counts` (view, total, without_profile_names) and
`activity_local_state` (singleton, events, revision). SQL triggers maintain counts
on every Activity writer and target-post visibility change, plus commit totals.
Local-event mutations advance a cursor token transactionally; canonical-only
changes do not. Standard paging reads that token instead of hashing local history.
Activity indexes cover the standard date/coalesced-key order and Forte date,
kind and label/action-key/id orders. Schema-32 startup rebuild is required.

Version 32 adds compact `activity.evidence_json`: an internal tuple of signature path/status and relevant-file tuples (path, status, previous path, role, signer, key path, key status, optional false for an unavailable link). No rendered HTML, deleted prose or full commit manifests are stored. NULL means indexing is incomplete; a partial pending index and source-field triggers mark affected evidence for write-time refresh. Source-less events receive explicit empty evidence. Startup rebuilds version 31 before querying the new projection.

Version 31 adds the public identity-history query contract (no new tables):
counts and bounded histories select authored posts by exact identity, excluding
hidden, retracted, identity/bootstrap-board and scripture-expansion rows. Thread histories
add authored-root and visible thread requirements. Counts use the same predicate
as the corresponding history. Approval and username do not establish authorship.
Startup rebuilds version 30 read models before these queries run.

Defined in `src/ForumRewrite/ReadModel/ReadModelBuilder.php`'s
`createSchema()`. Fully rebuilt (not incrementally patched) on every
`ReadModelBuilder::build()` run.

### `metadata`

Single-row-per-key bookkeeping about the last rebuild.

| Column | Type | Notes |
| --- | --- | --- |
| `key` | TEXT PK | e.g. `schema_version`, `schema_fingerprint`, `repository_root`, `repository_head`, `rebuilt_at`, `rebuild_reason`, `thread_label_invalid_count`, `verified_attribution_enabled`, `attribution_cutoff_at` |
| `value` | TEXT | |

### `posts`

One row per canonical post record (both thread roots and replies).

Schema 27 adds `posts_author_identity_idx (author_identity_id)`. Together with
the primary-key index on `post_id`, it supports the identity-link predicate
`post_id = :bootstrap_post_id OR author_identity_id = :author_identity_id`
using SQLite's multi-index OR plan, retaining single-update semantics when a
row matches both branches. Normal startup rebuilds schema-26 and older models.

| Column | Type | Notes |
| --- | --- | --- |
| `post_id` | TEXT PK | |
| `created_at` | TEXT | |
| `thread_id` | TEXT | |
| `parent_id` | TEXT NULL | null for thread-root posts |
| `subject` | TEXT NULL | |
| `body` | TEXT | |
| `board_tags_json` | TEXT | JSON array |
| `thread_type` | TEXT NULL | |
| `agent_response_json` | TEXT NULL | Optional canonical response kind, source/version, and expansion parent/version; introduced in schema 18. |
| `body_format` | TEXT NULL | `Body-Format` header or the latest post format record; null renders as plain (schema 45) |
| `theme` | TEXT NULL | the post's `Theme:` header, a theme name or `none`; null on retraction. The thread page's theme is derived on read from this and `theme:` lines (schema 52) |
| `author_identity_id` | TEXT NULL | |
| `author_profile_slug` | TEXT NULL | |
| `author_label` | TEXT | default `'guest'` |
| `post_tags_json` | TEXT | JSON array, default `'[]'` |
| `resolution_state` | TEXT NULL | `resolved` or `closed` from the latest exclusive tagset mark by an approved key; null when open or unmarked (schema 55) |
| `resolution_set_at` | TEXT NULL | that mark's Action-At, or Created-At when absent; also set by a counted `open` mark |
| `resolution_set_by` | TEXT NULL | identity ID of the key behind that mark |
| `post_score_total` | INTEGER | default 0; effective: the claimed or verified value, chosen by the verified attribution flag |
| `approved_flag_count` | INTEGER | default 0; effective, as `post_score_total` |
| `attribution_verified` | INTEGER | default 1; 0 when the post names an identity but is neither signed by it nor created before the attribution cutoff (schema 31) |
| `attribution_counted` | INTEGER | default 1; effective: `attribution_verified` with the verified attribution flag on, else 1. Profile lists and counts include only counted posts (schema 31) |
| `claimed_post_score_total` | INTEGER | default 0; every scored tag naming an approved member (schema 31) |
| `verified_post_score_total` | INTEGER | default 0; unsigned tags count only before the attribution cutoff (schema 31) |
| `claimed_approved_flag_count` | INTEGER | default 0 (schema 31) |
| `verified_approved_flag_count` | INTEGER | default 0 (schema 31) |
| `is_hidden` | INTEGER | default 0; moderation flag |
| `hidden_reason` | TEXT NULL | |
| `retracted_at` | TEXT NULL | accepted retraction timestamp |
| `retraction_class` | TEXT NULL | author or operator authorization classification for an effective retraction |
| `retraction_attribution` | TEXT NULL | accepted display attribution: author or operator, independent of authorization |
| `ported_from` | TEXT NULL | `Ported-From`: the original's address on its source site; null when not ported or retracted (schema 56) |
| `ported_author` | TEXT NULL | `Ported-Author`: the name on the source site, never a ZenMemes username |
| `ported_created_at` | TEXT NULL | `Ported-Created-At`: when it was posted on the source site |
| `ported_by` | TEXT NULL | `Ported-By`: identity ID of the member who ported it |
| `sequence_number` | INTEGER | |

Indexes: `posts_thread_sequence_idx (thread_id, sequence_number)` backing the
per-thread reply query (`ORDER BY sequence_number`); `posts_author_identity_idx
(author_identity_id)` backing the `profiles` identity join used by the board and
reply queries. Added in schema version 26. `posts_parent_idx (parent_id)` backs
Inbox's replies-to-me lookup; added in schema version 51.

### `threads`

One row per thread (keyed by its root post).

| Column | Type | Notes |
| --- | --- | --- |
| `root_post_id` | TEXT PK | |
| `root_post_created_at` | TEXT | |
| `last_activity_at` | TEXT | |
| `subject` | TEXT NULL | effective title: latest active authored subject record, else the root's own `Subject`, else the earliest system subject record (schema 46) |
| `subject_author_identity_id` | TEXT NULL | identity that set the effective title through a `title:` reply; null otherwise (schema 46) |
| `body_preview` | TEXT | |
| `reply_count` | INTEGER | |
| `last_post_id` | TEXT | |
| `board_tags_json` | TEXT | JSON array |
| `thread_labels_json` | TEXT | JSON array |
| `score_total` | INTEGER | default 0; effective: the claimed or verified value, chosen by the verified attribution flag |
| `claimed_score_total` | INTEGER | default 0; every scored label naming an approved member (schema 31) |
| `verified_score_total` | INTEGER | default 0; unsigned labels count only before the attribution cutoff (schema 31) |
| `vote_count` | INTEGER | default 0; distinct upvote/downvote events |
| `event_date` | TEXT NULL | root `Event-Date`, `YYYY-MM-DD`; null when the thread is not an event or the root is retracted |
| `event_end_date` | TEXT NULL | root `Event-End-Date`, the inclusive last day; null for a one-day event (schema 49) |
| `event_time` | TEXT NULL | root `Event-Time`, `HH:MM` |
| `event_when` | TEXT NULL | root `Event-When`, the poster's own words for when the event happens; null without the header or when the root is retracted (schema 54) |
| `event_end_time` | TEXT NULL | root `Event-End-Time` in HH:MM; null without the header or when the root is retracted (schema 57) |
| `event_location` | TEXT NULL | root `Event-Location` |
| `event_link` | TEXT NULL | root `Event-Link` |
| `retracted_at` | TEXT NULL | root retraction timestamp |
| `retraction_class` | TEXT NULL | root author/operator authorization classification |
| `retraction_attribution` | TEXT NULL | root accepted display attribution |

Index: `threads_last_activity_idx (last_activity_at DESC, root_post_id DESC)`
backing the board/tags/RSS listing sort. Added in schema version 26.

### `profiles`

Schema 28 changes identity-registration derived-state writes to update profile
approval/attribution/count fields only when their values differ. Comparisons are
NULL-safe (`IS NOT`), and the updater retains the changed profile identities for
targeted downstream work. No columns or indexes change; the version increment
and prior-schema startup check accompany this core query change.

One row per identity with a bootstrapped profile.

| Column | Type | Notes |
| --- | --- | --- |
| `identity_id` | TEXT PK | |
| `profile_slug` | TEXT UNIQUE | |
| `username` | TEXT | |
| `username_token` | TEXT | |
| `fallback_label` | TEXT | |
| `signer_fingerprint` | TEXT | |
| `bootstrap_post_id` | TEXT | |
| `bootstrap_thread_id` | TEXT | |
| `public_key` | TEXT | |
| `is_approved` | INTEGER | default 0 |
| `approved_by_identity_id` | TEXT NULL | |
| `approved_by_profile_slug` | TEXT NULL | |
| `approved_by_label` | TEXT NULL | |
| `post_count` | INTEGER | default 0; effective: claimed or verified, chosen by the verified attribution flag |
| `thread_count` | INTEGER | default 0; effective, as `post_count` |
| `claimed_post_count` | INTEGER | default 0; every post naming the identity, plus its bootstrap post (schema 31) |
| `verified_post_count` | INTEGER | default 0; only posts with `attribution_verified = 1`, plus its bootstrap post (schema 31) |
| `claimed_thread_count` | INTEGER | default 0 (schema 31) |
| `verified_thread_count` | INTEGER | default 0 (schema 31) |

### `username_routes`

Username-token → identity lookup (username bootstrap route resolution).

| Column | Type | Notes |
| --- | --- | --- |
| `username_token` | TEXT PK | |
| `identity_id` | TEXT | |

### `instance_public`

Singleton row for the project-info/instance page.

| Column | Type | Notes |
| --- | --- | --- |
| `singleton` | INTEGER PK | `CHECK (singleton = 1)` |
| `instance_name` | TEXT | |
| `admin_name` | TEXT | |
| `admin_contact` | TEXT | |
| `retention_policy` | TEXT | |
| `install_date` | TEXT | |
| `body` | TEXT | |

### `activity`

Feed of indexed activity entries (see `docs/specs/php_forum_rewrite_spec_v1.md`
§11 and `ActivityService::normalizeActivityView()` for the `all`/`content`/
`identity`/`bootstrap`/`approval`/`commits` view filter this backs).

| Column | Type | Notes |
| --- | --- | --- |
| `id` | INTEGER PK AUTOINCREMENT | |
| `created_at` | TEXT | |
| `kind` | TEXT | |
| `record_family` | TEXT | default `'post'` |
| `action_key` | TEXT NULL | |
| `post_id` | TEXT NULL | |
| `thread_id` | TEXT NULL | |
| `label` | TEXT | |
| `board_tags_json` | TEXT | JSON array |
| `author_identity_id` | TEXT NULL | |
| `author_profile_slug` | TEXT NULL | |
| `author_username_token` | TEXT NULL | |
| `author_label` | TEXT | |
| `author_is_approved` | INTEGER | default 0 |
| `source_path` | TEXT NULL | |
| `source_commit_sha` | TEXT NULL | |
| `evidence_json` | TEXT NULL | Internal compact tuple; NULL means unavailable/pending, explicit empty evidence for source-less events |
| `attribution_verified` | INTEGER | default 1; for post, label and reaction rows naming an identity: whether the underlying record counts under verified attribution (schema 31) |
| `attribution_counted` | INTEGER | default 1; effective, as on `posts`. With 0 the author renders unlinked with `(unsigned)` (schema 31) |

Indexes: `activity_recent_idx (created_at DESC, post_id DESC, id DESC)`,
`activity_post_id_idx (post_id)`, `activity_action_key_idx (action_key)`,
`activity_author_identity_idx (author_identity_id)` (schema 26). The author
index supports identity-specific attribution/approval updates without scanning
all activity rows for each profile. Schema-25 databases are rebuilt at normal
startup before serving the current application; this index is also present in
manual rebuilds and candidate databases.

Schema 29 limits registration activity refresh to the newly linked identity
and profiles whose derived state changed. Attribution updates use NULL-safe
changed-value comparisons and the computed approval state for those profiles;
they no longer refresh every profile's activity. Normal startup rebuilds older
derived models before the changed query path runs. Table/index shapes are
unchanged from schema 27.

Additional indexes: `activity_pending_evidence_idx (source_commit_sha) WHERE evidence_json IS NULL`,
`activity_page_idx (created_at DESC, COALESCE(action_key, 'local:' || id) DESC)`,
`activity_date_key_idx (created_at, action_key, id)`, `activity_kind_key_idx (kind, action_key, id)`,
`activity_label_key_idx (label, action_key, id)`.

### `activity_counts`

| Column | Type | Notes |
| --- | --- | --- |
| `view` | TEXT PK | all/content/identity/bootstrap/approval/security/commits, plus one row per single-kind view in `ActivityService::KIND_VIEWS` (schema 50) |
| `total` | INTEGER NOT NULL | Including profile-name events |
| `without_profile_names` | INTEGER NOT NULL | Excluding profile-name events |

Transactional Activity insert/delete/update triggers maintain both variants.
Target-post insert/delete/visibility changes adjust only affected content events;
commit insert/delete triggers maintain commit totals. Security count reads still
require live authorization. Internal tag membership preserves prior SQL/PHP semantics.

### `activity_local_state`

| Column | Type | Notes |
| --- | --- | --- |
| `singleton` | INTEGER PK | One row, id 1 |
| `events` | INTEGER NOT NULL | Number of source-less NULL-action-key events |
| `revision` | TEXT NOT NULL | Random token replaced on local-event mutation |

No local events means an empty revision. Activity pages by number since
2026-11-07 and no longer reads this revision; canonical-only changes leave it
alone. All maintenance is
inside the original mutation transaction.

### `commits`

Indexed git commit metadata, backing the `commits` activity view.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | INTEGER PK AUTOINCREMENT | |
| `sha` | TEXT UNIQUE | |
| `author_name` | TEXT | |
| `author_email` | TEXT | |
| `committed_at` | TEXT | |
| `subject` | TEXT | |
| `file_count` | INTEGER | |

Index: `commits_committed_at_idx (committed_at DESC, id DESC)`.

## Agent/workflow tables sharing the same database file

These live in the same SQLite file as the tables above (each store opens it
via the same lazy `$this->pdo()` factory as the read model — see
`PostWorkflowService`), but unlike the core tables, they're written directly
by request handling and are **not** rebuilt by `ReadModelBuilder`; each store
creates its own table with `CREATE TABLE IF NOT EXISTS` on first use.

### `post_analyses`

Defined in `src/ForumRewrite/Analysis/SqlitePostAnalysisStore.php`. Cached
LLM analysis results per post/content-hash.

Key columns: `post_id`, `content_hash` (composite PK), `status`,
`requested_at`, `completed_at`, `provider`, `provider_model`,
`provider_request_id`, `post_summary`, `moderation_json`, `engagement_json`,
`quality_json`, `respondability_json`, `related_content_json`,
`related_content_assessment_json`, `raw_response_json`, `failure_code`,
`failure_message`, `retry_after`.

### `post_unicode_risks`

Defined in `src/ForumRewrite/Analysis/SqliteUnicodeRiskStore.php`. Unicode
risk-detection results per post/content-hash.

Key columns: `post_id`, `content_hash` (composite PK), `schema_version`,
`status`, `deterministic_facts_json`, `llm_review_json`, `failure_message`,
`created_at`, `updated_at`. Index: `idx_post_unicode_risks_status (status,
updated_at)`.

### `post_generated_responses`

Defined in `src/ForumRewrite/Agent/SqliteAgentReplyGenerationStore.php`.
Tracks generated `reply-agent` responses per target post/content-hash — see
`docs/specs/agent_reply_one_step_analyze_publish_contract_v1.md` for the
state machine this drives.

Key columns: `id` (PK), `target_post_id`, `target_content_hash`,
`analysis_hash`, `status`, `requested_at`, `completed_at`, `provider`,
`provider_model`, `provider_request_id`, `response_text`, `response_style`,
`response_intent`, `agent_identity_id`, `agent_profile_slug`,
`agent_post_id`, `posted_at`, `failure_code`, `failure_message`,
`retry_after`, `request_context_json`, `raw_response_json`. Unique on
`(target_post_id, target_content_hash)`.

## Adjacent, separate SQLite databases

Not part of `post_index.sqlite3` — each opens its own file, so a query
against the read-model database won't see these:

- **Activity commit-manifest cache** —
  `state/cache/activity_commit_manifest_cache.sqlite3` (sibling of the read
  model, same directory). One table, `activity_commit_manifests`
  (`commit_sha` PK, `files_json`, `cached_at`) — defined in
  `src/ForumRewrite/Activity/SqliteActivityCommitManifestCache.php`.
- **LLM exchange log** — path from `LlmExchangeDatabaseConfig` (private
  config-driven, not under `state/`). One table, `llm_exchanges` — defined
  in `src/ForumRewrite/Llm/LlmExchangeRecorder.php`.
- **Task queue** — path from `TaskQueueDatabaseConfig`. One table,
  `internal_tasks` — defined in
  `src/ForumRewrite/TaskQueue/SqliteTaskQueueStore.php`; see the
  `./v3 task-queue` section of `docs/reference/v3_cli.md`.

These three are small enough that this section plus their source files is
sufficient; they don't warrant their own schema sections here.

## `reaction_signatures` (schema version 17)

One row per thread-label or post-reaction file, including repeated labels absent
from the activity reducer. Full rebuild and incremental family writes refresh
this derived evidence index. Signature status does not replace target validation
or imply every vote in an aggregate is verified.

| Column | Type | Meaning |
| --- | --- | --- |
| `source_path` | TEXT PK | Canonical record path |
| `author_identity_id` | TEXT NULL | Claimed author |
| `signature_status` | TEXT NOT NULL | `verified`, `unsigned`, or `invalid` |

Metadata also includes `post_reaction_invalid_count`, parallel to
`thread_label_invalid_count`. A missing signer key makes a supplied signature
invalid, never unsigned. Raw source bytes are unchanged; current-source responses
expose `X-Forum-Signature-Status`, and activity source metadata shows the status.

## Verified attribution (schema version 31)

Threads and posts keep two sets of approved-member totals. Claimed totals count
every scored label or tag naming an approved member, as before. Verified totals
count it only when its record is signed by that member, or was created (server
`Created-At`, never `Action-At`) before the attribution cutoff; see
[Attribution Cutoff Record V1](attribution_cutoff_record_v1.md). Imported score
seeds count in both. A label written in a post's body follows that post's
signature when its content-bound source is proven. Posts carry the same rule in
`attribution_verified`, and profiles keep claimed and verified post and thread
counts. The effective columns (`score_total`, `post_score_total`,
`approved_flag_count`, `is_hidden`, `hidden_reason`, `attribution_counted`,
posts' `author_profile_slug`, profiles' `post_count` and `thread_count`) copy one
set, chosen by the
`FORUM_VERIFIED_ATTRIBUTION` flag, so turning the flag on or off swaps them in
place without a rebuild. Metadata `verified_attribution_enabled` records the set
in use and `attribution_cutoff_at` the cutoff the verified totals were derived
with; startup swaps the set if the flag changed outside the repository, and a
change of cutoff rebuilds. `vote_count` is unchanged by the flag. Startup
rebuilds a version 30 cache before serving queries that use the new columns.
Activity rows for posts, labels and reactions carry the same markers, so an
uncounted item renders its claimed name unlinked with `(unsigned)` in cards,
Activity and record details.

Signature checks behind these markers are saved in `signature_checks.sqlite3`
beside the read model, outside its schema, so rebuilds and later requests do
not run GPG again for the same record. Each row is a SHA-256 of the record,
signature, public key and fingerprint; only successful checks are kept. The
file is derived and safe to delete, and an unusable file falls back to running
GPG.

## Operator retraction attribution

Schema version 18 adds nullable `retraction_class` to `posts` and `threads`.
It is `author` or `operator` for an effective retraction and null otherwise.
The root classification is copied into the thread row for paned views.
Target, actor, signature, timestamp, and operator acceptance authority remain
canonical evidence; this column is derived presentation metadata. Startup
rebuilds a version 17 cache before executing queries using the new column.


## Account retraction attribution (schema version 19)

Nullable `retraction_attribution` on `posts` and `threads` separates displayed
account authorship from `retraction_class`, which continues to reflect signed
author/operator authorization. Both are null for unretracted posts. Startup
rebuilds version 18 caches before queries use the new field.

New retractions retain a separate [text acceptance receipt](post_retraction_record_v1.md)
with `Retraction-Attribution`, bound to the exact signed request and detached
signature. This is local acceptance metadata, not a signed attribution claim or
imported authority. Action-time account evidence determines author/operator
wording; later approval changes and rebuilds preserve that decision. A missing
or mismatched receipt/evidence set is not accepted retraction input. The earlier
JSON-trailer representation is no longer written or required for new retractions.

## Profile name projections (schema versions 20–21)

Signed immutable `records/profile-names/profile-name-<32 hex>.txt` updates
override bootstrap usernames without changing keys, profile slugs or approvals.
Only valid records with verified owner signatures and matching filenames apply.
The greatest `(Created-At, Record-ID)` determines the current name; writes use
strictly increasing timestamps per identity. Existing profile, username-route,
author and activity fields carry the effective name; no new tables are required.
Name writes rebuild the derived model and invalidate generated presentation.

Schema version 21 adds one `activity` row per verified name update: kind
`profile_name_change`, `record_family` `profile_name`, label
`Changed username from <previous> to <new>` (the previous name is the prior
verified update, or the bootstrap username), tags `["identity","profile-name"]`,
no post or thread, the record as `source_path` and its commit as
`source_commit_sha`. Rows are always indexed; Activity lists, counts, details,
feeds and the pending-users latest-activity column show them only while the
`FORUM_USERNAME_CHANGES_ENABLED` flag is on. They appear in the `all` and
`identity` views.
Unsigned/malformed updates are ignored. Existing duplicate-name route policy remains.
### Agent response provenance (schema version 22)

Optional [named agent-response headers](agent_response_metadata_v1.md) on canonical
reply records (or the retained legacy `Agent-Response` JSON header) identify
`scripture_oriented_analysis` or `scripture_expansion`, its source post/version,
and (for expansion) the initial reply/version. `posts.agent_response_json`
replays this metadata on rebuild. Expansion records use a deterministic ID
based on their initial reply; publication retries reconcile that canonical file
rather than creating another reply. Older records remain valid without metadata.

Offline snapshot schema 4 includes `posts.agent_response_json` and an
`unavailable_expansions` table containing IDs only. Exports omit expansions whose
source/initial response is unavailable or version-mismatched. Offline updates
upgrade schema 3 metadata columns, replace complete updated threads, and remove
unavailable expansion IDs even when their source thread is outside the update's
recent-thread window. The reader shows stored expansion beneath its initial
answer without generation controls; legacy snapshots remain readable.

### Source-removal placeholders (schema version 23)

No columns are added. Version 23 requires rebuilding old derived rows: accepted
physical source removals materialize content-free post placeholders using retained
thread/parent identity, creation time and author identity. Existing retraction
columns mark operator removal; no reply prose is promoted into a missing root.
Generated labels with proven removed/retracted sources are excluded from label,
score, vote and activity aggregation; surviving independent labels remain active.

The `source_removal_generation` metadata key binds rebuilt aggregation to the
accepted source-removal/resolution records. Static/offline publication rejects a
source model with a missing or different generation while such evidence exists.
Evidence lives in `records/post-removals/<source-id>.txt`: operation, content hash,
structural post identity, exact label-file hashes, acceptance time and local actor.
It uses the [shared removal receipt](removal_acceptance_record_v1.md), contains no source prose, and records acceptance by the local authorized writer. Signed and local evidence is combined only when structure and hashes agree. Importing an archive receipt
alone grants no authority. Previous receipt formats are unsupported and are not migrated.

### Per-contribution like Activity (schema version 24)

No table shape changes. Version 24 rebuilds existing derived rows so each eligible
canonical thread-label record containing `like` contributes one Activity item,
even when the thread already has that effective label. Mixed-label records remain
one item; other labels retain first-appearance semantics. Scoring and vote
eligibility are unchanged. Each item retains its canonical action key, actor,
record timestamp and per-path source commit; unavailable history stays unknown.
Normal startup rebuilds version-23 models before serving Activity. Canonical
records are unchanged; `./v3 rebuild` also recovers previously omitted items.

### Standard Activity page queries (schema version 25)

Table shape is unchanged. Standard Activity gains bounded page queries ordered
by original activity time and canonical action key, independent of disposable
SQLite row IDs. Version 25 rebuilds prior models at normal startup before the
new query contract runs. Existing Forte and RSS queries/return shapes remain
unchanged; canonical records and Activity membership are unaffected.


Schema version 27 also rebuilds existing derived rows using accepted deletion records as structural placeholders. Core columns are unchanged; legacy suppression-only records no longer gate indexing. This version bump also triggers normal startup refresh on code-only deployments.

### Hot-path indexes (schema version 26)

No table shape changes. Version 26 adds three covering-free indexes to speed the
hottest read paths: `posts_thread_sequence_idx (thread_id, sequence_number)` and
`posts_author_identity_idx (author_identity_id)` on `posts`, and
`threads_last_activity_idx (last_activity_at DESC, root_post_id DESC)` on
`threads`. These remove full table scans and in-memory sorts from the single-thread
reply query and the board/tags/RSS listing sort; query results and return shapes
are unchanged. Normal startup rebuilds prior models before the indexed queries
run. `posts_thread_sequence_idx` mirrors the index the public offline snapshot
builder already creates, keeping the two models consistent.

### Viewer-tag projection (schema version 27)

Version 27 adds the `viewer_tags` table and its `viewer_tags_identity_idx` index:

```
viewer_tags (
    record_family TEXT NOT NULL,       -- 'post-reactions' | 'thread-labels'
    target_id TEXT NOT NULL,           -- post_id for post-reactions, thread_id for thread-labels
    author_identity_id TEXT NOT NULL,
    tag TEXT NOT NULL,                 -- reaction tag / thread label, e.g. 'like', 'flag', 'upvote'
    eligible INTEGER NOT NULL DEFAULT 0, -- 0 not counted; 1 counted in claimed totals; 2 also in verified totals (schema 46)
    PRIMARY KEY (record_family, target_id, author_identity_id, tag)
)
Index: viewer_tags_identity_idx (author_identity_id, record_family, tag, target_id)
```

This projects per-(identity, target, tag) reaction/label state so viewer-tag
questions (`ViewerTagLookup::postTags`/`threadTags`) are answered by an indexed
`WHERE author_identity_id = ? AND record_family = ? AND tag = ? AND target_id IN (…)`
query instead of globbing and parsing the whole `records/post-reactions/` and
`records/thread-labels/` directories per request. The projection mirrors the
prior file-scan record set exactly — it applies no `inactive`/publication
exclusion — so viewer like/flag/vote/label results are unchanged, including on
retracted or removed-source threads. The index column order matches the lookup
predicate. Null-identity records are not projected (the file scan never matched
them). Normal startup rebuilds prior models before the indexed query runs.

### Schema 30 integration

Schema 30 combines the main-branch registration changes through version 29 with
the viewer-tag projection and hot-path indexes from the image-backup branch
ancestry. The new identity forces existing models from either branch to rebuild.
Startup regression coverage includes a version 29 model without `viewer_tags`,
with the repository revision unchanged.

### Public identity history queries (schema version 31)

`AuthoredContentRepository::visibleIdentityPage` returns at most 100 rows
(default 50), newest creation time first with descending post ID as the stable
tie-breaker. Both threads and posts use these authored-post keys. Position
boundaries contain `created_at` and `post_id`, never transient SQLite row IDs.
Counts and page/existence queries share `identityEligibility`; existing username
aggregate interfaces retain their previous behavior. A deleted boundary remains
usable through key comparisons. An empty positioned list offers first-page
recovery and a return direction when eligible rows remain.

## Version 39 — Bounded tag selection

Tag pages select eligible roots by board tags or thread labels, with hidden-bootstrap
and retracted roots excluded before pagination. Membership is case-insensitive and
deduplicated per root. Activity time and root ID descending are stable page boundaries;
only 25 selected roots are hydrated. Tables are unchanged. Prior-version startup
rebuilds before the new query executes, following the core-query version contract.

## Version 40 — QDB welcome selection

QdbWelcomeSelection streams root ID, authored date and board-tag metadata in
activity/ID descending order. It applies the existing hidden-bootstrap and quote-ID
rules in PHP, counts all eligible quotes, and retains five recent quote IDs plus
three news IDs (authored date/ID descending). Only those selected roots are hydrated,
sharing a loaded row when a quote is also news. News More state reflects the complete
eligible news count. Tables and indexes are unchanged; prior-version startup rebuilds
before this new core query executes. Full metadata examination/sorting is still
required; this bounds PHP retention and body transfer, not SQLite scan work.

## Version 41 — Bounded message recovery

Add profiles_sync_keys on profiles(username_token, is_approved, identity_id) for bounded private-message recovery key enumeration. Startup rebuilds prior versions before the query runs; no canonical record change.

Also adds history_keys_revision and profile mutation triggers. Tokens change on key identity, account, approval or public-key changes, not unrelated profile activity. History recovery uses this public membership revision without enumerating all keys; tokens are rebuilt with the derived database.

Integration: The message-recovery branch used versions 39 and 40 locally. Main already used those versions for tag and QDB selection. Version 41 combines both sets of changes and rebuilds either prior version before use.

## Version 42 — Recent public conversation

Adds posts_recent_idx on posts(created_at DESC, post_id DESC), restricted to non-hidden, non-retracted posts. Recent uses bounded text projections and canonical post/date cursor keys; identity/bootstrap and expansion records remain excluded. No canonical format or table columns change. Normal startup rebuilds older read models before the Recent query; CLI rebuild recreates the index.

## Version 43 — QDB numbered-page selection integration

Combines main's version-41 message recovery and version-42 Recent indexes with
QDB count/select-before-hydration queries. The QDB branch used version 41 locally;
integration advances to 43 so either lineage rebuilds before the new queries run.
No additional tables or indexes are needed for QDB selection.

## Version 44 — Key retirement eligibility

Profiles add `bootstrap_username_token` and `has_name_history` for the approved
rename-disabled retirement policy; verified historical/imported name changes
remain visible to eligibility even when rename activity is hidden. Profiles add
`retired_at`, `retired_by_identity_id` and `was_approved`. `is_approved` is effective
current membership; `was_approved` retains historical grant eligibility for retired
keys. Derive the retained approval graph and historical attribution first, then
apply accepted retirement in full rebuild and incremental metadata completion.
Original canonical grants, public keys and signatures are unchanged. Startup
rebuilds older read models before queries use the new fields. Integrated after
main's versions 42 and 43; the branch used 42 locally.

## Version 46 — Thread title precedence and signal eligibility

Adds `threads.subject_author_identity_id` and `viewer_tags.eligible`. The
thread-subject reducers (`ReadModelBuilder::indexThreadSubjects`,
`IncrementalReadModelUpdater::applyThreadSubjectWrite`) share
`ThreadSubjectState`: an authored record whose source reply exists unchanged,
keeps its author and thread, and is not retracted or removed overrides the root's
own `Subject`; the latest such record wins and its author is stored. System
records (no author) still fill only an empty root subject, earliest first. When
the latest authored record is withdrawn, the effective title falls back to the
next active one, then to the root's own `Subject`. `posts.subject` for the root
row mirrors `threads.subject`. `eligible` is populated by the reaction reducers
through `SignalEligibility`: 1 when the row is counted in the claimed approved
totals (approved author, active record, first per identity and tag), 2 when it is
also counted in the verified totals; rows for unapproved authors, inactive labels
or non-scored tags stay 0. `SignalActors` reads rows at or above the level the
verified-attribution flag selects, so the names shown match the number shown. Integrated after main's versions 44 and 45; the branch used 44 locally. Normal startup rebuilds
version 45 and older models before these columns are read.

## Version 47 — Board thread search

Board search (`/search?q=` on non-QDB profiles) selects listed roots whose
`threads.subject` or root `posts.body` contains the query, using the QDB
case-insensitive literal rule (`LiteralTextMatch`). Eligibility, activity/ID
descending order, page boundaries and 25-root hydration are shared with tag
pages through `ThreadKeysetPage`. The match still scans every listed root, as
QDB search does. Tables and indexes are unchanged; normal startup rebuilds
version 46 and older models before the new query runs.

## Version 48 — Thread label file index

Adds `thread_label_files (record_path TEXT PRIMARY KEY, thread_id TEXT NOT NULL)`
with `thread_label_files_thread_idx (thread_id)`. Each row names one parseable
`records/thread-labels/` file and the thread it targets, active or not.
`ReadModelBuilder` fills it during its label pass, and
`IncrementalReadModelUpdater::applyThreadLabelWrite` replaces the thread's rows
from the files it already scans. `ThreadLabelFileIndex::paths` answers only when
the read model has the expected schema identity and its `repository_head` matches
the repository HEAD; otherwise callers scan the directory as before.
`delete-record` inspection uses it so finding one thread's labels does not parse
every label file; `--repair-labels` keeps the scan. Normal startup rebuilds
version 47 and older models; the CLI falls back to the scan until then.

## Version 49 — Event end date

Adds nullable `threads.event_end_date` from the root's `Event-End-Date` header
(see [canonical post record](canonical_post_record_v1.md#event-headers)). The
full rebuild and the incremental thread insert both fill it, retracted and
deleted roots clear it with the other event columns, and the thread page, board
listing queries and `Application::fetchThread` select it. Normal startup
rebuilds version 48 and older models before the column is read.

## Version 50 — Single-kind Activity views

Adds `activity_counts` rows for the single-kind Activity views listed in
`ActivityService::KIND_VIEWS` (thread, reply, reaction, label, profile_name,
identity_key, invitation, feature_flag, codex_handoff). Each counts rows whose
`activity.kind` equals the mapped kind; the existing activity triggers maintain
them for every writer, so full rebuild and incremental updates agree. Normal
startup rebuilds version 49 and older models before Forte Activity reads the
new totals.

## Numbered pages (2026-11-07, no version change)

Board, Search, Tags, Recent, Gallery, Activity and profile history page by
number (`?page=N`) with `LIMIT`/`OFFSET` over the same eligibility and order the
version notes above describe, reading one extra row to detect a next page. The
position boundaries those notes mention are no longer used. `?with=<ID>` counts
eligible rows ahead of an item to find its page. The queries use existing
columns and indexes, so the schema version is unchanged. See
[Implementing pagination](../reference/pagination.md).

## Version 51 — Replies by parent

Adds `posts_parent_idx (parent_id)` on `posts`. Inbox lists replies whose parent
was written by the viewer, so it looks up posts by `parent_id`; without the
index that query scans every post. Normal startup rebuilds version 50 and older
models before Inbox runs the query.

## Version 52 — Post theme

Adds `posts.theme`, the post's hidden `Theme:` header (a theme name or `none`).
A thread page derives its own theme on read from this column and `theme:` lines in
post bodies; see [canonical post record](canonical_post_record_v1.md). Normal startup
rebuilds version 51 and older models, including main's version 51, which has
`posts_parent_idx` but no `posts.theme`.

## Version 53 — Codex handoff removed

Removes the Codex handoff feature. `ActivityService::KIND_VIEWS` no longer has
`codex_handoff`, so its `activity_counts` row and trigger branches are gone, and
rebuilds no longer project `codex_handoff_events` into Activity. Older databases
may still hold `codex_handoffs` and `codex_handoff_events` tables; nothing reads
them. Normal startup rebuilds version 52 and older models.

## Version 54 — Event phrase

Adds nullable `threads.event_when` from the root's `Event-When` header (see
[canonical post record](canonical_post_record_v1.md#event-headers)). The full
rebuild and the incremental thread insert both fill it, retracted and deleted
roots clear it with the other event columns, and the thread page, board listing
queries and `Application::fetchThread` select it. Normal startup rebuilds
version 53 and older models before the column is read.

## Version 55 — Reply resolution

Adds nullable `posts.resolution_state`, `resolution_set_at` and `resolution_set_by`.
A post's state comes from its reactions in an exclusive group of
`resources/tagsets.txt` (resolved, closed, open): the latest mark by an approved key
wins, ordered by Action-At, then Created-At and record ID; `open` stores null.
The full rebuild and every incremental post-reaction update (writes and approval
changes) fill them. Normal startup rebuilds version 54 and older models.

## Version 57 — Event end time

Both rebuilds and incremental writes project the root's optional `Event-End-Time`
into `threads.event_end_time`. A retracted root clears this column with the other
event fields. Reply corrections are resolved on read. Startup rebuilds version 56
and older models before querying the new column.

## Version 59 — Agent opt-out reverted

Fingerprint: `46e263198f83d0662e9b7682b1117bb7942753d3c6861e2c914cd45c8990c967`

Version 58 added `posts.agent_declared` and `posts.agent_tagged` for the agent
opt-out feature. That feature was reverted
([revert_agent_opt_out](../plans/revert_agent_opt_out/revert_agent_opt_out_one_shot.md)),
so version 59 drops both columns and their index. The version moves forward rather than
back to 57 so that every deployed model, whether stamped 57 or 58, rebuilds once.
