> **Feature plan:** [Step 1](./open_cycles_step1_solution_assessment.md) · [Step 2](./open_cycles_step2_feature_description.md) · [Step 3](./open_cycles_step3_development_plan.md) · [Step 4](./open_cycles_step4_implementation_summary.md)

Status: proposal for Stage 6, 2026-12-13; applied 2026-12-14 ("please update it with what's happened since then and then apply"), with the updates below

## Updates before applying (2026-12-14)

- `forte_device_list` finished (Step 4 on `main`), so it leaves Keep.
- `invite_theme` moves from Keep to Park: the maintainer parked it on 2026-11-14 (commit "Park invite_theme Step 1 (unapproved) for later").
- `project_naming` moves from Park to Close: decided on 2026-10-19 (commit "Keep v3 project name and close naming exploration").
- `import_without_static_rendering` moves from Park to Close: built (commit "Stop static page rendering during instance imports").
- `basic_welcome` had no `Status:` line, but its Step 1 was approved on 2026-11-29 (commit "basic_welcome Step 1 approved"), so it now reads as approved, not built.
- No cycle started on 2026-12-13 or 2026-12-14 is stalled; all of them have a Step 4 or one-shot record.

Result: 5 waiting on approval, 2 approved but not built, 19 closed, 20 parked by this triage (46 parked including `docs/plans/backlog/`).

# Open cycles triage proposal

`./v3 plans open --branches` on 2026-12-13 lists 46 open cycles outside `docs/plans/backlog/`. The 26 shelved proposals in that folder already show as parked. `post_revision` is one of those 26, but a branch holds a different copy of it, so it is listed here too (47 in all). For each of the 47, this proposes one of three outcomes:

- **Keep**: someone means to finish it, so it stays on the list.
- **Park**: not now. Its `Status:` line gets `parked: <reason>`, and it moves to the Parked group.
- **Close**: done or superseded. Its `Status:` line gets `closed: <reason>`, and it leaves the list.

Six cycles exist only on a branch. Each is marked †, and each is brought to `main` with its new `Status:` line, so that nothing stays branch-only.

## Keep (9)

| Cycle | Step | Why |
| --- | --- | --- |
| `stale_name_keys` | 1 | Written 2026-12-11; the 42 leftover `claude` keys are still there |
| `cockpit_readable_status` | 1 | Operator cockpit epic, current |
| `history_sync_active_keys` | 1 | 429 loop across 78 keys |
| `forte_device_list` | 2 | Written today on `main` (already uses the new Status format) |
| `device_lists` | 1 (approved) | Device-first epic; continues as `render_definitions` → `device_lists` |
| `basic_welcome` | 1 | Basic-first epic, first cycle |
| `private_group_chats` | 1 | Its prerequisite `private_key_access` is built; this is next in its checklist |
| `invite_theme` | 1 | Theme picker when generating an invite |
| `nostr_bridge` | 1 | Asked for 2026-11-22; first item of the Nostr strengths checklist |

## Close: done (8)

| Cycle | Step | Evidence |
| --- | --- | --- |
| `codebase_page_source_details` | 3 | Its own Status says implemented (System State rename) |
| `thread_compact_view` | 3 | Its own Status says implemented (`thread_card.php` extracted) |
| `live_openpgp_smoke_test` | 3 | `./v3` has the live OpenPGP asset contract check |
| `fast_default_tests` | 1 | `./v3 test` runs the smoke set ([smoke_tests](../smoke_tests/smoke_tests_one_shot.md)) |
| `site_text_search` | 1 | `/search?q=` does full-text search |
| `lcd_palette_rotation` | 2 | Built as an enhancement in [lcd_color_choices](../lcd_color_choices/lcd_color_choices_step4_implementation_summary.md) |
| `viewer_tag_read_model` | 1 | Built as the combined cycle in `archive/viewer_tag_read_model_and_memoization` (Step 4) |
| `viewer_tag_lookup_memoization` | 2 | Same combined cycle |

## Close: superseded (9)

| Cycle | Step | By |
| --- | --- | --- |
| `youtube_url_coverage` | 1 | `top_five_media_embeds` (its own Status says so) |
| `codex_session_model_isolation` | 1 | Needed no implementation; the Codex runner was removed |
| `work_page` | 1 | The Backlog view (`backlog_view`) |
| `railspike_workflow_reading` | 1 | The on-site Railspike workflow was removed |
| `instance_import_approval_review` | 1 | [approval_suggest_roots](../approval_suggest_roots/approval_suggest_roots_one_shot.md) |
| `thread_root_card_remove_reply_count` | 2 | `thread_continuation_merge` kept a continuation-aware count on one meta line |
| `composer_anchor_exit` | 1 | `compose_keyboard_fit` (Step 4) rebuilt the composer flow |
| `test_suite_health` † | 1 | `preexisting_test_failures` and the smoke set |
| `image_theme` † | 1 | [image_theme_recipe](../image_theme_recipe/image_theme_recipe_one_shot.md) (the shortest path you chose) |

## Park (21)

| Cycle | Step | Reason |
| --- | --- | --- |
| `anonymous_reaction_scoring` | 1 | October Fastmod-era idea; nothing waiting on it |
| `browser_private_key_restore` | 1 | The browser keychain and session key bootstrap cover most of it |
| `chouse_production_readiness` | 1 | chouse.club move not scheduled |
| `forte_mobile_friendly` | 1 | Forte theme breakpoints; not current |
| `instance_incremental_sync` | 1 | Listed in the Nostr strengths checklist; waits for that |
| `user_specific_archives` | 1 | Per-user archives; not current |
| `thywill_site_option` | 1 | The prayer site is a separate concept for now |
| `project_naming` | 1 | The name question has moved on (ZenMemes, "garage") |
| `import_without_static_rendering` | 1 | Import work from October; revisit with import issues |
| `import_record_failure_isolation` | 1 | Same |
| `repository_import_compatibility` | 1 | Capacity study follow-up |
| `rebuild_memory_bound` | 1 | Capacity study follow-up; schema rebuild epic may cover it |
| `php83_host_verification` | 1 | Capacity study follow-up |
| `text_backup_start_latency` | 1 | Backup speed; not current |
| `fastmod_ownership` | 2 | Fastmod authorship category; not current |
| `session_replacement` | 1 | Probably overtaken by the sign-in state epic; check before restarting |
| `session_signed_cookie` | 1 | Depends on `session_replacement` |
| `ui_localization` † | 1 | October branch; not current |
| `key_vocabulary` † | 1 | November branch; not current |
| `offline_public_navigation` † | 1 | Device-first / local-first work may cover it |
| `post_revision` † | 1 | Backlogged at Step 1 by your choice (PF-20261210-F04) |

*— Claude · 2026-12-13 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
