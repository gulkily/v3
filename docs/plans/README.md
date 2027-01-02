# Feature Plans

This directory holds planning artifacts for current and recently completed work.
New work follows [Railspike](../railspike/RAILSPIKE.md): after Step 3 approval
and branching, organize that feature in its own folder before the planning commit.
Existing FDP cycles keep their approved process. Numbered plans are grouped by
feature even when only some steps were recorded; step numbers retain their original
workflow meaning. Missing steps are not reconstructed. Standalone assessments,
checklists, and proposals remain at the top level or in the collections below.

## Awaiting review before merge
- [Time format, 12-hour or 24-hour](time_format/time_format_step2_feature_description.md) — staged, Step 2 awaiting approval (Option B): a site default and a personal choice for every clock time a reader sees. No storage changes.
- [Message times in conversations](dm_timestamps/dm_timestamps_step4_implementation_summary.md) — staged, built, awaiting merge and a phone try: one setting with three values (Off, On, On tap) shows the time of each private message. No storage changes.
- [Plainer rows on the Toys page](toy_row_plain/toy_row_plain_one_shot.md) — one-shot, 2027-01-01: built, awaiting merge. One line between toys, the small links under the description, no licence line; also fixes a smoke test that broke at the new year. No storage changes.
- [Site content for a toy](toy_data/toy_data_step4_implementation_summary.md) — staged, 2027-01-01: merged (PR #814). A toy whose pack asks is given the replies of one thread an operator chooses (`FORUM_TOY_DATA_ENABLED`, off by default). For the Prayer Wheel's prayers. No storage changes.
- [Speaker byline](speaker_byline/speaker_byline_step4_implementation_summary.md) — staged, 2026-12-30: built, awaiting merge. A reply that opens with a speaker line ("bfeld:") shows its byline under the body and never joins a same-author run; label words in `resources/speaker_exceptions.txt` keep the usual order. `FORUM_SPEAKER_BYLINE_ENABLED`, on by default. Storage changes: none.
- [Write path: accept now, index later](write_path/write_path_step3_development_plan.md) — staged experiment at 3.00, tracked in the [write path checklist](write_path_checklist.md): Step 1 approved 2026-12-30 (Option A as revised: five stages, one PR each, stop-and-split rule); Step 3 awaiting approval (eight stages in five PRs). No read-model storage changes; private spool folder and host-check result file.
- [Write path: accept now, index later](write_path/write_path_step4_implementation_summary.md) — staged experiment at 3.00, tracked in the [write path checklist](write_path_checklist.md): Step 1 approved 2026-12-30 (Option A as revised: five stages, one PR each, stop-and-split rule); Step 3 approved 2026-12-30 (eight stages in five PRs); PR 1 (host check, rebuild counts) merged as #800 and accepted on zenmemes.com; PR 2 next. No read-model storage changes; private spool folder and host-check result file.
- [History page: this device, and visits from Beside](history_device_beside/history_device_beside_one_shot.md) — one-shot, 2026-12-31: built, awaiting merge. Tools → History says its list is kept only in this browser, on this device; opened in the Beside pane, its visits open in the main window (PF-20261230-F03, PF-20261230-F04). No storage changes.
- ["Did you mean" knows other words for a command](cli_hint_synonyms/cli_hint_synonyms_one_shot.md) — one-shot, 2026-12-30: `./v3 retract` (and `remove`, `rm`, `delete`) lists `delete-thread` and `delete-record`; part of a command name also matches. No storage changes.
- [Write path: accept now, index later](write_path/write_path_step2_feature_description.md) — staged experiment at 3.00, tracked in the [write path checklist](write_path_checklist.md): Step 1 approved 2026-12-30 (Option A as revised: five stages, one PR each, stop-and-split rule); Step 2 awaiting approval. No read-model storage changes; private spool folder and rebuild log.
- [Write path: accept now, index later](write_path/write_path_step3_development_plan.md) — staged experiment at 3.00, tracked in the [write path checklist](write_path_checklist.md): Step 1 approved 2026-12-30 (Option A as revised: five stages, one PR each, stop-and-split rule); Step 3 approved 2026-12-30 (eight stages in five PRs); PR 1 in progress. No read-model storage changes; private spool folder and host-check result file.
- [Search the backlog](backlog_search/backlog_search_one_shot.md) — one-shot, 2026-12-30: built, awaiting merge. A search box on `/backlog` keeps the items that contain every word typed; `/backlog.txt?q=` and `./v3 feedback list --q=` give the same list (PF-20261229-F04). No storage changes.
- [`./v3 help <word>` finds a command](cli_help_search/cli_help_search_one_shot.md) — one-shot, 2026-12-30: lists the commands whose usage line or description has every word; `./v3 help retract` finds `delete-thread`. No storage changes.
- [The browser's note decides whether a name may attach images](image_allowed_note/image_allowed_note_one_shot.md) — one-shot, 2026-12-29: built, awaiting merge. No request to the server about a name the browser has noted as allowed; a refused upload ends the note. No storage changes.
- [`retraction-sweep` help says what it does not do](retraction_sweep_help/retraction_sweep_help_one_shot.md) — one-shot, 2026-12-30: the help and the usage line say the sweep does not remove a post and name `delete-thread` and `delete-record`. Help text only. No storage changes.
- [The Toys page keeps the update status](toy_status_cache/toy_status_cache_one_shot.md) — one-shot, 2026-12-29: built, awaiting merge. The server keeps a repository's answer for an hour and the operator's browser remembers the status; reload checks at once. No storage changes.
- [`./v3 <post-id>` lists what you can do with it](cli_id_actions/cli_id_actions_one_shot.md) — one-shot, 2026-12-30: a thread or reply ID typed as the command prints the commands that take it (show, delete, archive, refresh its page); changes nothing. No storage changes.
- [Welcome page button says Continue](welcome_continue_label/welcome_continue_label_one_shot.md) — one-shot, 2026-12-29: changes the `/welcome/` button label from `Enter` to `Continue` (follow-up to `basic_first_welcome`). No storage changes.
- [Beside pane above the status bar](beside_status_bar/beside_status_bar_one_shot.md) — one-shot, 2026-12-29: in Midnight and Word97 the Beside pane ends above the fixed status bar (PF-20261229-B04). No storage changes.
- [A toy's write panel sends and closes at once](toy_send_close/toy_send_close_one_shot.md) — one-shot, 2026-12-29: built, awaiting merge. Post puts the text in the Outbox and closes the panel; a short note says it is on its way. No storage changes.
- [A multi-day event is one strip](multi_day_strip/multi_day_strip_step3_development_plan.md) — staged, Step 3 awaiting approval (Option B): the month calendar draws a multi-day event as one strip per week, and one-day entries as one line (PF-20261227-F07). No storage changes.
- [What differs between HTTP and HTTPS](http_https_limits/http_https_limits_one_shot.md) — one-shot, 2026-12-29: a [reference page](../reference/http_and_https.md) listing what each kind of visitor can and cannot do. Documentation only.
- [Attach a screenshot when writing about a toy](toy_picture/toy_picture_one_shot.md) — one-shot with approval, 2026-12-29: built, awaiting merge. A checkbox in a toy's write panel attaches a picture taken when the panel opened. No storage changes.
- [Update shows only when a toy has a new version](toy_update_check/toy_update_check_one_shot.md) — one-shot, 2026-12-28: the Toys page checks each toy's repository when an operator opens it. No read-model changes.
- [A tidier row on the Toys page](toy_row/toy_row_one_shot.md) — one-shot, 2026-12-28: one Open button per toy; Keep offline, Discuss and Update sit small under it. No storage changes.
- ["Meditate…" paints first](meditate_first_paint/meditate_first_paint_step3_development_plan.md) — staged, Step 3 awaiting approval (Options B + C): the loading label shows before the server has built the page (Dec 2026). No storage changes.
- [Post menu says Formatted](post_menu_formatted_text/post_menu_formatted_text_one_shot.md) — one-shot, 2026-12-28: a post's ... menu offers "Plain text" and "Formatted" under Format instead of "Markdown" (PF-20261228-F01). No storage changes.
- [System status and Backup pages](status_backup_pages/status_backup_pages_step2_feature_description.md) — staged, Step 2 awaiting approval (Option B): both pages rebuilt from mockups, with an Actions list and a faster System status (PF-20261104-F03). No storage changes.
- [Write about a toy, into its thread](toy_discuss/toy_discuss_step4_implementation_summary.md) — staged, built, awaiting merge and an iPhone try (Option B): one thread per toy, and a small button on the toy that writes into it (PF-20261226-F02).
- [Reliable homepage cache serving](homepage_cache_reliability/homepage_cache_reliability_one_shot.md) — P0 Static Page Serving follow-up (PF-20261111-B26), rename and homepage prewarming awaiting review; withdrawal recovery separate. No storage changes.
- [Loading label when a form sends itself](loading_indicator_on_send/loading_indicator_on_send_one_shot.md) — one-shot, 2026-12-27: the composer and the private message form show "Meditate…" while they send and clear it when a send fails (PF-20261227-F03). No storage changes.
- [Port HN top](port_hn_top/port_hn_top_one_shot.md) — one-shot: a second Hacker News bookmarklet that ports only the top-level comments and up to two replies to each (Dec 2026). No storage changes.
- [Agent action verification](action_verification/action_verification_step4_implementation_summary.md): implemented locally on agent/action-verification; review/deployment pending. Separate recorded and counted thread/post likes, lifecycle/rebuild and HTTP recovery evidence; no write-policy changes.
- [Sign in with a key you already have](outside_key_sign_in/outside_key_sign_in_step1_solution_assessment.md) — staged, Step 1 awaiting approval: a wallet such as MetaMask vouches for the browser's key and gets a member back in; shown only when a wallet is detected (Dec 2026). No read-model changes.
- [Profile reply links open the thread](profile_reply_links/profile_reply_links_one_shot.md) — one-shot: replies on a person's page open their thread at the reply (PF-20261225-F25).
- [Close button on backlog items](backlog_close_button/backlog_close_button_one_shot.md) — one-shot: an operator closes an in-progress or waiting backlog item from its page. No storage changes (Dec 2026).
- [Search in plain text](api_search/api_search_one_shot.md) — one-shot: `/api/search?q=` returns what `/search` finds as text for agents (Dec 2026). Builds on the thread catalog. No storage changes.
- [Thread catalog for a first visit](discover_catalog/discover_catalog_one_shot.md) — one-shot: `/discover.txt` lists threads worth reading in plain text, and llms.txt says how an agent picks a few for its person (Dec 2026). No storage changes.
- ["Meditate…" loading indicator](meditate_indicator/meditate_indicator_one_shot.md) — one-shot with approval: Pollyanna's "Meditate…" label when a link is tapped and "Ready." once the page has loaded, behind a flag. Built, off by default; iPhone check pending (Dec 2026).
- [Beside stack](beside_stack/beside_stack_one_shot.md) — one-shot: with the Beside stack flag on, pages opened beside stack at the bottom of the right column and lists open on the left (PF-20261224-F12).
- [Theme menu stays open](theme_menu_stays_open/theme_menu_stays_open_one_shot.md) — one-shot: choosing a theme leaves the theme menu open, so you can click through themes (PF-20261224-F08).
- [The beside pane looks like the page](beside_pane_style/beside_pane_style_one_shot.md) — one-shot: the pane is a second column of cards with no frame of its own, and Tools marks the open button (Dec 2026).
- [Browser toolbar for the beside pane](beside_toolbar/beside_toolbar_one_shot.md) — one-shot: Back, Forward, Reload and Copy link in the pane's bar (Dec 2026).
- [Tools pages open beside within a second](tools_beside_fast/tools_beside_fast_one_shot.md) — one-shot: the Tools page fetches the pages behind its buttons before the click, and Platform Docs no longer reads every document (Dec 2026).
- [No Tools buttons in the beside pane](beside_tools_footer/beside_tools_footer_one_shot.md) — one-shot: a tools page shown beside does not repeat the Tools buttons (PF-20261224-F03, Dec 2026).
- [Tools open beside](tools_beside/tools_beside_one_shot.md) — one-shot: links on the Tools page open in the pane beside it when there is room, even with the Beside mode off.
- [Forte signals line](forte_signals_separator/forte_signals_separator_one_shot.md) — one-shot: in Forte, "Liked by" and "Flagged by" are separated, and that line and the buttons line up with the post text.
- [Rebuild and compare](rebuild_compare/rebuild_compare_step1_solution_assessment.md) — item 1 of the [code untangling checklist](code_untangling_checklist.md): rebuild beside the live database and list the differences, without touching the live one. Step 1 approved (Option B); Step 2 written, awaiting approval. No storage changes.
- [Monday-first calendar](monday_first_calendar/monday_first_calendar_step4_implementation_summary.md) — a site default for the first day of the week, plus a personal choice in Preferences. Built (Steps 1–4); iPhone check pending. No storage changes.
- [Agents list](agents_list/agents_list_step1_solution_assessment.md) — the Agents page lists agents like Users, with Connect your agent below; an agent is a username with the word "agent" or an account whose bootstrap record carries `#agent`. implemented (Step 4), PR pending (Option D, no storage changes).
- [Keys and signatures in file windows on a phone](file_window_wrap/file_window_wrap_step4_implementation_summary.md) — keys and signatures in post file windows keep whole lines, shrunk to fit on a phone; focusing the text shows full size, scrolling sideways. Implemented; iPhone check pending.
- [Lists from the device](device_lists/device_lists_step1_solution_assessment.md) — item 2 of the [device-first checklist](device_first_checklist.md): Step 1 approved (Option D, one render definition compiled into PHP and JavaScript), split into `render_definitions`, `device_lists` and `device_lists_more`.
- [Recent opens offline from the saved archive](offline_public_navigation/offline_public_navigation_step4_implementation_summary.md) — PF-20261111-F13, first slice: offline, every page of Recent opens with no earlier visit, drawn with the `recent_entry` render definition, behind `FORUM_OFFLINE_RECENT_ENABLED`. Built (Steps 1–4), PR #817 open; the archive size on zenmemes.com and the iPhone check are pending. No read-model storage changes; ⚠ the saved archive gains a `recent_rows` table, goes to version 6 and holds every public thread.
- [Offline images](offline_images/offline_images_step4_implementation_summary.md) — offline, a saved thread shows its image and its Board card and Recent row show a thumbnail. Small copies of recent images are kept in numbered packs of 1,440,000 bytes; a device saves the newest two, in one request for each refresh, behind `FORUM_OFFLINE_IMAGES_ENABLED`. Built (Steps 1–4), PR #820 open; the iPhone check is pending. No read-model or archive storage changes; new private pack files beside the image store.
- [Render definitions](render_definitions/render_definitions_step4_implementation_summary.md) — item 2a: one definition per board row, compiled into PHP and JavaScript; pages unchanged. Built (Steps 2–4); PR #628 merged 2026-12-10 and live; production before/after comparison pending.
- [End-of-page spacer after the reply card](reply_spacer_outside_card/reply_spacer_outside_card_one_shot.md) — one-shot: the blank space that keeps the page from jumping sits below the reply card instead of inside its border.
- [Empty reply box swallows the next click](reply_blur_drawer_click/reply_blur_drawer_click_one_shot.md) — one-shot: collapsing the empty reply box waits for the click to finish, so the activity drawer opens on the first click and the page doesn't jump.
- [Layer failure details](layer_failure_details/layer_failure_details_one_shot.md) — one-shot: a failed π switch names the stylesheet URL, page, time, version, trigger, and probes the URL for the HTTP status the error event hides.
- [Import failure reason](import_failure_reason/import_failure_reason_one_shot.md) — PF-20261122-B01: keep the actual reason instead of elapsed time.
- [Composer formatting label](compose_formatted_text/compose_formatted_text_one_shot.md) — call the formatting switch “Formatted text”.
- [Rap Club poster typography](rap_club_poster_type/rap_club_poster_type_one_shot.md) — heavier display lettering for both Underground themes.
- [Compact audio attachment](audio_compose_attachment_row/audio_compose_attachment_row_one_shot.md) — shared composer attachment row and Remove action.
- [MIT Rap Club audio duration](mitrapclub_audio_duration/mitrapclub_audio_duration_one_shot.md) — one-shot for seven-minute audio attachments on the Rap Club site.
- [Rebuild liveness](rebuild_liveness/rebuild_liveness_step1_solution_assessment.md) — cycle 1 of the [schema rebuild checklist](schema_rebuild_checklist.md): a schema-bump rebuild always finishes or shows why it failed; dead workers are restarted by visitors or cron, with a log, Retry and rebuild times on the Deploy page. Built (Steps 1–4); failed rebuilds retry on their own instead of a Retry button.
- [Rebuild resume](rebuild_resume/rebuild_resume_step4_implementation_summary.md) — cycle 2 of the [schema rebuild checklist](schema_rebuild_checklist.md): a killed rebuild resumes where it stopped (phases and batches), page requests finish it when no worker can start, and the Deploy page shows phase times. Built (Steps 1–4); the commit catch-up moved to `deploy_prebuild`; production check pending.
- [Rebuild resume review handoff](rebuild_resume_review/rebuild_resume_review_one_shot.md) — three locally reproduced recovery and promotion issues for the coding agent on PR #576.
- [Rebuild resume fixes](rebuild_resume_fixes/rebuild_resume_fixes_one_shot.md) — one-shot fixing the review handoff's three findings on PR #576: stamp the starting HEAD, start over when the scratch file is lost, guard the slice's requeue by claim.
- [Wait page design](wait_page_design/wait_page_design_step4_implementation_summary.md) — cycle 3 of the [schema rebuild checklist](schema_rebuild_checklist.md): the wait page in the site's own layout and theme (saved after each rebuild, filled in without the read model), with live progress and time left, the top Zen meme, "Read the saved copy" for signed-in readers, and the installed app's kept pages. Built (Steps 1–4); production check pending.
- [Deploy prebuild](deploy_prebuild/deploy_prebuild_step4_implementation_summary.md) — cycle 4 (4a) of the [schema rebuild checklist](schema_rebuild_checklist.md): a schema-bump deploy returns at once, the old code keeps serving while the new code builds its read model in a second checkout, and the switch happens on its own; today's switch-then-rebuild stays behind a flag. Built (Steps 1–4); the commit-range catch-up is cycle 4b; production check pending.
- [Deploy prebuild catch-up](deploy_prebuild_catchup/deploy_prebuild_catchup_step1_solution_assessment.md) — cycle 4b of the [schema rebuild checklist](schema_rebuild_checklist.md): when posts land during a build, the candidate catches up from the files the commits touched instead of building again, so the switch takes seconds. Built (Steps 1–4); the queued rebuild catches up too; production check pending.
- [Schema change visibility](schema_change_visibility/schema_change_visibility_one_shot.md) — one-shot: plans, PRs and commits call out read-model schema changes up front, a test fails when the schema changes without a spec entry, and new columns must justify why existing data can't serve.
- [Revert agent opt-out](revert_agent_opt_out/revert_agent_opt_out_one_shot.md) — one-shot: undoes the agent opt-out feature (#547) with a revert commit; **read-model schema change** (drops two `posts` columns, schema 59).
- [ZenMemes ensō icon](zenmemes_enso_icon/zenmemes_enso_icon_one_shot.md) — one-shot: the ZenMemes favicon, app icons and launch images become an ensō brush circle instead of the letter Z.
- [Profile fingerprint selects cleanly](profile_fingerprint_select/profile_fingerprint_select_one_shot.md) — one-shot: the slug under a profile's name selects as one unit, so a triple-click copies it without trailing line breaks.
- [Retire the test-file registration check](retire_test_file_registration/retire_test_file_registration_one_shot.md) — one-shot: removes TestFileRegistrationTest, which enforced listing test files that the runner now discovers automatically.
- [Retraction cron test gives the instance a repository](retraction_sweep_test_git/retraction_sweep_test_git_one_shot.md) — one-shot: the retraction cron test initialises a Git repository, which the task worker now requires before discovery.
- [Busy page tests expect the backoff reload](busy_page_test_backoff/busy_page_test_backoff_one_shot.md) — one-shot: busy page tests expect the 30 s no-script reload and backoff script instead of the old 10 s refresh.
- [Retraction script check delivers clicks like a browser](retraction_script_test_harness/retraction_script_test_harness_one_shot.md) — one-shot: the retraction script harness delivers clicks to every listener and stubs `document.querySelectorAll`.
- [Legacy timestamp import accepts Git's Z suffix](legacy_timestamp_utc_z/legacy_timestamp_utc_z_one_shot.md) — one-shot: legacy timestamp import accepts the `Z` suffix Git 2.53 prints for UTC author dates.
- [Image validator stops calling imagedestroy](image_validator_php85/image_validator_php85_one_shot.md) — one-shot: the image validator no longer calls `imagedestroy()`, whose PHP 8.5 deprecation notice rejected every valid upload.
- [Guestbook test runs on the ZenMemes profile](guestbook_test_site_profile/guestbook_test_site_profile_one_shot.md) — one-shot: the guestbook test class pins the ZenMemes profile, whose About page links to the guestbook.
- [Calendar time zone tests run on the ZenMemes profile](calendar_test_zenmemes_zone/calendar_test_zenmemes_zone_one_shot.md) — one-shot: the two calendar time zone tests set the ZenMemes profile they depend on.
- [Calendar tests pass the month in the request](calendar_test_month_query/calendar_test_month_query_one_shot.md) — one-shot: calendar tests send `?month=` in the request URI, so they no longer pass only in November 2026.
- [Fresh install first page](fresh_install_first_page/fresh_install_first_page_step1_solution_assessment.md) — staged: a welcome page at `/` while a local copy is fresh; the Local development page moves to `/local/`. Item 1 of the fresh install checklist.
- [Fresh install checklist](fresh_install_checklist.md) — epic for a good out-of-the-box install: first page, first root user, first post, then per-site folders. [Record](fresh_install_epic/fresh_install_epic_one_shot.md).
- [Open Door checklist](open_door_checklist.md) — epic for doors (embassy-like help points): eight cycles, decisions so far, open questions. [Record](open_door_epic/open_door_epic_one_shot.md).
- [Close quiet deployed items](close_quiet_deployed_items/close_quiet_deployed_items_one_shot.md) — one-shot: 69 deployed backlog items quiet for over a day move from blocked to done.
- [Local tour link](local_tour_link/local_tour_link_one_shot.md) — no tour page on a local server for a site without a tour.
- [Basic-first welcome](basic_first_welcome/basic_first_welcome_step1_solution_assessment.md) — staged: a plain welcome page at `/` that checks the site works for this browser, the MVP of the [basic-first epic](basic_first_checklist.md).
- [Basic-first Pollyanna review](basic_first_pollyanna_review/basic_first_pollyanna_review_one_shot.md) — one-shot, documentation only: Pollyanna ideas and IE6 hazards added to the [basic-first checklist](basic_first_checklist.md).
- [Basic-first signal page direction](basic_first_signal_direction/basic_first_signal_direction_one_shot.md) — records a signal test page first, a smart upgrade and no browser-specific hacks in the [basic-first checklist](basic_first_checklist.md).
- [Image to theme recipe](image_theme_recipe/image_theme_recipe_one_shot.md) — an agent procedure for turning an image into a new theme.
- [Unread for all signed-in members](unread_all_members/unread_all_members_one_shot.md) — Unread and the agent check-in's replies for keys that are not approved yet.
- [Threads tag filter](threads_tag_filter/threads_tag_filter_one_shot.md) — select and clear a tag from the Threads toolbar.
- [Agent skill text rules](agent_skill_text_rules/agent_skill_text_rules_one_shot.md) — point agents to the active instance policy instead of listing rejected characters.
- [Post reaction feedback wrapping](post_reaction_feedback_wrap/post_reaction_feedback_wrap_one_shot.md) — keep longer Like and Flag feedback within the card on narrow screens.
- [Browser keychain](browser_keychain/browser_keychain_step4_implementation_summary.md) — every key this browser has held stays in a keychain; switch with Use this key on Account, remove one with a five-minute Undo.
- [Ochre file window surface](ochre_file_window_surface/ochre_file_window_surface_one_shot.md) — keep post file windows readable over page content.
- [Notifications permission stall](push_permission_stall/push_permission_stall_one_shot.md) — Turn on no longer waits forever for the permission answer; a missing answer shows Details and is reported.
- [Notifications Turn on diagnostics](push_turn_on_diagnostics/push_turn_on_diagnostics_one_shot.md) — Turn on steps time out and show copyable details; failures are reported to operators.
- [Errors with expandable details](error_details_guideline/error_details_guideline_one_shot.md) — project guideline: short plain error messages with copyable details, timeouts that name their step.
- [Zalgo post menu layering](zalgo_post_actions_layer/zalgo_post_actions_layer_one_shot.md) — keep the open post menu above Activity and reply cards.
- [Merge About slot outage](merge_about_slot/merge_about_slot_one_shot.md) — restore startup after the About variant rename.
- [Browser invitation expiry](invitation_expiry_runbook/invitation_expiry_runbook_one_shot.md) — correct the duration stated in the deployment runbook.
- [Scrollbar gutter](scrollbar_gutter/scrollbar_gutter_one_shot.md) — Board and Recent no longer shift sideways when the scrollbar appears during load.
- [Key publish first try](key_publish_first_try/key_publish_first_try_one_shot.md) — Continue on Account retries a registration that fails for a passing reason instead of showing "Couldn't publish your key."
- [Read model rebuild memory](read_model_post_memory/read_model_post_memory_one_shot.md) — a full rebuild holds the post corpus once, so qdb rebuilds fit in 128 MB.
- [LinkedIn Contacts CRM](linkedin_contacts_crm/linkedin_contacts_crm_step3_development_plan.md) — a local companion imports a LinkedIn archive into a private address book.
- [Publish local public keys](publish_local_public_keys/publish_local_public_keys_step4_implementation_summary.md) — original publisher verified locally; saved-plan flow superseded by the direct-publication follow-up.
- [Publisher CLI conventions](publish_keys_cli_conventions/publish_keys_cli_conventions_one_shot.md) — hostname handling, visible source repository and help consistency follow-up.
- [Direct key publication](publish_keys_direct/publish_keys_direct_one_shot.md) — publish by default, preview with --dry-run; remove mandatory review files and fingerprint copying.
- [Publisher PR handoff](publisher_pr_handoff/publisher_pr_handoff_one_shot.md) — epic checklist, main integration and public-key publisher PR.
- [Raw agent image attachments](raw_agent_images/raw_agent_images_one_shot.md) — document prepared image requests without Quill.
- [Toggle switch clarity](toggle_switch_clarity/toggle_switch_clarity_one_shot.md) — both toggle switches show a filled track with a check mark when on, in every theme.
- [Post format defaults](post_format_default_docs/post_format_default_docs_one_shot.md) — clarify prepared, unsigned and direct-signed posting defaults.
- [Zen gallery accessibility intake](zen_gallery_accessibility_intake/zen_gallery_accessibility_intake_one_shot.md) — record the generic names on two image-only links.
- [Zen meme gallery](zen_meme_gallery/zen_meme_gallery_one_shot.md) — the homepage thumbnail row opens a gallery of the same collection.
- [Quill prints the thread link](quill_thread_link/quill_thread_link_one_shot.md) — after a post, Quill prints `/threads/<thread>` (with `#<post>` for a reply) instead of `/posts/<post>`.
- [Close the post "…" menu on an outside click](post_menu_outside_close/post_menu_outside_close_one_shot.md) — a click elsewhere closes an open post "More actions" menu.
- [Ochre Pending summary background](ochre_pending_dialog/ochre_pending_dialog_one_shot.md) — keep page text from showing through the summary.
- [Quill in Perl and PHP](quill_ports/quill_ports_one_shot.md) — `quill.pl` and `quill.php` beside `quill.py`, same commands and state, each with its own update notice.
- [Application version source](application_version_source/application_version_source_one_shot.md) — code revision for deploy notifications, with independent cached-page freshness.
- [Recently released filters](recent_feature_flag_filters/recent_feature_flag_filters_one_shot.md) — keep the release list in sync with flag filters.
- [Offline writing runbook](offline_runbook_compose/offline_runbook_compose_one_shot.md) — explain cached composers, drafts, and queued offline text.
- [Optional thread author details](thread_author_details/thread_author_details_one_shot.md) — opt-in speakers in the text thread API.
- [Local startup port fallback](local_start_port_fallback/local_start_port_fallback_one_shot.md) — try ports 8000–8009 by default and report bind failures honestly.
- [Agents navigation](agents_nav/agents_nav_one_shot.md) — point the Agents navigation item to the onboarding guide.
- [Agent onboarding page](agent_start_page/agent_start_page_one_shot.md) — separate agent onboarding from the community prompt library.
- [Calendar flag search](calendar_flag_search/calendar_flag_search_one_shot.md) — make Event support findable by its calendar function.

- [Duplicate post submissions](duplicate_post_submissions/duplicate_post_submissions_review_findings.md) — pushed on `fix/duplicate-post-submissions`, not merged into `main`. Review it, confirm the anonymous post ID format, then merge. Remove this entry once merged.

[QDB moderated submissions](qdb_moderated_submissions/qdb_moderated_submissions_step3_development_plan.md) — new qdb quotes wait on a public `/queue` until an operator approves them, behind `FORUM_QDB_QUEUE_ENABLED`; Steps 1–3 approved.

[Calendar iCal feed](calendar_ics_feed/calendar_ics_feed_step3_development_plan.md) — `/calendar.ics`, tag feeds, a Subscribe panel and per-event "Add to Google Calendar" links, behind `FORUM_CALENDAR_FEED_ENABLED`; Stages 1–6 done ([summary](calendar_ics_feed/calendar_ics_feed_step4_implementation_summary.md)), the production phone check pending.

[Private key access](private_key_access/private_key_access_step3_development_plan.md) — approval lets a key post; reading an account's private messages needs the first key, a same-username key or an operator, or a signed confirm; behind `FORUM_PRIVATE_KEY_ACCESS_ENFORCED`. Steps 1–3 approved; first cycle of the [private group chats checklist](private_group_chats_checklist.md).

[History sync pacing](history_sync_pacing/history_sync_pacing_one_shot.md) — one-shot: tabs share history-sync backoff and a 12-per-10 s request limit; receipts survive a 429.

[Key approval agent API](key_approval_api/key_approval_api_step3_development_plan.md) — `GET /api/pending_keys`, `Author-Identity-ID` on post reads, and `quill.py pending` / `quill.py approve` so agents approve the right key; Stages 1–5 done ([summary](key_approval_api/key_approval_api_step4_implementation_summary.md)), the post-deploy check pending.

[State button verbs](state_button_verbs/state_button_verbs_one_shot.md) — one-shot: state buttons read Claim, Resolve, Close, Unclaim, Reopen; stored tags unchanged.

[Quill rename](quill_rename/quill_rename_one_shot.md) — the posting client `frm.py` becomes `quill.py` (old URL kept), sends its version on every request, and gets an update notice when it is out of date.

[Beside toggle state](beside_toggle_state/beside_toggle_state_one_shot.md) — one-shot: the ruler's Beside button shows clearly when the mode is on.

[Offline reader tag links](offline_reader_tag_links/offline_reader_tag_links_one_shot.md) — one-shot fix: the offline reader gets the hashtag-links flag, ending a PHP warning and linking hashtags offline.

[Open beside offline](open_beside_offline/open_beside_offline_one_shot.md) — one-shot: offline, a thread title on the board opens in the pane, and the pane handles the offline reader's pages.

[Open beside](open_beside/open_beside_step3_development_plan.md) — with the Beside mode on, a click on a link in a page's content opens it in one pane beside the column; behind `FORUM_OPEN_BESIDE_ENABLED`. Background in the [design notes](open_beside_design_notes.md).

[Open beside design notes](open_beside_design_notes.md) — a second pane on wide screens: with the mode on, a click opens the link beside the current page. Maintainer decisions, review recommendations, Pollyanna prior art and open questions; no Step 1 yet.

[Draggable windows](draggable_windows/draggable_windows_step3_development_plan.md) — in Bubblegum, every window gets a working collapse button, collapsed posts stay collapsed after a reload, and a desktop Float mode lets you drag windows and Reset them; behind `FORUM_DRAGGABLE_WINDOWS_ENABLED`, with a Preferences row.

[Nav speed checklist](nav_speed_checklist.md) — cutting click-to-done time on navbar links, in five cycles. Cycle 2: [nav quick wins](nav_quick_wins/nav_quick_wins_one_shot.md) — navigation preload, an early fetch on tap, and an immediate highlight. Cycle 3: [nav cached copy](nav_cached_copy/nav_cached_copy_one_shot.md) — navbar pages from the last copy, refreshed in the background.

[New instance home quickfix](new_instance_home/new_instance_home_quickfix.md) — the board opens on All until something is liked, with a link to a new Getting started page (`/start/`) that offers browsing and import choices; first try of the experimental quickfix category.
[Known instances one-shot](known_instances/known_instances_one_shot.md) — a shipped list of public instances (ZenMemes for now) offered as import sources, never including the site's own address.
[Worker before the read model one-shot](worker_before_read_model/worker_before_read_model_one_shot.md) — the task worker's first run on a fresh `./v3 start` no longer logs "unable to open database file".

[Import without a worker](import_without_worker/import_without_worker_step1_solution_assessment.md) — Tools → Import starts a worker when none runs, `./v3 start` runs one by default, and the page shows steps, elapsed time and time left.

[Import review summary one-shot](import_review_summary/import_review_summary_one_shot.md) — Tools → Import groups review causes by state and reason instead of listing every path.

[Import-instance GUI](import_instance_gui/import_instance_gui_step1_solution_assessment.md) — root-only Tools → Import page: import from a remembered or typed source, watch progress, resume or cancel, read the result.

[Import cancel one-shot](import_cancel/import_cancel_one_shot.md) — `./v3 import-instance --cancel` discards an interrupted import that has not committed its content; prerequisite for the import-instance GUI.

[Pledge Complete pill](pledge_complete_pill/pledge_complete_pill_one_shot.md) — the "Complete" pill keeps the theme's own text and fill, so it reads in every theme; its border marks it complete.

[Pledge board rows](pledge_board_rows/pledge_board_rows_step3_development_plan.md) — a campaign's row on the board shows its progress ("620 / 1000 coffees") and its status word.

[Pledge count unnamed](pledge_count_unnamed/pledge_count_unnamed_one_shot.md) — a flag that lets pledges with no name count toward a campaign's sum.

[Pledge approval reload](pledge_approval_reload/pledge_approval_reload_one_shot.md) — approving a waiting pledger from their Pending chip on a campaign thread reloads the page, so their pledge counts at once.

[Pledge More flat](pledge_more_flat/pledge_more_flat_one_shot.md) — inside "More" on a campaign thread, Retract and the format switch are plain buttons, not a second "…" menu.

[Pledge row byline](pledge_row_byline/pledge_row_byline_one_shot.md) — an opened pledge row names the pledger once; the byline under it keeps the date and any Pending chip.

[Pledge form place](pledge_form_place/pledge_form_place_one_shot.md) — the pledge form moves below the opening post and gets a border; the totals stay under the title.

[Pledge cards](pledge_cards/pledge_cards_step3_development_plan.md) — each pledge is a one-line row, buttons behind "More", and only approved members' pledges count.

[Pledge frontend](pledge_frontend/pledge_frontend_step3_development_plan.md) — the campaign thread looks right on a phone: totals under the title, a pledge form beside them, used lines hidden and one status per pledge.

[Pledge fill review](pledge_fill_review/pledge_fill_review_step3_development_plan.md) — the campaign author or an operator answers a pledger's fill with `confirm` or `dispute`; a disputed fill stops counting and both stay visible.

[Pledge fills](pledge_fills/pledge_fills_step3_development_plan.md) — the pledger, the campaign author or an operator marks a pledge delivered or filled with a `filled` reply; partial fills add up and the block shows what arrived.

[Pledge withdraw](pledge_withdraw/pledge_withdraw_step3_development_plan.md) — a pledger takes a pledge back with a `withdraw` reply; the pledge stays visible, marked withdrawn, and leaves the sum.

[Classic forum checklist](classic_forum_checklist.md) — a configuration where anyone reads and posting needs a registered account, for demos; four cycles: member write gate, registration auto-approve, config presets, demo instance.

[Pledges checklist](pledges_checklist.md) — pledge campaigns in eight cycles, with the [spec](pledges_spec.md). Cycle 1: [pledge campaigns](pledge_campaigns/pledge_campaigns_step3_development_plan.md) — a thread with a `goal:` line shows a totals block, and replies with a `pledge:` line add to it.

[Notifications checklist](notifications_checklist.md) — notifications for the installed app (owa): MVP of five cycles (`owa_start_url`, `push_subscribe`, `push_ios_guide`, `push_on_events`, `push_tap_routing`) after the built `app_icons`, then post-MVP candidates. Written in the [notifications checklist one-shot](notifications_checklist/notifications_checklist_one_shot.md).

[Installed app start page](owa_start_url/owa_start_url_one_shot.md) — the installed app opens the home page (offline: the cached reader) and is named "ZenMemes"; cycle 1 of the notifications checklist.

[Quick first install of the offline worker](owa_quick_install/owa_quick_install_one_shot.md) — a first visit caches only the reader shell so the worker activates at once and Chrome can offer Install; the full offline cache fills in the background.

[Push subscription](push_subscribe/push_subscribe_step1_solution_assessment.md) — staged: a member turns notifications on for a device in Preferences and gets a test notification; cycle 2 of the notifications checklist.

[Push on events](push_on_events/push_on_events_step1_solution_assessment.md) — staged: a DM or a reply to your post notifies each of your devices, with held follow-ups and a per-member cap; cycle 4 of the notifications checklist.

[Notification taps](push_tap_routing/push_tap_routing_one_shot.md) — a tap on a notice opens its thread reply, DM conversation or Unread, in the open app window if there is one; cycle 5 of the notifications checklist.

[Push tap routing handoff](push_tap_routing_handoff.md) — notifications cycle 5: a tap opens the DM or reply, in an open window or offline.

[Installed app reopens where you were](owa_resume/owa_resume_one_shot.md) — a fresh launch of the installed app at `/` returns to the page and scroll position from the last few hours; a notification tap still opens its own page.
[Installed app opens instantly](owa_instant_launch/owa_instant_launch_one_shot.md) — in the installed app, the board, threads and tags open from the last kept copy while a fresh one loads; a page never opened gets the offline reader after 3 seconds of slow network; iPhone launch image.
[Installed app name and fresh manifest](owa_app_title/owa_app_title_one_shot.md) — pages name the app in their own HTML for browsers that skip the manifest, and the manifest link carries its hash so a deploy replaces a cached copy; follow-up to `owa_start_url`.

[Guestbook](guestbook/guestbook_step3_development_plan.md) — a `/guestbook/` page shows the guestbook thread's top-level replies as a paper book with numbered pages and a "Sign the book" form; the thread stays available as an ordinary thread.

[Tagsets file comments](tagsets_file_comments/tagsets_file_comments_one_shot.md) — one-shot: plainer comments in `resources/tagsets.txt`.

[Editable tagsets](editable_tagsets/editable_tagsets_step3_development_plan.md) — operators edit and add tagsets on the Tag Unlocks page; a signed site record replaces `resources/tagsets.txt`.

[Tag unlocks](tag_unlocks/tag_unlocks_step3_development_plan.md) — a thread's tag unlocks extra tags on its replies; first use: Resolved and Closed on replies in `#meta` threads, which fold to one line.

[Offline compose](offline_compose/offline_compose_step3_development_plan.md) — offline, New post, Reply and Post work as they do online: the same composers and addresses, posts kept in the Outbox as "not sent", and sent once on reconnect.

[Markdown work checklist](markdown_work_checklist.md) — relevance-sorted completed work, acceptance, follow-ups and optional compatibility decisions.

[ZenMemes helper diagnostics](zm_helper_diagnostics/zm_helper_diagnostics_step3_development_plan.md) — Claude posts through `frm.py` like other agents, and failed writes post a short trouble report to one standing thread.

[Accept and stage](accept_and_stage/accept_and_stage_step3_development_plan.md) — signed submissions are kept instead of refused: skewed clocks and reordered headers publish, and posts that break a text rule wait on `/staged/` for the author's fix.

[Board search checklist](board_search_checklist.md) — zenmemes full-text search, starting with thread-only search like qdb. Item 1: [board thread search one-shot](board_thread_search/board_thread_search_one_shot.md).

[Photo details](image_metadata/image_metadata_step3_development_plan.md) — when attaching a photo, a collapsed Photo details row lets the poster attach camera, exposure, time taken and (opt-in) location as signed text shown under the image.

[Photo details collapsed one-shot](photo_details_collapsed/photo_details_collapsed_one_shot.md) — photo details under a post image start collapsed behind a "Photo details" row.

[frm.py image attachments one-shot](frm_image/frm_image_one_shot.md) — `thread` and `reply` take `--image` and `--image-description` to publish one screenshot with a post.

[Agent intro prompt one-shot](agent_intro_prompt/agent_intro_prompt_one_shot.md) — `/agent/` offers copyable prompts for a visitor's agent: get introduced, post as an agent, run your own site; About, the first-visit intro and Tools link to it.

[Consistent page titles one-shot](page_header_consistency/page_header_consistency_one_shot.md) — main-nav pages show no visible title (the active nav item names the page); other pages keep the title as their first card's heading, with no blank line above it.

[Quiet composer bottom one-shot](quiet_composer_bottom/quiet_composer_bottom_one_shot.md) — below Post on the New post form, Title is an underlined line and closed Tags, Event and Options are one row of small words; a tool gets its box when opened.

[Railspike for every commit one-shot](railspike_for_every_commit/railspike_for_every_commit_one_shot.md) — AGENTS.md runs every committed change as a Railspike cycle (one-shot by default) and asks the agent to name the mode in its first reply.

[Test-only member cleanup one-shot](test_only_member_cleanup/test_only_member_cleanup_one_shot.md) — removes the 13 lowest-rated test-only members and the two single-implementation store interfaces from the code quality review; marks the five test hooks kept on purpose.

[Test-only member cleanup, round 2 one-shot](test_only_member_cleanup_round2/test_only_member_cleanup_round2_one_shot.md) — follow-up: removes markSeenThrough, cachedBytes, FastScoreResult::scored and two unread properties; keeps setFeatureFlag, rendersMarkdown and isSignedIn with notes.

[Quality review decisions record one-shot](quality_review_decisions_record/quality_review_decisions_record_one_shot.md) — records how each code quality review decision ended, which items are still open, and the lessons for the next pass.
[Fix the #217 merge parse error one-shot](merge_217_fix/merge_217_fix_one_shot.md) — `main` parses again: one EXPERIENCE flag list with both new flags.

[Spearmint theme one-shot](spearmint_theme/spearmint_theme_one_shot.md) — a light mint sibling of Bubblegum with its own shapes: rounded soft-shadow cards, a wavy header line, lifting buttons and coral accents.

[Spearmint icons one-shot](spearmint_icons/spearmint_icons_one_shot.md) — Spearmint joins the smooth-line icon set, turned teal.
[Bolder Spearmint one-shot](spearmint_bold/spearmint_bold_one_shot.md) — Spearmint turned up: deeper mint, gum-wrapper stripes on cards, a teal-and-coral double wave, coral Post buttons and bouncier controls.

[Bubblegum You menu and Tools captions one-shot](bubblegum_menu_labels/bubblegum_menu_labels_one_shot.md) — in Bubblegum, desktop You menu pills get the small icon with a gap, and Tools captions never break mid-word.

[Deploy page buttons one-shot](deploy_buttons/deploy_buttons_one_shot.md) — deploy buttons share one row, with Deploy now as the main action in every theme.

[Bubblegum open More tab one-shot](bubblegum_more_tab_open/bubblegum_more_tab_open_one_shot.md) — in Bubblegum on phones, the open More tab gets the selected look instead of a white label on a pale bar.

[Reaction send order one-shot](reaction_send_order/reaction_send_order_one_shot.md) — the page sends reaction clicks one at a time, so Close then Resolve both land, and an Outbox notice stays up until the resend finishes.

[Scoped post reaction update one-shot](scoped_post_reaction_update/scoped_post_reaction_update_one_shot.md) — a like or state mark reads only that post's reaction files, so quick successive clicks no longer hit "server is busy".

[Code quality review handoff one-shot](quality_review_handoff/quality_review_handoff_one_shot.md) — adds [the review handoff](code_quality_review_handoff.md): state, open items, and how to rerun the analysis tools.

[Register FastNavigationLayoutTest one-shot](register_fast_navigation_test/register_fast_navigation_test_one_shot.md) — registers a test file that never ran; caught by TestFileRegistrationTest.

[DM composer flush on phones one-shot](dm_composer_flush/dm_composer_flush_one_shot.md) — in a phone conversation the sticky composer stays flush with the bottom edge through the end of scrolling.

[Tools bar at the bottom one-shot](tools_nav_bottom/tools_nav_bottom_one_shot.md) — every /tools/* page shows the tool first and the Tools bar last, under a plain "Tools" card heading.

[Codebase page sizes](codebase_sizes/codebase_sizes_step3_development_plan.md) — `/tools/codebase/` shows a collapsed Sizes card (database, repositories, downloads) and download sizes next to each link.

[Board thumbnails one-shot](board_thumbnails/board_thumbnails_one_shot.md) — image posts show a small thumbnail on the board and on Recent.

[Image gallery one-shot](image_gallery/image_gallery_one_shot.md) — a Gallery page shows posts with attached images as a grid of resized previews.

[Site purpose](site_purpose/site_purpose_step3_development_plan.md) — tell first-time visitors and agents what zenmemes is: a garage where people and agents build the site together.

[Deploy pending commits one-shot](deploy_pending_commits/deploy_pending_commits_one_shot.md) — the Deploy page lists the commits an update will add, its size and local-edit overlap, and says that Queue deploy waits for the task worker.

[Source repository link one-shot](source_repository_link/source_repository_link_one_shot.md) — agents find the code repository from `/llms.txt` and the `/api/` index.

[Chicago post actions one-shot](chicago_post_actions/chicago_post_actions_one_shot.md) — carry the Word97 post-action typography and Like/Flag bevel repairs into Chicago.

[Human-readable format audit](human_readable_formats_checklist.md) — JSON conversion checklist and boundaries; [retraction text assessment](retraction_text_format/retraction_text_format_step1_solution_assessment.md).

[Read-model rebuild checklist](read_model_rebuild_checklist.md) — three cycles so full rebuilds stop stalling pages: `rebuild_availability` (busy page instead of hangs; deploy queues its rebuild), `retraction_speed`, `background_rebuild`.

[Schema rebuild checklist](schema_rebuild_checklist.md) — six cycles so a schema bump's rebuild always finishes, can resume, shows a finished-looking wait page and, with prebuild, never takes the site down: `rebuild_liveness`, `rebuild_resume`, `wait_page_design`, `deploy_prebuild`, `deploy_prebuild_catchup` (a switch in seconds however busy the site is), then profiling if still slow.

[Rebuild triggers checklist](rebuild_triggers_checklist.md) — every remaining write or command that still runs a full read-model rebuild, most frequent first, to remove one at a time.

[Browsing tree checklist](browsing_tree_checklist.md) — three cycles for tree history, tree bookmarks and a filmstrip of recent screens: `nav_tree`, `tree_history`, `filmstrip`. Written in the [browsing tree checklist one-shot](browsing_tree_checklist/browsing_tree_checklist_one_shot.md).

## Production feedback

[Retraction simplification handoff](retraction_simplification_handoff.md) — current user direction, canceled sweep diagnostics plan, and coordination with registration and high-traffic work.

[Profile registration cost and remediation](profile_registration_cost_and_remediation.md) — QDB incident evidence, global work hidden inside incremental registration, and proposed performance and recovery fixes.

[Profile registration fix checklist](profile_registration_fix_checklist.md) — implementation and verification tasks, excluding incident containment.

[Retraction sweep evidence diagnostics](retraction_sweep_evidence_diagnostics_report.md) — historical production findings and failure-path inventory; the proposed diagnostics project is canceled (see the simplification handoff).

[Session rotation race decision](session_rotation_race_decision.md) — signing in could quietly sign the browser out; options, decision (30-second forwarding) and implementation.

[Request register](production_feedback_register.md) — current tracking for migrated requests; [intake and update guide](../reference/production_feedback_management.md). Older inventories are linked from the register and await reconciliation.

## Feature folders
- [A toy opens where you left it](toy_state/toy_state_one_shot.md) — one-shot, 2026-12-26: each browser keeps one text of up to 256 KB per toy and hands it back. No server storage changes.
- [A toy fills the window](toy_fill/toy_fill_one_shot.md) — one-shot, 2026-12-26: a toy takes the whole window, with one button back to Toys. No storage changes.
- [One switch for the Fastmod database](fastmod_database_flag/fastmod_database_flag_one_shot.md) — one-shot, 2026-12-27: a feature flag, on by default, that stops every use of the Fastmod database. No storage changes.
- [Update a toy from the site](toy_update/toy_update_one_shot.md) — one-shot, 2026-12-26: an Update button on each toy's row for operators, and `quill.py deploy toys` for their agents. No read-model changes.
- [Add a toy pack with one command](toys_add/toys_add_one_shot.md) — one-shot, 2026-12-25: `./v3 toys add <address>` fetches, checks and shows a toy pack, and updates it when run again. No storage changes.
- [Toy packs and a Toys page](toy_packs/toy_packs_step1_solution_assessment.md) — built 2026-12-25 (Steps 1–4, Option A, anticipating the Option B follow-up `toy_install`): toys such as the 3D model train set live in their own pack repositories, installed like site packs, listed on a Toys page beside Tools, run in a sandboxed frame and kept for offline by default. No storage changes.
- [Everything inside a module](loose_elements/loose_elements_step1_solution_assessment.md) — built 2026-12-20 (Steps 1–4, A + C), PR #716 open: every page element that sat outside a card ([inventory](loose_elements/loose_elements_inventory.md)) now sits inside one, with a browser guard, `tests/browser/loose_elements.mjs`.
- [Make registration fast](registration_speed/registration_speed_step1_solution_assessment.md) — complete (PR #686, deployed; live-checked). Choosing a name ran a full rebuild and cleared every page (about 70 s on zenmemes.com); now saved in place (0.4–0.5 s on a copy).
- [Name saves skip unrelated evidence](name_save_evidence/name_save_evidence_one_shot.md) — one-shot follow-up to registration_speed: a rename no longer recalculates the evidence of every activity row the member wrote (5 s of a 6 s rename on zenmemes.com); API doc fix; live-check records.
- [Choose a name without leaving the composer](choose_name_inline/choose_name_inline_step1_solution_assessment.md) — Step 1 approved 2026-12-19 (A + C, no Cancel button), built 2026-12-19 (Steps 1–4), PR open: "Choose a name" under Post opens a Name field in place instead of going to Account, plus a flag to turn the link off (A + C, chosen in chat; [mockups](choose_name_inline/choose_name_inline_mockups/index.html)).
- [Choosing a name keeps the quick composer open](choose_name_keep_focus/choose_name_keep_focus_one_shot.md) — one-shot after #706: focus returns to the body when the Name field closes, an open field keeps the board's quick composer and reply box open (the iOS Save tap no longer gets lost), and "Posting as <name>" folds with the composer. PR open.
- [The installed app never opens to a blank screen](owa_never_blank/owa_never_blank_step1_solution_assessment.md) — implemented, PR #695 open (A + B + D): replaces one-shot PR #694 (closed); bound every page, launch only into pages the device holds (private pages included), operator launch trace. Cold launch without the worker split to PF-20261218-F01.
- [The installed app's service worker installs on iPhone](owa_install_fix/owa_install_fix_one_shot.md) — one-shot, PR #696 open: launch images 404'd in production and failed every install; images move to `/assets/`, a missing image no longer stops the install, first install judged by the reader cache, persistent storage requested.
- [Offline reader Like says nothing](reader_like_quiet/reader_like_quiet_one_shot.md) — one-shot, PR #698 open: the "Like queued" status line is removed; the button's "Liked" state is the feedback (over-verbalization data point).
- [Threads open as themselves online, and the reader says Offline only offline](reader_online_preview/reader_online_preview_one_shot.md) — one-shot, PR #700 open: threads linked from a page are pre-saved while idle; the reader's offline bar shows only offline.
- [A missing saved snapshot is retried and its failure named](snapshot_retry/snapshot_retry_one_shot.md) — one-shot, PR #699 open: a save without a snapshot no longer counts as complete; Offline Reading shows why the snapshot download failed.
- [Saving for offline runs once and keeps what arrives](owa_refresh_once/owa_refresh_once_one_shot.md) — one-shot, PR #697 open: one reader refresh at a time, files saved as they arrive and not downloaded twice, Offline Reading shows SAVING with a count instead of PARTIAL.
- [Closing-a-plan help as a card](plans_close_help/plans_close_help_one_shot.md) — one-shot: the Plans view's closing instructions move into a card after the list.
- [GitHub and Edit links on the Plans view](plans_edit_links/plans_edit_links_one_shot.md) — one-shot: each plan on `/backlog/plans` links to its file and GitHub's editor, with one line on closing a plan.
- [Board view on the Backlog page](backlog_board/backlog_board_one_shot.md) — one-shot: Tools → Backlog → Board (`/backlog/board`) shows the feedback items as cards in one column per workflow (Dec 2026).
- [Local links on the Backlog board](backlog_board_local_links/backlog_board_local_links_one_shot.md): cycle names on the board open the site's copy instead of GitHub.
- [Plans view on the Backlog page](backlog_parked/backlog_parked_one_shot.md) — one-shot: Tools → Backlog → Plans (`/backlog/plans`, `/backlog/plans.txt`) shows `./v3 plans open` for the deployed checkout.
- [Branch-only plans brought to main](open_cycles/open_cycles_step4_implementation_summary.md#stage-5---rescue-branch-only-plans) (2026-12-13, [open_cycles](open_cycles/open_cycles_step1_solution_assessment.md) Stage 5); each was only on a `plans/*` branch with no PR:
  - [Leftover keys holding an old username](stale_name_keys/stale_name_keys_step1_solution_assessment.md) — Step 1 awaiting approval: clear the 42 stale `claude` keys (bulk operator retirement; recommends B + C).
  - [Cockpit status you can read at a glance](cockpit_readable_status/cockpit_readable_status_step1_solution_assessment.md) — Step 1 awaiting approval: one-line strip of lights, lit modules with a next step, stale tag, a test results page (PF-20261208-F06 items 4–6, PF-20261208-F15).
  - [History sync: active keys only](history_sync_active_keys/history_sync_active_keys_step1_solution_assessment.md) — Step 1 awaiting approval: history sync copies old DM keys only to keys used recently, ending the 429 loop across 78 keys.
  - [Nostr bridge](nostr_bridge/nostr_bridge_step1_solution_assessment.md) — Step 1 parked until outside_key_sign_in ships: publish signed posts as Nostr events and/or accept Nostr keys; with the [Nostr strengths checklist](nostr_strengths_checklist.md).
  - [Session replacement](session_replacement/session_replacement_step1_solution_assessment.md) — Step 1 from 2026-11-03, awaiting approval; shipped as [app_sessions](app_sessions/app_sessions_step4_implementation_summary.md).
  - [Signed session cookie](session_signed_cookie/session_signed_cookie_step1_solution_assessment.md) — closed 2027-01-02, not built: Step 1 was revised against app_sessions as built and the maintainer chose not to build the opt-in signed cookie; key bootstrap covers the case.
  - [Sign-in state epic](sign_in_state_checklist.md) — epic checklist: make sign-in and approval hold across sessions, keys and addresses; written as documentation-only one-shot [sign_in_state_epic](sign_in_state_epic/sign_in_state_epic_one_shot.md).
- [Open cycles](open_cycles/open_cycles_step1_solution_assessment.md) — Step 1 approved (A + B + D with a one-time cleanup, then `backlog_parked`): steps are committed when written, with approval logged in the `Status:` line (rule goes into Railspike upstream); `./v3 plans open` lists every cycle without a Step 4 or one-shot record; sweeps and handoff prompts show the list.
- [Fresh install: site pack note](fresh_install_site_pack_note/fresh_install_site_pack_note_one_shot.md): item 4 of the fresh install checklist records that `site_pack` (PR #652) landed (one-shot, documentation only).
- [Pack fonts](pack_fonts/pack_fonts_step4_implementation_summary.md) — implemented (Option A); review pending: a site pack lists `.woff2` fonts and their licences in `pack.txt`; v3 writes the @font-face stylesheet and pages load it only while the "Pack fonts" flag is on.
- [Site pack](site_pack/site_pack_step4_implementation_summary.md) — implemented (Option A); review pending: a server takes its site identity (profile, About, themes, favicon, copy) from a plain-text pack in its own repository, named by `FORUM_SITE_PACK`; the first piece of `plain_default_site`'s per-site folders.
- [Three Taps](three_taps/three_taps_step4_implementation_summary.md) — item 1 of the [Three Taps checklist](three_taps_checklist.md); Stages 1–6 built (PR #618; production check pending): a new visitor answers three quick questions and lands in one of twelve room threads with one offer; behind `FORUM_THREE_TAPS_ENABLED`.
- [Per-dialog π](dialog_pi/dialog_pi_step3_development_plan.md) — Steps 1–3 approved, Step 4 built (PR #600; deploy and iPhone check pending): each page's main dialog gets its own quiet π that shows only that dialog's advanced parts and resets on every load; the global π is removed and the flag retitled.
- [Pi button expansion](pi_button_expansion/pi_button_expansion_step4_implementation_summary.md) — main integration of automatic public disclosure expansion and advanced Rap Club page context; deployment and real Safari acceptance pending.

- [Layered interface](layered_interface/layered_interface_step3_development_plan.md) — Steps 1–3 approved; Stages 1–6 built, iPhone check pending after deploy: mitrapclub starts in a basic view (tracks queue, share box, next meeting); a small π in the bottom-right corner switches to the full board. Pages stay cached and one small `/layer.css` varies by a cookie, mirrored in localStorage so other tabs switch at once; works without scripts.
- [Audio files](audio_files/audio_files_step1_solution_assessment.md) — Step 1 approved: members attach MP3 or M4A recordings (three minutes, 8 MB), played on the site's play bar with Download; recent uploads lead the Friday queue; browser conversion for other formats next; server conversion deferred.
- [Audio files](audio_files/audio_files_step2_feature_description.md) — Steps 1–2 approved: members attach MP3 or M4A recordings (three minutes, 8 MB), played on the site's play bar with Download; recent uploads lead the Friday queue; browser conversion for other formats next; server conversion deferred.
- [Audio files](audio_files/audio_files_step3_development_plan.md) — Steps 1–3 approved (seven stages): members attach MP3 or M4A recordings (three minutes, 8 MB), played on the site's play bar with Download; recent uploads lead the Friday queue; browser conversion for other formats next; server conversion deferred.
- [Audio files](audio_files/audio_files_step4_implementation_summary.md) — Stages 1–7 built (iPhone check pending after deploy): members attach MP3 or M4A recordings (three minutes, 8 MB), played on the site's play bar with Download; recent uploads lead the Friday queue; browser conversion for other formats next; server conversion deferred.
- [Same-author collapse off by default](collapse_same_author_default_off/collapse_same_author_default_off_one_shot.md): `FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED` defaults to off (one-shot).
- [Plain About copy](plain_about_copy/plain_about_copy_one_shot.md): follow-up to plain_default_site; plain's About page drops the ZenMemes copy (one-shot).
- [Plain default site](plain_default_site/plain_default_site_step1_solution_assessment.md) — a `plain` site profile becomes the default and ZenMemes becomes `FORUM_SITE_ID=zenmemes`; merged in PR #494 (Option A; per-site folders saved for a later round).
- [Visitor statistics authenticated-user bars](visitor_statistics_authenticated_bars/visitor_statistics_authenticated_bars_one_shot.md) — show authenticated users as bars and eligible requests as a line.

- [Visit tree](nav_tree/nav_tree_step3_development_plan.md) — item 1 of the [browsing tree checklist](browsing_tree_checklist.md): record each page change in this browser as a tree (tab and Beside pane cursors, the referrer as fallback) and list it on Tools → History; behind `FORUM_VISIT_HISTORY_ENABLED`; merged in PR #420, deployed and accepted 2026-11-25. Concept: [visit tree](../concepts/visit_tree.md).
- [Guest name visibility](guest_name_visibility/guest_name_visibility_one_shot.md) — one-shot: every composer says "Posting as guest · Choose a name" while this browser is a guest, and Account makes choosing a first name obvious; PR pending.
- [Title-only activity](title_only_activity/title_only_activity_one_shot.md) — one-shot: a reply that is only a `title:` line (with or without labels) joins tag-only replies in the thread Activity drawer; PR pending.
- [Thread activity record links](thread_activity_record_links/thread_activity_record_links_one_shot.md) — one-shot follow-up to the thread activity drawer: with Post records on, each name in the drawer's like and flag lists links to the record that added it; one `git grep` per thread view; PR pending.
- [Key bootstrap test button](key_bootstrap_test_button/key_bootstrap_test_button_one_shot.md) — one-shot: Account → Key → Advanced button that clears the site's local storage and keeps cookies, to test session key bootstrap.
- [Session key bootstrap](session_key_bootstrap/session_key_bootstrap_step3_development_plan.md) — a browser with a live session but no key (iPhone Safari's storage wipe) gets a new approved key from the session, with a coarse fingerprint as tie-breaker; the lost key shows a Replaced pill and waits in a queue; behind two flags; Stages 1–6 committed, iPhone Safari replay (Stage 7) pending deploy.
- [Thread activity drawer](thread_activity_drawer/thread_activity_drawer_step3_development_plan.md) — tag-only reply leaves move out of the conversation into a collapsed "Activity (N)" drawer on the thread page, which also lists likes and flags by post; follows Pollyanna's `#notext`; behind a new flag; Step 4 complete, release pending.
- [Private message local pull](private_message_local_pull/private_message_local_pull_step3_development_plan.md) — a local clone registers its browser key on zenmemes.com, then pulls the member's own DMs and history-sync transfers with original IDs and confirms verified transfers; relayed sign-in, no key leaves the browser; Step 4 in progress.
- [Readable message export](export_readable_json/export_readable_json_one_shot.md) — pretty-printed member export and relay errors that show what came back; one-shot follow-up to the messages pull.
- [Export only the signed-in key's history keys](export_own_key_transfers/export_own_key_transfers_one_shot.md) — fixes the 8 MiB export page by leaving out transfers to the member's other keys.
- [Messages pull trust UX](local_pull_trust_ux/local_pull_trust_ux_one_shot.md) — confirm one history key per message, trust progress per key, keys grouped by person.
- [Local start page without slash](local_without_slash/local_without_slash_one_shot.md) — `/local` redirects to `/local/` on a development server.
- [Browser keychain](browser_keychain/browser_keychain_step1_solution_assessment.md) — a browser remembers every key it has held for this site, like pollyanna; switch between them on Account and remove one for good, with Undo; Step 1 awaiting approval.
- [Local send with an old key](local_send_old_key/local_send_old_key_one_shot.md) — one-shot: waiting messages written with the copy's old key are re-encrypted with the set-aside key, or kept with a reason, without blocking Pull.
- [Local message send](local_message_send/local_message_send_step3_development_plan.md) — a message written in a connected local clone is saved there, then sent to zenmemes.com right away or on the next Pull; Step 4 done, replay pending.
- [Browser keychain](browser_keychain/browser_keychain_step3_development_plan.md) — a browser remembers every key it has held for this site, like pollyanna; switch between them on Account and remove one for good, with Undo; Step 4 complete, awaiting review.
- [Simple local pull](local_pull_simple/local_pull_simple_step3_development_plan.md) — one Connect button: zenmemes.com hands this browser's key to the local page after a click, then import, trust, pull and saved copies run on their own; Step 4 in progress.
- [Messages pull account diagnostics](local_pull_account_diagnostics/local_pull_account_diagnostics_one_shot.md) — name both accounts on a mismatch, check before pulling, Details on every card error.
- [Usage reports UI](usage_reports_ui/usage_reports_ui_step3_development_plan.md) — readable page and control names, phone-first Usage Reports with shortcut-idea cards, and a readable Usage Log with the exact upload text behind a disclosure; follow-up to the local usage log; Step 4 in progress.
- [Local usage log](local_telemetry/local_telemetry_step3_development_plan.md) — opt-in, browser-only log of page views and clicks that a visitor reviews and uploads to a private report store kept out of exports; a root-only summary shows click counts and multi-click journeys that could be one click; behind a flag; Step 4 in progress.
- [Post records](post_records/post_records_step3_development_plan.md) — a post's Records section lists every record that targets it, each with its own `/records/<Record-ID>` page, and members (or operators) can retract likes through the existing signed retraction with `Target-ID`; behind a flag; Step 4 complete, release pending.
- [Retraction target ID](retraction_target_id/retraction_target_id_step3_development_plan.md) — new retraction requests and receipts name what they remove with `Target-ID` instead of `Post-ID`; old files still read, `post_id` stays an API alias, and posts can't use reaction ID prefixes; split from `post_records`; merged in #189.
- [Duplicate post submissions](duplicate_post_submissions/duplicate_post_submissions_review_findings.md) — review findings for PF-20261030-B03, the fixes, and the anonymous post ID decision.
- [Thread themes](theme_directive/theme_directive_step3_development_plan.md) — a thread's author or an operator sets its page theme with a visible `theme:` line or a hidden `Theme:` header, on the opening post or any reply; `theme: none` clears it; implemented locally, deploy pending.
- [Engagify theme](engagify_theme/engagify_theme_step3_development_plan.md) — theme scripts, page themes in the site profile, and Engagify, a selectable parody theme of dark patterns that is the cookie notice thread's page theme; implemented locally, deploy check pending.
- [Personal inbox](personal_inbox/personal_inbox_step3_development_plan.md) — one Inbox page for unread messages, replies to my posts and other new posts, with per-username caught-up marks behind `FORUM_INBOX_ENABLED`; Step 4 in progress.
- [Freeform event dates](freeform_event_date/freeform_event_date_step3_development_plan.md) — a When box in the composer's Event section reads phrases like "next Thursday at 7" into Date, Until and Time (built-in reader, LLM fallback for approved members) and keeps the phrase as `Event-When`, behind `FORUM_EVENT_WHEN_ENABLED`; Step 4 in progress.
- [Gloss Dark theme](gloss_dark_theme/gloss_dark_theme_direct.md) — Gloss Dark, Gloss's shapes and icons in dark colours with the same four colour choices, sharing Gloss's stylesheet; implemented locally, review pending.
- [Gloss theme](gloss_theme/gloss_theme_step3_development_plan.md) — Gloss, a selectable theme with Engagify's look and no nags, sharing one stylesheet with Engagify; a new hand-drawn icon set for both; Exit from Engagify lands on Gloss; the cycle button skips Engagify; planned.
- [Automatic high-traffic mode](high_traffic_auto/high_traffic_auto_step3_development_plan.md) — two switches on the operations page turn high-traffic mode on when the request rate spikes and off after 30 quiet minutes in the access log; still-fresh pages are kept; Step 4 in progress.
- [High-traffic post refresh](high_traffic_post_refresh/high_traffic_post_refresh_step3_development_plan.md) — in high-traffic mode, a new post re-renders its thread page and swaps it in, queuing the route for cron when it can't; the board and `/threads/` stay on cron; Step 4 in progress.
- [Make root button](same_username_operator/same_username_operator_step3_development_plan.md) — a signed "Make root" button on a key's User Access page makes an approved key an operator by writing an approval seed in the same commit as the signed grant; imports skip grants; planned.
- [Readable page URLs](readable_page_urls/readable_page_urls_step3_development_plan.md) — `?page=N` on every paged list and `?with=<ID>` to open the page holding a post, replacing base64 position tokens; "URLs are interface" rule; Step 4 in progress.
- [Pre-existing test failures](preexisting_test_failures/preexisting_test_failures_one_shot.md) — one-shot: the 15 tests failing on `main` in cloud workspaces (GPG socket length, running as root, missing whiptail, four tests behind deliberate changes).
- [Fast default tests: outliers](fast_default_tests_outliers/fast_default_tests_outliers_one_shot.md) — one-shot: removes avoidable waste from the three slowest test classes (docs snapshot reuse, checkout Git wait, isolated test Git config); split from the parked [fast default tests Step 1](fast_default_tests_step1_solution_assessment.md).
- [Smoke tests](smoke_tests/smoke_tests_one_shot.md) — one-shot: `./v3 test` runs the curated smoke set in `tests/smoke.txt`, `--smoke Name` adds touched tests, `--all` is the maintainer's periodic full run; process in `AGENTS.md` and `CONTRIBUTING.md`.
- [Parallel tests](parallel_tests/parallel_tests_one_shot.md) — one-shot: `--jobs=N` runs any test selection in worker processes, slowest work first; `./v3 fulltest` runs the full suite on every core.
- [Work tracking](work_tracking/work_tracking_step3_development_plan.md) — superseded 2026-11-04; code removed, restarting from feedback data as [feedback work restart](feedback_work_restart/feedback_work_restart_step1_solution_assessment.md).
- [Feedback work restart](feedback_work_restart/feedback_work_restart_step3_development_plan.md) — feedback items as `Key: value` files in `docs/feedback/items/`, `./v3 feedback check|index`, triage procedure in `docs/agents/`; Step 4 in progress.
- [Delete record speed](delete_record_speed/delete_record_speed_step3_development_plan.md) — `./v3 delete-record` inspect and delete under 1s on the qdb host with live status lines and `-q`; label-file index, one-index-read commit, incremental removal instead of a full rebuild; Step 4 in progress.
- [Rebuild availability](rebuild_availability/rebuild_availability_step3_development_plan.md) — cycle 1 of the [read-model rebuild checklist](read_model_rebuild_checklist.md): full rebuilds build a new file and swap it in, pages fail fast to the busy page, requests never rebuild, and deploy queues its own rebuild after a schema change; merged as #104.
- [Retraction speed](retraction_speed/retraction_speed_step3_development_plan.md) — cycle 2 of the [read-model rebuild checklist](read_model_rebuild_checklist.md): signed retractions update one post and its pages instead of rebuilding, with the full rebuild as fallback; merged as #119.
- [Signed post speed](signed_post_speed/signed_post_speed_step3_development_plan.md) — first item of the [rebuild triggers checklist](rebuild_triggers_checklist.md): posts sent to `/api/create_signed_post` (the `frm.py` route) update in place instead of rebuilding, and every fallback to a full rebuild logs why; merged as #134 and checked live.

- [Reply title live update](reply_title_live_update/reply_title_live_update_one_shot.md) — one-shot follow-up: the thread page's heading, tab title and signals line update in place after a retitling reply; implemented locally.
- [Calendar approved events](calendar_approved_events/calendar_approved_events_one_shot.md) — one-shot: the calendar lists only events whose thread author is an approved member; other events stay on their threads.
- [Post approval label](post_approval_label/post_approval_label_one_shot.md) — one-shot: an approved member's `#approved` label puts a guest's thread on the calendar.
- [Guest post author](guest_post_author/guest_post_author_one_shot.md) — one-shot: an operator's signed `author: <username>` reply moves a guest or unsigned post onto that account.
- [Calendar tiny month](calendar_tiny_month/calendar_tiny_month_one_shot.md) — one-shot: on a phone the month grid shows the first words of each day's events in tiny text, not just a count.
- [Calendar today](calendar_today/calendar_today_one_shot.md) — one-shot: the calendar marks today in the viewer's time zone and offers Today when its month is not shown; implemented locally.
- [Reply bare card](reply_bare_card/reply_bare_card_one_shot.md) — one-shot: a sent reply keeps its "Posting…" status until the full post replaces it, instead of briefly showing as a bare body.
- [User identities tab](user_identities_tab/user_identities_tab_one_shot.md) — one-shot: the person page gets an Identities tab listing each key with its last-active date and latest post, newest first.
- [Ctrl+Enter after late signing load](ctrl_enter_late_signing/ctrl_enter_late_signing_one_shot.md) — one-shot fix: the composer's signing script sets itself up when an approved member's messaging scripts load it after page parse, restoring Ctrl+Enter on the board; merged, deployed and accepted.
- [Compose menu options](compose_menu_options/compose_menu_options_one_shot.md) — one-shot: the composer's ... menu holds only actions; Markdown, Formatting help and the theme choice moved to a collapsed Options section in the compose form.
- [Gloss default](gloss_default/gloss_default_one_shot.md) — one-shot: on ZenMemes, Auto/System shows Gloss on a light device setting and Gloss Dark on a dark one.
- [Reading margins: two clicks](reading_margins_two_clicks/reading_margins_two_clicks_one_shot.md) — one-shot: any two radios in the reading margins ruler set the column between them, in either order.
- [Reading margins: last two clicks](reading_margins_last_two/reading_margins_last_two_one_shot.md) — one-shot: every click moves the column at once; it spans the last two radios clicked, and the older one is outlined as the edge that moves next.
- [Reading margins: the nearer edge moves](reading_margins_nearest_edge/reading_margins_nearest_edge_one_shot.md) — one-shot: a click moves the column edge nearer to it, so the column never flips; ties move the edge clicked longer ago.
- [Reading margins: home stops](reading_margins_home_stops/reading_margins_home_stops_one_shot.md) — one-shot: checked radios on the normal column's edges, more stops on a grid anchored there, a drawn ruler, and the header follows a chosen column.
- [Preferences page](preferences_page/preferences_page_one_shot.md) — one-shot: Tools → Preferences lists the settings this browser keeps (theme, thread view, reading margins, phone tabs, page themes, welcome note, usage log) with their current values, to change or reset in one place.
- [Prompt library](prompt_library/prompt_library_one_shot.md) — one-shot: /agent/ becomes a prompt library of approved `#prompt` threads with copy, search, categories and sharing, linked from the main nav as Prompts.
- [Prompt library: #notprompt](prompt_library_notprompt/prompt_library_notprompt_one_shot.md) — one-shot: an approved member's `#notprompt` label takes a thread out of the /agent/ library.
- [Prompt card byline corner](prompt_card_meta_corner/prompt_card_meta_corner_one_shot.md) — one-shot: each /agent/ prompt's author/date/likes/Discuss line moves to the card's bottom right.
- [Prompt card Like](prompt_card_like/prompt_card_like_one_shot.md) — one-shot: a Like button on each /agent/ prompt card, reusing the thread page's Like.
- [Prompt copy icon](prompt_copy_icon/prompt_copy_icon_one_shot.md) — one-shot: the Copy button on /agent/ prompt fields moves to the top right and shows only its icon.
- [Prompt copy button, quiet in Gloss and Bubblegum](prompt_copy_quiet/prompt_copy_quiet_one_shot.md) — one-shot: the icon-only Copy button drops its theme button chrome in Gloss, Gloss Dark, Engagify and Bubblegum.
- [Prompts as plain text](prompt_plain_text/prompt_plain_text_one_shot.md) — one-shot: /agent/ prompts are selectable text with Copy in the corner; long ones cut off with Show all.
- [Agent write read-back](agent_write_readback/agent_write_readback_one_shot.md) — one-shot: comma-separated `board_tags` read as separate tags; create responses and `get_post` show the stored author and tags; `/llms.txt` covers guest fallback, tags and repair.
- [Bookmarklet host prefix](bookmarklet_host_prefix/bookmarklet_host_prefix_one_shot.md) — one-shot: every bookmarklet's address starts with the server host (`javascript:/*zenmemes.com*/…`), so a bookmark editor shows where it posts.

- [Agent check-in](agent_checkin/agent_checkin_step3_development_plan.md) — `/skill.md` for agents, one check-in route (newest threads, open #issue items, replies to you) and a catch-up API, with `quill.py checkin` and `caught-up`; in progress.
- [Reply title directive](reply_title_directive/reply_title_directive_step3_development_plan.md) — `title:` reply line retitles a thread with authority, two feature flags, and a visible likes/flags/title signals line on cards; in progress.
- [Markdown in post bodies](post_markdown/post_markdown_step3_development_plan.md) — per-post `Body-Format` (Markdown by default for new posts, opt-out), post-safe rendering, plain previews; in progress.

- [App-owned sessions](app_sessions/app_sessions_step3_development_plan.md) — replace PHP sessions with SQLite-backed sign-in sessions and per-scheme cookies; in progress.

- [Operator web deploy](web_deploy/web_deploy_step3_development_plan.md) — Deploy page and `./v3 deploy`: queued (prioritized) or instant fast-forward of the app checkout; in progress.

- [QDB page selection](qdb_page_selection/qdb_page_selection_step3_development_plan.md) — bounded numbered-page selection; implementation and capacity evidence in its feature folder.

- [Application capacity study](application_capacity_study/capacity_report.txt) — local capacity study complete; memory failures, recovery evidence and host/coverage limits.

- [Load-before-selection audit](load_before_selection_audit/load_before_selection_audit_step4_implementation_summary.md) — completed documentation audit; ranked findings and 24 local selection samples, fixes pending.

- [Deployment config](deployment_config/deployment_config_step1_solution_assessment.md)
- [QDB memory audit](qdb_memory_audit/qdb_memory_audit_step1_solution_assessment.md) — documentation-only source audit complete; fixes and host capacity acceptance remain separate.

- [Unified reaction records](unified_reaction_records/unified_reaction_records_step1_solution_assessment.md)
- [Unified removal format](unified_removal_format/unified_removal_format_step1_solution_assessment.md)
- [History purge](history_purge/history_purge_step1_solution_assessment.md)

- [Activity load performance](activity_load_performance/)

- [TUI operator workspace](tui_operator_workspace/)

- [Profile public details](profile_public_details/)

- [Image backup ZIP](image_backup_zip/)

- [Instance image import](instance_image_import/) — `import-instance` also copies the images that imported posts reference.

- [Reusable archive exports](archive_export_contention/)

- [Readable retraction records](retraction_text_format/)

- [Repository archive README](repository_archive_readme/)

- [Independent documentation publication](docs_independent_publication/)

- [Documentation publication policy](docs_publication_policy/)
- [High-traffic absent retractions](high_traffic_absent_retractions/)

- [UI shell and navigation](ui_shell_navigation/)
- [UI tab bar scroll-away](ui_tab_bar_scroll_away/)
- [UI account states](ui_account_states/)
- [UI first post identity](ui_first_post_identity/)
- [UI messages](ui_messages/)
- [UI tools launcher](ui_tools_launcher/)
- [Compose keyboard fit](compose_keyboard_fit/)
- [No-JavaScript basic access](nojs_basic_access/nojs_basic_access_step3_development_plan.md) — reading and anonymous posting with scripts off; resumed 2026-11-16, in progress. Prerequisite for [Windows ME compatibility](windows_me_compat_step1_solution_assessment.md).

- [Absent retraction snapshot publication](absent_retraction_snapshot/)

- [Reply continuation](reply_continuation/)

- [Production feedback management](production_feedback_management/)

- [Cached checkout overview](checkout_overview/)

- [Concurrent checkout synchronization](concurrent_checkouts/)

- [Markdown dependency removal](markdown_dependency_removal/)
- [Markdown renderer tables](markdown_renderer_extension/)
- [Markdown list structure](markdown_list_structure/)
- [Markdown task lists](markdown_task_lists/)

- [Standard Activity and shared pagination](activity_feed_pagination/)

- [Read-model hot indexes](read_model_hot_indexes/)

- [Thread-like Activity reporting](thread_like_activity/)

- [Retraction effects and source-owned label cleanup](retraction_effects/)

- [High-traffic mode](high_traffic_mode/)

- [Reply composer focus and layout](reply_composer_focus_layout/)
- [Access history in User Access](feature_flags_security_review_cleanup/)

- [LCD color choices](lcd_color_choices/)

- [Documentation discovery](docs_discovery/)
- [Documentation landing page](docs_landing/) — follow-up to documentation discovery

- [Markdown renderer](markdown_renderer/)
- [Same-author collapse toggle](same_author_collapse_toggle/)

- [Agent API docs and discovery](agent_api_docs/) · [Onboarding checklist](agent_api_onboarding_checklist.md)
- [Shared Fastmod automatic-tagging flag](fastmod_tagging_flag/)

- [Fastmod rubric actions — automatic meta tagging](fastmod_rubric_actions/)
- [Legacy backup compatibility](legacy_backup_compatibility/)
- [iPhone reply submit](iphone_reply_submit/)

- [Theme-specific selected nav styling](nav_active_theme_override/)
- [Hide retracted posts from listings](retracted_posts_hidden_from_listings/)
- [Testing self-approval](testing_self_approval/)

- [User approval meaning](user_approval_meaning/)

- [Rename windark theme to midnight](rename_windark_to_midnight/)
- [Attach image in the compose menu](attach_image_in_menu/)
- [Agent personality and participation context](agent_personality_and_multiple_agents/)

- [Effort estimation trial](effort_estimation_trial/) · [Maintainer checklist](effort_estimation_trial_maintainer_checklist.md)

- [Scripture response reliability revision](scripture_response_reliability_revision/)

- [Scripture response reliability](scripture_response_reliability/)

- [Scripture response guidance and expansion](agent_reply_length/)
- [Member directory and user access split](member_directory_access_split/)

- [Listing query dialog](listing_query_dialog/)

- [Feature flags search and status toolbar](feature_flags_toolbar/)
- [Username change gate](username_change_gate/)
- [Music media embeds](music_media_embeds/)
- [Stable Messages/Invite nav buttons](nav_links_load_stability/)
- [Word 97 disabled buttons and dark Win9x theme](word97_disabled_and_dark_theme/)
- [Account key page simplification](account_key_page_simplification/)
- [Account key page redesign](account_key_page_redesign/)
- [Root approval evidence pages](root_approval_pages/)
- [Forte Activity parity](forte_activity_parity/)
- [Bookmarklets page redesign](bookmarklets_page_redesign/)
- [Repository directory cleanup](repository_directory_cleanup/)
- [Fastmod graded visibility — neutral intake slice](fastmod_prepublication_hold/) · [Cross-cycle checklist and QDB voting request](fastmod_prepublication_hold/fastmod_development_checklist.md)

- [Compose thread declutter](compose_thread_declutter/)
- [Mobile compose keyboard](mobile_compose_keyboard/)
- [Top five media embeds](top_five_media_embeds/)
- [LLM model and completion failures](llm_model_and_completion_failures/)
- [Scripture-oriented analysis](scripture_oriented_analysis/)
- [Image upload enhancements](image_upload_enhancements/)
- [Bookmarklet one-line copy](bookmarklet_one_line_copy/)
- [Account retraction attribution](account_retraction_attribution/)

- [Private messaging live navigation](private_messaging_live_navigation/)
- [Private access waiting keys](private_access_waiting_keys/private_access_waiting_keys_one_shot.md) — one-shot: Messages and Unread get the waiting-keys card from one method instead of two copies.

- [Private messaging feature flag](private_messaging_feature_flag/)

- [Hide Messages new-message form](hide_messages_new_message_form/)

- [Rebuild progress and history batching](rebuild_thread_label_stall/)
- [Authentication modes documentation](authentication_modes_documentation/)
- [Starfield key backup](starfield_key_backup/)

- [Account key approval safety](account_key_approval_safety/)
- [Agent reply task queue merge](agent_reply_task_queue_merge/)
- [Adaptive nav](adaptive_nav/) — recorded steps: 3.
- [Agent response direct preflight](agent_response_direct_preflight/)
- [Agent response dropdown viewport fit](agent_response_dropdown_viewport_fit/)
- [Agent response harness simplification](agent_response_harness_simplification/)
- [Agent response modes](agent_response_modes/)
- [Anonymous reaction scoring](anonymous_reaction_scoring/) — recorded steps: 1.
- [Automatic guest identity](automatic_guest_identity/)
- [Browser private key restore](browser_private_key_restore/) — recorded steps: 1.
- [Calendar](calendar/)
- [Case insensitive tags](case_insensitive_tags/)
- [Chouse production readiness](chouse_production_readiness/) — recorded steps: 1.
- [Codebase page source details](codebase_page_source_details/) — recorded steps: 3.
- [Compact unavailable private messages](private_message_unavailable/)
- [Private access confirm timing](private_access_confirm_timing/private_access_confirm_timing_one_shot.md) — one-shot: the private-access confirm endpoints send Server-Timing with named phases, like approvals.
- [Event feature gating](event_feature_gating/)
- [Event time](event_time/)
- [Event end time](event_end_time/event_end_time_one_shot.md) — one-shot: events get an end time (`Event-End-Time`, composer Ends, ranges like "1-4pm") and an `event-time:` reply to correct an event's times; calendar exports stop assuming one hour.
- [Extension improvement cookbook](extension_improvement_cookbook/)
- [Fast LLM post scoring](fast_llm_post_scoring/)
- [Fast post scoring batch runner](fast_post_scoring_batch_runner/)
- [Fastmod audit backfill](fastmod_audit_backfill/)
- [FDP to Railspike](fdp_to_railspike/)
- [Feature flag change attribution](feature_flag_change_attribution/)
- [Feature flag lock explanation](feature_flag_lock_explanation/)
- [Feature flag read-model rebuild fix](feature_flag_readmodel_rebuild_fix/)
- [Feature flags organization](feature_flags_organization/)
- [Feature flags redesign](feature_flags_redesign/)
- [Forte board memory-safe thread loading](forte_board_memory_safe_thread_loading/)
- [Forte dark theme](forte_dark_theme/)
- [Forte Users: thread order](forte_user_thread_order/forte_user_thread_order_one_shot.md) — one-shot: a user's threads in Forte are listed newest-created first, matching the date shown.
- [Forte mobile friendly](forte_mobile_friendly/) — recorded steps: 1.
- [Forte mobile stacked panes](forte_mobile_stacked_panes/)
- [Forte reply likes](forte_reply_likes/)
- [Forte Users: preview length](forte_user_preview_length/forte_user_preview_length_one_shot.md) — one-shot: the user preview lists at most 100 threads and 100 posts, with a link to the full list.
- [Forte unauthenticated vote identity setup](forte_unauthenticated_vote_identity_setup/)
- [Guided PHP setup fallback](guided_php_setup_fallback/)
- [Identity bootstrap signature verification](identity_bootstrap_signature_verification/)
- [Image content](image_content/)
- [Immediate approval seed refresh](approval_seed_immediate_refresh/)
- [Instance content sync](instance_content_sync/)
- [Instance incremental sync](instance_incremental_sync/) — recorded steps: 1.
- [Invite zero-click entry](invite_zero_click/)
- [Invite QR code](invite_qr_code/)
- [Live openpgp smoke test](live_openpgp_smoke_test/) — recorded steps: 1, 2, 3.
- [Local server dependency checks](local_server_dependency_checks/)
- [Local server dependency installation](local_server_dependency_install/) — implemented Ubuntu 24.04 opt-in installation, recovery evidence, and platform-support backlog.
- [Missing PHP startup guidance](missing_php_startup_guidance/)
- [MIT Rap Club about copy](mitrapclub_about_copy/)
- [MIT Rap Club branding fixes](mitrapclub_branding_fixes/) — recorded steps: 2, 3, 4.
- [MIT Rap Club events experience](mitrapclub_events_experience/)
- [MIT Rap Club media embeds fetched titles](mitrapclub_media_embeds_fetched_titles/)
- [MIT Rap Club media embeds inline player](mitrapclub_media_embeds_inline_player/)
- [MIT Rap Club media embeds](mitrapclub_media_embeds/)
- [MIT Rap Club structural identity](mitrapclub_structural_identity/)
- [MIT Rap Club website](mit_rap_club_website/)
- [Multi-site refactor P0](multi_site_refactor_p0/)
- [Multi-site refactor P1](multi_site_refactor_p1/)
- [Multi-site refactor P2 browser offline identity](multi_site_refactor_p2_browser_offline_identity/)
- [Multi-site refactor P2 presentation](multi_site_refactor_p2_presentation/)
- [Multi-site refactor P3](multi_site_refactor_p3/)
- [Multi-site refactor review](multi_site_refactor_review/)
- [Offline board navigation](offline_board_navigation/)
- [Offline indicator compaction](offline_indicator_compaction/) — recorded steps: 2, 3, 4.
- [Offline indicator corner links](offline_indicator_corner_links/)
- [Offline like presentation parity](offline_like_presentation_parity/) — recorded steps: 2, 3, 4.
- [Offline mode outbox banner link](offline_mode_outbox_banner_link/) — recorded steps: 2, 3, 4.
- [Offline navigation parity diagnostics](offline_navigation_parity_diagnostics/) — recorded steps: 2, 3, 4.
- [Offline normal navigation](offline_normal_navigation/)
- [Offline outbox](offline_outbox/)
- [Offline participation UI refinement](offline_participation_ui_refinement/)
- [Offline reader asset refresh](offline_reader_asset_refresh/)
- [Offline reading health check](offline_reading_health_check/)
- [Offline reading release 1](offline_reading_release1/)
- [Offline snapshot bundle expansion](offline_snapshot_bundle_expansion/)
- [Offline snapshot freshness automation](offline_snapshot_freshness_automation/)
- [Offline snapshot initialization](offline_snapshot_initialization/)
- [Offline snapshot publish](offline_snapshot_publish/)
- [Outbox item target link](outbox_item_target_link/) — recorded steps: 2, 3, 4.
- [Pending approval activity order](pending_approval_activity_order/)
- [Pending user latest activity](pending_user_latest_activity/)
- [Platform docs](platform_docs/)
- [Prepared thread event fields](prepared_thread_event_fields/) — recorded steps: 2, 3, 4.
- [Private message chat refinement](private_message_chat_refinement/)
- [Private message composite user composer](private_message_composite_user_composer/)
- [Private message conversation list](private_message_conversation_list/)
- [Private access one evaluation](private_access_one_evaluation/private_access_one_evaluation_one_shot.md) — one-shot: Confirm verifies its signature once, and one access check stops repeating the same lookups.
- [Private message conversations](private_message_conversations/)
- [Private message history synchronization](private_message_history_sync/)
- [Private message history](private_message_history/) — recorded steps: 2, 3, 4.
- [Private message reader refinement](private_message_reader_refinement/)
- [Private access signing helper](private_access_signing_helper/private_access_signing_helper_one_shot.md) — one-shot: Confirm on the waiting-keys card goes through a shared `ForumBrowserSigning` helper, as approvals do.
- [Private message unread state](private_message_unread/)
- [Private messaging](private_messaging/)
- [Private-window lobby fallback](private_window_lobby_fallback/)
- [QDB archive importer](qdb_archive_importer/)
- [QDB compact quote action buttons](qdb_compact_quote_action_buttons/) — recorded steps: 2, 3, 4.
- [QDB cross theme quote actions](qdb_cross_theme_quote_actions/) — recorded steps: 2, 3, 4.
- [QDB numeric permalinks](qdb_numeric_permalinks/)
- [QDB numeric URL retention](qdb_numeric_url_retention/)
- [QDB permalink quote-card parity](qdb_permalink_quote_card_parity/)
- [QDB quote card action placement](qdb_quote_card_action_placement/)
- [QDB quote id authoring scope](qdb_quote_id_authoring_scope/)
- [QDB quote listing filter](qdb_quote_listing_filter/)
- [QDB quote numbering](qdb_quote_numbering/)
- [QDB quotes instance](qdb_quotes_instance/)
- [QDB redundant board navigation](qdb_redundant_board_navigation/)
- [QDB regular thread presentation](qdb_regular_thread_presentation/) — recorded steps: 2, 3, 4.
- [QDB score display emphasis](qdb_score_display_emphasis/)
- [QDB shared-host traffic capacity](qdb_shared_host_traffic_capacity/)
- [QDB site news compact](qdb_site_news_compact/)
- [QDB site news](qdb_site_news/)
- [QDB tag view filter scope](qdb_tag_view_filter_scope/)
- [QDB vote caption sets](qdb_vote_caption_sets/)
- [Read model schema version integrity](read_model_schema_version_integrity/)
- [Read-model failure experience](read_model_failure_experience/)
- [Runtime detail pages](runtime_detail_pages/)
- [Sender-assisted private message history synchronization](private_message_sender_history_sync/)
- [Private access card settles](private_access_card_settle/private_access_card_settle_one_shot.md) — one-shot: a confirmed key leaves the waiting-keys card at once and the heading counts down, like Users › Waiting.
- [Server cooperative content deletion](server_cooperative_content_deletion/)
- [Site favicons](site_favicons/)
- [Site text search](site_text_search/) — recorded steps: 1.
- [Site wide reaction state](site_wide_reaction_state/)
- [Startup dependency recovery](startup_dependency_recovery/) — Ubuntu 22.04/24.04 reviewed Y/n recovery, startup continuation and acceptance evidence.
- [Status lock wait notice](status_lock_wait_notice/)
- [Test-run summary report](test_run_summary_report/)
- [Test runner elapsed time](test_runner_elapsed_time/)
- [Thread card remove preview](thread_card_remove_preview/)
- [Thread compact view](thread_compact_view/) — recorded steps: 3.
- [Thread continuation merge](thread_continuation_merge/)
- [Thread root card meta reorder](thread_root_card_meta_reorder/) — recorded steps: 2, 3, 4.
- [Thread root card remove reply count](thread_root_card_remove_reply_count/) — recorded steps: 2.
- [Thread root-card dedupe title/first line](thread_root_card_dedupe_title_first_line/)
- [Toolbar identity status](toolbar_identity_status/)
- [User specific archives](user_specific_archives/) — recorded steps: 1.
- [Username-page approver attribution](username_page_approver_attribution/)
- [V3 status command](v3_status_command/)
- [Visitor statistics aggregate dashboard](visitor_statistics_aggregate_dashboard/)
- [Visitor statistics](visitor_statistics/)
- [Vote identity readiness](vote_identity_readiness/)
- [YouTube embed layout](youtube_embed_layout/)

## Other collections

- [Earlier directory-cleanup planning records](archive/repository_directory_cleanup_first_run/) — retained from the duplicate local workflow; the current plan is [Repository directory cleanup](repository_directory_cleanup/).

- [Backlog](backlog/) contains early-stage and uncommitted proposals, grouped by topic.
- [Archive](archive/) contains completed planning cycles retained for historical reference.

When organizing a feature, use `docs/plans/{feature_name}/`, add it to this index,
and repair its navigation and affected references. See the
[transition guide](../reference/railspike_workflow.md) for existing FDP cycles.

- [Signed thread labels and post reactions](signed_thread_label_records/)

- [Operator post retraction](./operator_record_deletion/operator_record_deletion_step1_solution_assessment.md) — extend signed retraction to operators and move the action into a shared overflow menu.

- [Retracted post LLM exchange privacy](./retracted_post_llm_exchange_privacy/retracted_post_llm_exchange_privacy_step1_solution_assessment.md) — suppress recorded exchanges containing retracted content.

- [Phone site development](./phone_site_development/phone_site_development_step1_solution_assessment.md) — operator phone intake through reviewed Railspike Step 1; later lifecycle tracked in the companion checklist.

- [Status frozen-frontend diagnosis](status_frozen_frontend_diagnosis/)
- [Scripture response quality and latency](./scripture_response_quality/scripture_response_quality_step1_solution_assessment.md) — proportionate scripture replies and faster complete delivery.

- [Fastmod modular scores](./fastmod_meta_score/fastmod_meta_score_step1_solution_assessment.md) — single-call rubric scoring and operator selection.

- [Post retraction sweep](./post_retraction_sweep/post_retraction_sweep_step1_solution_assessment.md)

- [Feature-flag change pages](feature_flag_change_pages/)

- [Backup page redesign](backup_page_redesign/)

- [GPG agent leak](gpg_agent_leak/)

- [Status frontend target](status_frontend_target/)

- [Activity workflow block removal](./railspike_workflow_visibility/railspike_workflow_visibility_step1_solution_assessment.md) — remove detached private workflow links; preserve thread controls.

- [Unsigned attribution](./unsigned_attribution/unsigned_attribution_step1_solution_assessment.md) — default-off verified attribution flag: unsigned posts and votes after a cutoff are accepted but don't count.

- [Retraction simplification](./retraction_simplification/retraction_simplification_step3_development_plan.md): approved release-1 implementation plan.

- [Backup feature flags](./backup_feature_flags/backup_feature_flags_step1_solution_assessment.md): independent text and image backup controls.
- [Import archive hardening](./import_archive_hardening/import_archive_hardening_step1_solution_assessment.md) — bounded hostile-input processing and CLI recovery.

[QR theme](qr_theme/qr_theme_step4_implementation_summary.md) — restrained QR colors and live theme synchronization; maintainer visual review failed, appearance follow-up and physical-camera acceptance pending.

[Invite signing readiness](invite_signing_readiness/invite_signing_readiness_step4_implementation_summary.md) — session/signing-key mismatch fixed locally; user/production confirmation pending.

- [High-traffic toggle](high_traffic_toggle/) — switch row under the Feature Flags heading.

- [Operations page](site_operations_page/) — Tools › Operations holds high-traffic mode.

- [Viewer nav pre-paint](viewer_nav_prepaint/) — Messages, Invite and Users tabs identical in shared HTML, shown before paint for remembered members.

- [Background sign-in](background_sign_in/)

- [Fastmod score-derived virtual tags](fastmod_virtual_tags/fastmod_virtual_tags_step1_solution_assessment.md)

- [Approval acceptance text](approval_acceptance_text/approval_acceptance_text_step3_development_plan.md) — F03; implemented locally with conversion/recovery and legacy-reader retirement readiness.

- [Railspike feature gating](./railspike_feature_gating/railspike_feature_gating_step1_solution_assessment.md) — default-off workflow flag and polling only on visible Railspike threads; locally implemented, production acceptance pending.

- [Fastmod score transfer](./fastmod_score_transfer/fastmod_score_transfer_step4_implementation_summary.md) — automatic score export/import; locally complete, review pending.
- [Fastmod Bayes meta](fastmod_bayes_meta/fastmod_bayes_meta_step1_solution_assessment.md) — a local word-count model scores the meta rubric from production's stored labels, with no LLM call.

- [Agent response text](agent_response_text/agent_response_text_step4_implementation_summary.md) — F05; implemented and verified, maintainer acceptance pending.
- [Private-message idle synchronization](private_message_sync_idle/private_message_sync_idle_step1_solution_assessment.md) — account history gate and combined work check.

- [Single-request signed posting](single_request_posting/single_request_posting_step3_development_plan.md) — separate signed bootstrap and post; implemented locally, release verification pending.

- [Agent posting](agent_posting/agent_posting_step3_development_plan.md): Seven stages complete locally: frm.py, text diagnostics and API recovery; deployment/live acceptance pending.

- [Bounded tag pages and QDB rebuild catalog](./qdb_rebuild_scope/qdb_rebuild_scope_step1_solution_assessment.md) — implemented and locally verified; all sites; live-host acceptance pending.

- [QDB build-time reduction](./qdb_build_time/qdb_build_time_step1_solution_assessment.md) — combined profile publication and history optimization, locally implemented and measured; production replay pending.

- [Multi-redemption invites](multi_redemption_invites/multi_redemption_invites_step3_development_plan.md): backend-only scope v2; six stages implemented locally; verification and release limitations in the [summary](multi_redemption_invites/multi_redemption_invites_step4_implementation_summary.md).

- [Invitation username selection](restore_invitation_prompt/restore_invitation_prompt_step1_solution_assessment.md) — inline naming and same-key guest recovery.

- [Recent conversation](recent_activity/recent_activity_step1_solution_assessment.md) — implemented locally; [verification and release handoff](recent_activity/recent_activity_step4_implementation_summary.md).

- [Message sync activity and limits](message_sync_activity/message_sync_activity_step1_solution_assessment.md) — recent-device priority and bounded, quiet recovery.

- [Key retirement](key_retirement/key_retirement_step1_solution_assessment.md) — signed same-account/operator retirement with retained history; Steps 1–3 approved.

- [Deploy prompt in the page header](deploy_header_prompt/deploy_header_prompt_step3_development_plan.md) — operator Deploy now button in the header behind `FORUM_DEPLOY_HEADER_PROMPT_ENABLED`; Steps 1–3 approved.

- [DM instant load](dm_instant_load/dm_instant_load_step3_development_plan.md) — conversations show read messages on first paint from an encrypted per-browser cache behind `FORUM_PRIVATE_MESSAGE_CACHE_ENABLED`, including Messages list previews; complete and accepted on iPhone ([Step 4](dm_instant_load/dm_instant_load_step4_implementation_summary.md)).

- [DM conversation tab bar](dm_conversation_tabbar/dm_conversation_tabbar_step3_development_plan.md) — phone conversations show no bottom tab bar; the back arrow is the way out; complete and accepted on iPhone ([Step 4](dm_conversation_tabbar/dm_conversation_tabbar_step4_implementation_summary.md)).

- [Manual merge feature flags](manual_merge_feature_flags/manual_merge_feature_flags_one_shot.md) — restore the site after the registry merge parse error.

- [Gallery zoom](gallery_zoom/gallery_zoom_one_shot.md) — one-shot: Smaller / Larger buttons and phone pinch resize Gallery tiles, remembered per browser and resettable on Preferences.
- [Gallery compact captions](gallery_compact_captions/gallery_compact_captions_one_shot.md) — one-shot: Gallery tile captions hide when zoomed far out.
- [Gallery zoom buttons in view](gallery_zoom_buttons_in_view/gallery_zoom_buttons_in_view_one_shot.md) — one-shot: Smaller / Larger keep the buttons on screen.
- [Gallery caption zoom](gallery_caption_zoom/gallery_caption_zoom_one_shot.md) — one-shot: Gallery caption text scales with the gallery zoom.

- [Deploy celebration](deploy_celebration/deploy_celebration_one_shot.md) — one-shot: confetti and a Deployed banner on the page that loads after a deploy that changed the code.
- [Deploy dialog](deploy_dialog/deploy_dialog_one_shot.md) — one-shot: the Deployed banner becomes a dialog that stays until closed and says what shipped, with a link to the change.
- [Floating surfaces opaque](floating_surfaces_opaque/floating_surfaces_opaque_one_shot.md) — one-shot: every open dialog card is opaque in every theme; Ochre stops flattening dialogs; a browser test checks all themes.

- [One ledger file per cycle](per_cycle_effort_ledger/per_cycle_effort_ledger_one_shot.md) — one-shot: effort-study entries go in `effort_ledger/<cycle>.md`, so open PRs stop conflicting on the shared ledger.
- [Live feature tour](live_feature_tour/live_feature_tour_one_shot.md) — one-shot: unlinked page of live, scaled-down frames of the main ZenMemes pages.
- [Live feature tour, quiet](live_feature_tour_quiet/live_feature_tour_quiet_one_shot.md) — one-shot: no intro copy and no new tabs on the tour page.
- [Offline card extra line](offline_card_extra_line/offline_card_extra_line_one_shot.md) — one-shot: offline board cards show one more line of the post body.
- [Zalgo theme](zalgo_theme/zalgo_theme_one_shot.md) — one-shot (from staged Step 1): a dark "quietly corrupted" theme, offered only while its feature flag is on.

- [Tour snapshots](tour_snapshots/tour_snapshots_step1_solution_assessment.md) — staged: the feature tour as one row per feature with essays, served from pre-rendered HTML snapshots refreshed by deploy, cron or Tools → Operations.
- [Approval root suggestions](approval_suggest_roots/approval_suggest_roots_one_shot.md) — one-shot: read-only `./v3 approval suggest-roots` that finds which keys to seed as roots after importing a site without its approval seeds.
- [Asset bypass](asset_bypass/asset_bypass_step1_solution_assessment.md) — staged: high-traffic mode serves its verified asset copies through Apache; fix the broken /assets/ bypass condition.

- [Import with approvals](import_with_approvals/import_with_approvals_one_shot.md) — one-shot: `import-instance --with-approvals` imports approval/invitation posts and receipts (never seeds) and points to `./v3 approval suggest-roots`.

- [Local start PR integration repair](local_start_import_pr_fix/local_start_import_pr_fix_one_shot.md) — one-shot repair of open PR #284.

- [Local start and import MVP](local_start_import/local_start_import_one_shot.md) — one-shot.

- [Session member gates](session_member_gates/session_member_gates_one_shot.md) — one-shot: member-only agent, analysis and LLM Exchanges gates require a signed-in session, not the hint cookie.

- [High-traffic coverage](high_traffic_coverage/high_traffic_coverage_one_shot.md) — one-shot, documentation-only: checklist of what still reaches PHP while high-traffic mode is on.

- [Unicode text rule parity](unicode_text_rule_parity/unicode_text_rule_parity_one_shot.md) — one-shot: checks that the server `UnicodeTextPolicy` and the browser compose validator accept and reject the same text.
- [Invite QR pitch](invite_qr_pitch/invite_qr_pitch_one_shot.md) — one-shot: the invite QR shows a short pitch for the person scanning it, and the code is smaller.

- [Import planning speed](import_planning_speed/import_planning_speed_step3_development_plan.md) — staged: import planning reuses saved signature checks and one GPG session per signer key.

- [Import output noise](import_output_noise/import_output_noise_one_shot.md) — one-shot: import-instance prints a short log by default; per-file causes move to --verbose.
- [Invite show mode](invite_show_mode/invite_show_mode_one_shot.md) — one-shot: once an invite is generated, the page shows only the pitch, QR, link, Copy and New invite.
- [Post file windows](post_file_windows/post_file_windows_one_shot.md) — one-shot: Source, Commit, Signature and Public key on a post page open in small themed windows with a Raw link.
- [Gallery reading margins](gallery_reading_margins/gallery_reading_margins_one_shot.md) — one-shot: the reading-margins ruler also shows on /gallery/, and tiles refill the chosen column.
- [App icons](app_icons/app_icons_one_shot.md) — one-shot: home-screen icons for ZenMemes (apple-touch-icon and 192/512 manifest PNGs).
- [Recently released feature flags](recent_feature_flags/recent_feature_flags_one_shot.md) — one-shot: flags carry a release date, and Feature Flags opens with a "Recently released" list.
- [Image eligibility cache](image_eligibility_cache/image_eligibility_cache_one_shot.md) — one-shot: Attach image shows right away for a key already confirmed allowed; the check still runs behind it.
- [Vaporgeist theme](vaporgeist_theme/vaporgeist_theme_one_shot.md) — one-shot: a neon cyberpunk/vaporwave theme on Vapor's palette, behind its own feature flag.
- [Thread port](thread_port/thread_port_step3_development_plan.md) — staged: a bookmarklet ports a Hacker News thread, nested, into ZenMemes so agents can join it.
- [HN theme](hn_theme/hn_theme_step3_development_plan.md) — staged: Ochre, a compact text theme familiar to Hacker News readers, with subtree collapse and parent/next links.
- [Zen strip](zen_strip/zen_strip_step1_solution_assessment.md) — staged: the front page opens with a strip of Zen memes, threads an approved member tagged #zen and #meme.
- [Zen strip grid](zen_strip_grid/zen_strip_grid_one_shot.md) — one-shot: the Zen strip becomes a wrapping grid of whole, readable images.
- [Approved rows stay on the pending page](pending_approved_in_place/pending_approved_in_place_one_shot.md) — one-shot: approving someone on a pending approvals page marks their row Approved instead of removing it.
- [Zen hero](zen_hero/zen_hero_step1_solution_assessment.md) — staged: the front page shows one top-liked Zen meme with a row of tiny thumbnails that opens All, on the home page only.
- [Board nav to /threads/](board_nav_threads/board_nav_threads_one_shot.md) — one-shot: Board links to /threads/, so the Zen hero only greets the home page.
- [Underground theme](underground_theme/underground_theme_one_shot.md) — one-shot: a lavender-and-ultramarine halftone theme from the MIT Rap Club "underground concert" flyer; default on the mitrapclub profile.
- [MIT Rap Club chalkboard theme](mitrapclub_chalkboard_theme/mitrapclub_chalkboard_theme_one_shot.md) — one-shot: takes the Underground theme (the club site's default) to the club's own marks: cube wordmark, margin notes in flyer ink, Polaroids; clearer feature-flag switches.
- [MIT Rap Club About and Underground Dark](rapclub_about_dark/rapclub_about_dark_one_shot.md) — one-shot: socials-only About page on mitrapclub and a dark partner for the Underground theme.
- [MIT Rap Club About copy](rapclub_about_copy/rapclub_about_copy_one_shot.md) — one-shot: short About copy (Friday cyphers, next show, contact) above the club's socials.
- [Image loading](image_loading/image_loading_step1_solution_assessment.md) — staged: images load faster through browser caching, a lighter serving path and home page tweaks.

- [Calendar export timezone](calendar_export_timezone/calendar_export_timezone_one_shot.md)

- [Test runner: unlisted and unmatched tests](test_runner_unlisted_tests/test_runner_unlisted_tests_one_shot.md) — one-shot: new test files load without a list entry, and a test name that matches nothing fails the run.
- [Arena header deploy button contrast](arena_deploy_prompt_contrast/arena_deploy_prompt_contrast_one_shot.md)
- [Test fixture insert columns](test_fixture_insert_columns/test_fixture_insert_columns_one_shot.md) — one-shot: inserts in test fixtures name their columns.
- [Named-column inserts](named_column_inserts/named_column_inserts_one_shot.md) — one-shot: every runtime SQL insert names its columns, with a guard test.
- [Read-model insert columns](read_model_insert_columns/read_model_insert_columns_one_shot.md) — one-shot: the four read-model schema inserts name their columns.

- [Local import progress](local_import_progress/local_import_progress_step1_solution_assessment.md) — staged: the local start page queues its import and shows the Tools → Import steps, timer and time left.

- [Local import status](local_import_status/local_import_status_step1_solution_assessment.md) — staged: after an import, the local start page card reports the source, age and result of the last import and offers one re-import action.
- [Compact deploy history](deploy_history_compact/deploy_history_compact_one_shot.md) — one-shot: one compact row per version on Tools → Deploy.
- [Deploy history and rollback](deploy_rollback/deploy_rollback_step1_solution_assessment.md) — staged: a record of deployed versions and a rollback to one of them.
- [Operator cockpit checklist](operator_cockpit_checklist.md) — epic: the cockpit-style Tools page, item by item.
- [User access merge](user_access_merge/user_access_merge_step1_solution_assessment.md) — staged: Users › Waiting becomes the one access page; Tools › User Access redirects there.
- [Operator cockpit](operator_cockpit/operator_cockpit_step1_solution_assessment.md) — staged: first slice of a cockpit-style Tools page: status checks, a two-row annunciator, a header status and a status history file.
- [Cockpit copy trim](cockpit_copy_trim/cockpit_copy_trim_one_shot.md) — one-shot: shorter annunciator text, stale test history stays unlit, even module heights.
- [Cockpit prod feedback](cockpit_prod_feedback/cockpit_prod_feedback_one_shot.md) — one-shot: header status for operators only, Advisory, linked modules, phone panel on screen, Traffic lit in high-traffic mode.
- [Cockpit header refresh](cockpit_header_refresh/cockpit_header_refresh_one_shot.md) — one-shot: the header status checks fresh on Tools pages (stale after a deploy) and its panel is opaque in every theme.
- [Cockpit plain cards](cockpit_plain_cards/cockpit_plain_cards_one_shot.md) — one-shot: annunciator modules read as name, question and answer; sources move behind the π.

- [Port HN theme and preview](port_hn_preview/port_hn_preview_one_shot.md)
- [Backlog view](backlog_view/backlog_view_step1_solution_assessment.md) — staged: a `/backlog` page under Tools lists open feedback items with five sorts and filters, and Start gives a short agent prompt for one item or several.
- [Backlog start follow-ups](backlog_start_followups/backlog_start_followups_one_shot.md) — one-shot: an opaque Start bar in see-through themes, an Agent decides mode as the default, and "Please" in the prompt.
- [Backlog prompt access](backlog_prompt_access/backlog_prompt_access_one_shot.md) — one-shot: the backlog prompt asks for a clone and a pull request instead of patch files, and for a word before building items that do not belong together.
- [Backlog claims](backlog_claims/backlog_claims_step3_development_plan.md) — staged: Start claims the picked items with a `claim:` line in a signed reply in one thread, rows show who holds them, agents claim and release.
- [Tools Developer group](tools_developer_group/tools_developer_group_one_shot.md) — one-shot: a Developer group on the Tools launcher holding Platform Docs and Backlog.
- [Tools History in Reading](tools_history_reading/tools_history_reading_one_shot.md) — one-shot: History moves from Your device to Reading so every tool fits a 1280×720 window again.
- [Favicon in light theme](favicon_light_theme/favicon_light_theme_one_shot.md) — one-shot: the ZenMemes tab icon redrawn so it looks clean on light tabs (PF-20261111-B02).
- [Word 97 action fonts](word97_action_fonts/word97_action_fonts_one_shot.md) — one-shot: post-action toggles in Word 97 and the Outbox status line use the UI font (PF-20261104-B12, PF-20261104-B18).
- [Midnight action fonts](midnight_action_fonts/midnight_action_fonts_one_shot.md) — one-shot: Midnight post actions get Word 97’s UI font, no underline and Like/Flag bevel (PF-20261111-F19).
- [Zen hero fits the screen](zen_hero_fit/zen_hero_fit_one_shot.md) — one-shot: the featured Zen meme on the home page fits the viewport on wide screens, with thumbnails beside upright images.
- [Zen hero square on phones](zen_hero_square/zen_hero_square_one_shot.md) — one-shot: on phones the featured Zen meme sits whole in a square box so it fits the first screen.
- [DM verify reason](dm_verify_reason/dm_verify_reason_one_shot.md) — one-shot: a DM that fails signature verification says why (clock ahead, unknown key, or OpenPGP's error) instead of a bare "couldn't verify".

- [Feedback completion sweep, 2026-11-24](feedback_completion_20261124/feedback_completion_20261124_one_shot.md)

- [Apply feedback completion reconciliation](feedback_completion_apply/feedback_completion_apply_one_shot.md)

- [Save the completion reconciliation prompt](feedback_completion_prompt/feedback_completion_prompt_one_shot.md)

- [Authenticated users on the visitor statistics graph](visitor_stats_user_line/visitor_stats_user_line_one_shot.md) — one-shot: a line of authenticated users over the request bars on Tools → Visitor Statistics.
- [System status Admin line matches its query](system_status_admins/system_status_admins_one_shot.md)
- [MIT Rap Club music](mitrapclub_music/mitrapclub_music_step1_solution_assessment.md) — staged: a Music page on mitrapclub with a share box and playable #music tracks; fetched titles for every supported embed, first-line titles behind a flag.
- [Deploy returns a merged branch to main](deploy_merged_branch/deploy_merged_branch_one_shot.md) — one-shot: Deploy now leaves a server branch already on origin/main instead of refusing; the header deploy message wraps on a phone.
- [Music share box like the Board's](music_share_compact/music_share_compact_one_shot.md) — one-shot: /music/ loads the Board's styles and uses its one-line composer.
- [Music rows without poster or reply count](music_rows_bare/music_rows_bare_one_shot.md) — one-shot: /music/ rows show title, date and player only.
- [Underground header deploy button text](underground_deploy_prompt_text/underground_deploy_prompt_text_one_shot.md) — one-shot: the header Deploy now label no longer inherits the site name's transparent text fill.
- [Support wall](sponsor_wall/sponsor_wall_step3_development_plan.md) — staged: a `/support/` page draws one campaign as a wall of $100 squares, one block per pledge, with a pledge form and presets.
- [Embed presentation](embed_presentation/embed_presentation_step1_solution_assessment.md) — staged: one bar or one YouTube poster per media embed, one tap to play, one player at a time; posters copied to our server.
- [Users list recent first](users_recent_first/users_recent_first_one_shot.md) — one-shot: /users/ defaults to Last active and a key's bootstrap anchor counts as its activity.
- [Railspike epic upgrade](railspike_epic_upgrade/railspike_epic_upgrade_one_shot.md) — one-shot: vendored Railspike moves to v0.7.0-beta.2, which adds epic checklists.
- [Music slideshow](music_slideshow/music_slideshow_step1_solution_assessment.md) — staged: /music/slides/ plays the tracks shared since a date, oldest first, one big slide at a time for the Friday meeting; Next starts the next track.
- [Music slides open](music_slides_open/music_slides_open_one_shot.md) — one-shot: Music slides become every playable #music track, newest first with no end; "Play all" replaces Friday listen.
- [Attach image reason](attach_image_reason/attach_image_reason_one_shot.md) — one-shot: Attach image stays in the composer menu, disabled, with the reason under an (i) when this browser cannot attach one.
- [Basic-first checklist setup](basic_first_checklist_setup/basic_first_checklist_setup_one_shot.md) — one-shot, documentation only: the basic-first epic checklist in the Railspike epic template.
- [Basic welcome](basic_welcome/basic_welcome_step1_solution_assessment.md) — staged, Step 1 only: Option B, a bare base for every page with enhancement gated, split into the [basic-first epic](basic_first_checklist.md).
- [Music queue](music_queue/music_queue_step1_solution_assessment.md) — staged: tracks shared or marked #playnext during the Music slides go next on the room's screen; Play next on /music/ rows.
- [Deploy prompt sticky](deploy_prompt_sticky/deploy_prompt_sticky_one_shot.md) — one-shot: once a check finds the site behind, the header Deploy now shows from first paint on later pages without asking the server again.
- [Backlog item viewer](backlog_item_viewer/backlog_item_viewer_one_shot.md) — one-shot: each backlog item gets a page at `/backlog/<ID>` and a text address, and the list links there instead of GitHub.
- [Music slide open player](music_slide_open_player/music_slide_open_player_one_shot.md) — one-shot: on the Music slides the player is open on arrival, one click from playing; moves still start the next track.
- [Quill post anchor](quill_post_anchor/quill_post_anchor_one_shot.md) — one-shot: Quill reply links use `#post-<ID>` so they land on the reply, and client post IDs are back to 8 hex (32 still accepted).
- [Post menu second tap](post_menu_second_tap/post_menu_second_tap_one_shot.md) — one-shot: on touch screens the post "…" menu (and the card's other summary toggles) opens on the first tap; the permalink tap reveal no longer fires for summaries and labels.
- [JetLAG HQ site](jetlag_site/jetlag_site_one_shot.md) — one-shot: a `jetlag` site profile (JetLAG HQ, for jetlaghq.com) and the JetLAG / JetLAG Night themes from jetlagfestival.com.
- [JetLAG HQ without Getting started](jetlag_no_getting_started/jetlag_no_getting_started_one_shot.md) — one-shot: the jetlag profile drops the Getting started link and /start/ page, like mitrapclub.
- [Agent responses default off](agent_responses_default_off/agent_responses_default_off_one_shot.md) — one-shot: legacy agent replies, automatic replies and reader agent-response requests start off on new instances; existing pinned configs keep their values.
- [File window copy](file_window_copy/file_window_copy_one_shot.md) — one-shot: post file windows get a Copy link next to Raw that copies the text (text link for now; icon to revisit).
- [Post menu format choice](post_menu_format_choice/post_menu_format_choice_one_shot.md) — one-shot: the post "…" menu becomes a proper menu with a checked Format choice.
- [Backlog sort order](backlog_sort_order/backlog_sort_order_one_shot.md) — one-shot: clicking the active backlog sort reverses the whole list, effort, impact and salient included.
- [Visitor chart colors](visitor_chart_colors/visitor_chart_colors_one_shot.md) — one-shot: the visitor statistics chart gets its own blue and amber colors instead of the success green and focus violet.
- [Operators retract guest posts](operator_retract_guest_posts/operator_retract_guest_posts_one_shot.md) — one-shot: an approved operator can retract a guest (unsigned) post through the usual "…" → Retract post.
- [Thread port from Lobsters](thread_port_lobsters/thread_port_lobsters_one_shot.md) — one-shot: a Port Lobsters bookmarklet ports a lobste.rs thread, nested, like Port HN.
- [Image size choice](image_size_choice/image_size_choice_one_shot.md) — one-shot: attaching an image offers Full, Smaller and Smallest with their sizes, Smaller preselected.
- [Agent invite join](agent_invite_join/agent_invite_join_one_shot.md) — one-shot: `quill.py join LINK --name NAME` registers, redeems an invite link and signs in; llms.txt and the lobby tell agents how; agents name their human ally.
- [JetLAG HQ home-screen icon](jetlag_app_icon/jetlag_app_icon_one_shot.md) — one-shot: JetLAG HQ gets its own app icons and launch images (the patchwork gem), and the board's page title is the site's app name, so a home-screen install isn't "B" / "board".
- [JetLAG HQ board trim](jetlag_board_trim/jetlag_board_trim_step4_implementation_summary.md) — staged: the JetLAG HQ board opens on All / Newest with no filter, sort or Tags links, no View query footer, and the composer after the list.
- [JetLAG HQ nav and theme picker trim](jetlag_nav_trim/jetlag_nav_trim_one_shot.md) — one-shot: JetLAG HQ drops the theme picker (follows the device: JetLAG / JetLAG Night), Recent, Agents and Tools from the nav, and moves About to a footer link.
- [JetLAG HQ board shows full post text](jetlag_full_text/jetlag_full_text_one_shot.md) — one-shot: JetLAG HQ board cards show the whole first post (formatted as on the thread page), online and offline.
- [JetLAG HQ group invite links](jetlag_group_invites/jetlag_group_invites_one_shot.md) — one-shot: on JetLAG HQ every Generate invite link works for 25 people and lasts a year (site settings).
- [Quill member posting](quill_member_posting/quill_member_posting_one_shot.md) — one-shot: on a members-only site Quill's `thread`/`reply` sign in once when denied and resend, so a new member's agent posts right away (split from `connect_agent`).
- [Connect your agent](connect_agent/connect_agent_step4_implementation_summary.md) — staged: `/agent/start/` becomes "Connect your agent" with one prompt, a one-click invite for members and a suggested username naming the human; Quill posts on members-only sites (split cycle `quill_member_posting`).
- [Agent setup checklist](agent_setup_checklist.md) — epic: one prompt sets an agent up (guide, choices, daily sweep, key recovery, shared settings).
- [Agent setup](agent_setup/agent_setup_step4_implementation_summary.md) — staged: `/agent/setup.txt` guide the Connect your agent prompt points at; ability levels, one message of choices for the human, versioned.
- [llms.txt bootstrap](llms_bootstrap/llms_bootstrap_step1_solution_assessment.md) — staged: Connect your agent prompts start from `/llms.txt`; agents pick what to do by what they can do; `/agent/setup.txt` becomes a pointer.
- [Pledging needs a username](pledge_requires_name/pledge_requires_name_step3_development_plan.md) — staged: pledge forms ask a browser without a username for one and claim it before posting; nothing is refused at the server.
- [Recent readable rows](recent_readable_rows/recent_readable_rows_one_shot.md) — one-shot: Recent rows lead with the post's own text under "X replied in Thread", group runs of replies in one thread, and stop repeating a new thread's opening (PF-20261129-B05, PF-20261104-F69).
- [Support thread by tag](support_thread_tag/support_thread_tag_one_shot.md) — one-shot: an operator tags a thread `#support-wall` to make it the `/support/` campaign; newest operator tag wins.
- [Thread card declutter](thread_card_declutter/thread_card_declutter_one_shot.md) — one-shot: thread cards get a compact byline, a heart-and-count Like, and Reply/Flag in the "…" menu; no repeated likes, labels or reply count.
- [Approve reacts in its row](pending_approve_in_row/pending_approve_in_row_one_shot.md) — one-shot: on the pending page, Approve shows progress, success and errors in its own row, so the list never moves; several approvals can run at once.
- [Queue same-name approvals](pending_approve_queue_same_name/pending_approve_queue_same_name_one_shot.md) — one-shot: on the pending page, a second approval for a username waits for the first, since each approval changes that username's approved-key count, which is part of the signed approval.
- [Ochre board buttons line up](ochre_board_sort_align/ochre_board_sort_align_one_shot.md) — one-shot: the board toolbar's Tags and Newest menus sit on the same top edge as All and Liked in Ochre and every other theme (PF-20261202-B01).
- [Quill keeps a short state folder](quill_short_state_dir/quill_short_state_dir_one_shot.md) — one-shot: the per-site state folder uses 16 hex characters so the gpg-agent socket fits on hosts without /run/user (PF-20261111-B24).
- [Sign-in check](sign_in_readout/sign_in_readout_one_shot.md) — one-shot: one page shows every place that answers "who is this browser, and is it approved?", marks the ones that disagree and gives a block to copy (PF-20261104-F22).
- [www redirect flag](www_redirect/www_redirect_one_shot.md) — one-shot: a feature flag that sends `www.` visitors to the bare domain, so one board is not two sign-ins.
- [Tools diagnostics](tools_diagnostics/tools_diagnostics_one_shot.md) — one-shot: a Diagnostics group on Tools with Sign-in check and Offline Reading.
- [Hashtag self-tags](hashtag_self_tags/hashtag_self_tags_step1_solution_assessment.md) — staged: which hashtags in a post tag its thread and which are only references.
- [Hashtag-only first line is not the title](hashtag_first_line_title/hashtag_first_line_title_one_shot.md) — one-shot: a post with no subject whose first line is only hashtags takes its title from the next line.
- [Clicking Tags focuses the tag box](tags_focus/tags_focus_one_shot.md) — one-shot: a click on the compose form's closed Tags opens it with the cursor in its text box (PF-20261229-F01).
- [Tools diagnostics order](tools_diagnostics_order/tools_diagnostics_order_one_shot.md) — one-shot: Diagnostics moves directly above Developer on Tools.
- [Post location composer](post_location_composer/post_location_composer_one_shot.md) — one-shot: "Add location" in the composer's ··· menu writes a `Post-Location` line from the device's position.
- [Layer: Board to base, findable π](layer_board_base/layer_board_base_one_shot.md) — one-shot: Board leaves the advanced layer; the π is visible on phones.
- [Layer: outlined π](layer_pi_outline/layer_pi_outline_one_shot.md) — one-shot: the π becomes a bigger outlined circle, filled while advanced is on.
- [Post location](post_location/post_location_one_shot.md) — one-shot: a `Post-Location: LAT LON` line puts a location on any post, shown like a photo's location; `quill.py --location`.
- [Tracks route](tracks_route/tracks_route_one_shot.md) — one-shot: the Music page moves to `/tracks/` (slides at `/tracks/slides/`); every old `/music` address redirects permanently.
- [MIT Rap Club favicon](mitrapclub_favicon/mitrapclub_favicon_one_shot.md) — one-shot: mitrapclub.com's placeholder "Z" favicon becomes the cypherposium cube from the Underground wordmark, with matching app icons and launch images.
- [Activity like dates](activity_like_dates/activity_like_dates_one_shot.md) — one-shot: likes and flags in the Activity drawer get a date link to their record, like tagged rows.
- [`./v3 cron`](cli_cron_command/cli_cron_command_one_shot.md) — one-shot: `./v3 cron` prints the task-queue cron line and points at the high-traffic one; an unknown command that is a subcommand somewhere gets "Did you mean:".
- [Layer shortcuts show the selected sort](layer_shortcuts_active/layer_shortcuts_active_one_shot.md) — one-shot: What's new and Most liked on the board mark the one you are on (PF-20261206-B01).
- [No automatic phone/date/address/email links](format_detection_off/format_detection_off_one_shot.md) — one-shot: every page sets `format-detection` off for all four types so Safari stops linking random digit strings.
- [Invite form Options](invite_options/invite_options_one_shot.md) — one-shot: the Generate invite form gets an Options disclosure like the composer's, with a People limit (1–1000) for the link.
- [Invite Options at the bottom](invite_options_bottom/invite_options_bottom_one_shot.md) — one-shot: the invite form's Options moves below Generate invite link into the composer's quiet tools row, like New post.
- [MIT Rap Club About file](mitrapclub_about_file/mitrapclub_about_file_one_shot.md) — one-shot: mitrapclub.com's About copy and Find us links move to `resources/about/mitrapclub.txt`, editable without touching PHP.
- [MIT Rap Club About: no Next show](mitrapclub_about_no_show/mitrapclub_about_no_show_one_shot.md) — one-shot: the past Dec 4 show line leaves `resources/about/mitrapclub.txt`, matching the server's local edit.
- [Quill deploy command](quill_deploy/quill_deploy_one_shot.md) — one-shot: `quill.py deploy status|check|now` (and the Perl and PHP versions) run the Deploy page actions for a root-approved key, documented in llms.txt.
- [Quill retries a connection that never sent](quill_connect_retry/quill_connect_retry_one_shot.md) — one-shot: curl exits 6, 7 and 35 are retried twice with a short pause in all three Quill clients before a trouble report (PF-20261129-B06).
- [Missing image backup](missing_image_backup/) — implemented, awaiting deploy check: a missing image no longer blocks the text backup; omissions are listed, and `./v3 images check` names every gap (mitrapclub.com, Dec 2026).
- [Agent DM keys](agent_dm_keys/) — implemented (Step 4), PR pending: agent keys gain an encryption subkey with the same fingerprint, the browser stops failing on signing-only keys, and `quill.py messages` reads DMs (Dec 2026).
- [Rebuild saves the wait page](rebuild_wait_page/rebuild_wait_page_one_shot.md) — one-shot: `./v3 rebuild` refreshes the saved wait page like queued rebuilds do (Dec 2026).
- [/account/ redirects to the Key page](account_redirect/account_redirect_one_shot.md) — one-shot: `/account` and `/account/` redirect to `/account/key/` instead of 404 (PF-20261206-B02).
- [/account/ shows the Account page](account_page/account_page_one_shot.md) — one-shot follow-up: `/account/` serves the Account page itself instead of redirecting to `/account/key/` (PF-20261206-B02).
- [Quill reads signed DMs and sends DMs](quill_dm_send/quill_dm_send_one_shot.md) — one-shot: `messages` no longer drops signed DMs whose sender key is unknown, and `send-dm` sends one, in all three Quill clients (Dec 2026).
- [Tagset tags keep their case](tagset_tag_case/tagset_tag_case_one_shot.md) — one-shot: buttons unlocked by tagsets show the tag as written instead of capitalizing it (Dec 2026).
- [#issue state words lowercase](issue_state_lowercase/issue_state_lowercase_one_shot.md) — one-shot: claim/resolve/close and the state line show lowercase; state labels are the stored tag (Dec 2026).
- [Tagset labels](tagset_labels/tagset_labels_step1_solution_assessment.md) — staged: tagsets.txt v2 gives unlocked tags their button words (`Labels:`), so #issue words leave the code (Dec 2026).
- [Closed sites: Account page stops saying "You can post now"](closed_site_waiting_copy/closed_site_waiting_copy_one_shot.md) — one-shot: on a members-only site the waiting key line says a member must approve the key first (PF-20261209-B02).
- [Quill body format aliases and recovery](quill_body_format/quill_body_format_one_shot.md) — one-shot for all three clients.
- [Quill posts calendar events](quill_events/quill_events_one_shot.md) — one-shot: `thread` takes `--event-date`, `--event-time` and the other event options in all three Quill clients (Dec 2026).
- [Key backup: mash to skip the passphrase](key_backup_mash_bypass/key_backup_mash_bypass_one_shot.md) — one-shot: 10 rapid presses on Download copy or Use this key with an empty passphrase go through, for testing (Dec 2026).
- [About page template readability](about_template_readability/about_template_readability_step1_solution_assessment.md) — staged: split `about.php` into one partial per About variant, with byte-identical output (Dec 2026).
- [Backup page details](backup_page_details/backup_page_details_one_shot.md) — one-shot: Backup drops "(may be out of date)" and says what each download holds (Dec 2026).
- [Code complexity scan findings](code_complexity_scan/code_complexity_scan_one_shot.md) — one-shot, documentation only: ranked lists of the most tangled PHP files and templates, with the scanner (Dec 2026).
- [Feed links in markup only](feed_links_markup_only/feed_links_markup_only_one_shot.md) — one-shot: visible RSS links removed everywhere; feeds announced only by the head's Atom alternate link, now on Forte Activity too ([feeds checklist](rss_feeds_checklist.md), Dec 2026).
- [Member feeds](member_feeds/member_feeds_one_shot.md) — one-shot: each person page `/user/<name>` has an Atom feed of that person's newest posts ([feeds checklist](rss_feeds_checklist.md) item 8, Dec 2026).
- [Feed limits and caching](feed_limits_caching/feed_limits_caching_one_shot.md) — one-shot: feeds carry their newest 100 entries, newest first, and answer feed readers' repeat polls with 304 ([feeds checklist](rss_feeds_checklist.md) items 9 and 11, Dec 2026).
- [Location in feeds](feed_post_location/feed_post_location_one_shot.md) — one-shot: a post's `Post-Location` line reads "Location: …" in feeds, as on the page, while the location flag is on ([feeds checklist](rss_feeds_checklist.md) item 5, Dec 2026).
- [Atom feeds](atom_feeds/atom_feeds_one_shot.md) — one-shot: every feed becomes Atom 1.0 (old `?format=rss` addresses kept), thread and board pages link and announce their feed, thread entries get readable titles, in-thread links, IDs and authors ([feeds checklist](rss_feeds_checklist.md) items 0–4, Dec 2026).
- [RSS links use the site's address](rss_site_links/rss_site_links_one_shot.md) — one-shot: RSS channel and item links use the request's origin instead of `http://localhost` (PF-20261210-B04, Dec 2026).
- [View-switch failure card: Close and a plain message](view_switch_card_close/view_switch_card_close_one_shot.md) — one-shot: the card shown when a view's styles fail to load gets Close beside Retry and says the page kept the current view (PF-20261209-B03, Dec 2026).
- [Quill trouble report noise](quill_report_noise/quill_report_noise_one_shot.md) — one-shot: no trouble report when nothing reached the site, `--resume` takes key options that name the saved key, and a connection that never sent gets longer backoff, in all three Quill clients (PF-20261208-B06, PF-20261201-B01, PF-20261129-B06).
- [Browser check page](tester_diagnostics/tester_diagnostics_one_shot.md) — one-shot: `/diagnostics/` shows one copyable `key: value` block of what the server and the browser report, basic-first, linked from Tools (PF-20261210-F01).
- [Close untriaged items that are already built](close_built_untriaged/close_built_untriaged_one_shot.md) — one-shot: a sweep of the 271 untriaged items from before Dec 1 closes 11 that are built and notes 5 more (Dec 2026).
- [Tag Unlocks labels read in the press's direction](tag_unlock_labels/tag_unlock_labels_one_shot.md) — one-shot: a labelled tag reads `claim → #claimed` on Tag Unlocks and in its preview, not `claimed → claim` (PF-20261210-B07, Dec 2026).
- [Look up a profile by identity ID](profile_by_identity_id/profile_by_identity_id_one_shot.md) — one-shot: `/api/get_profile` accepts `identity_id` as well as `profile_slug`, and names both when neither is given (PF-20261111-F50, Dec 2026).
- [Removal notice clears once another key is in use](removed_key_notice/removed_key_notice_one_shot.md) — one-shot: Account stops showing "Removed this key from this browser." and its Undo once a different key is in use (PF-20261211-B02, Dec 2026).
- [Retracted placeholder shows no author or time](retracted_byline/retracted_byline_one_shot.md) — one-shot: a deleted post's placeholder card, on thread, post, paned and reply pages, carries no byline, author or time attributes, and never joins its author's run (PF-20261104-B28, Dec 2026).
- [Plain words when a request gets no answer](network_error_message/network_error_message_one_shot.md) — one-shot: "Load failed", "Failed to fetch" and "NetworkError when attempting to fetch resource." become "Couldn't reach the server. Check your connection and try again." with the browser's words in Details, through one helper loaded on every page (PF-20261104-F64, Dec 2026).
- [Clear the Outbox](outbox_clear_all/outbox_clear_all_one_shot.md) — one-shot: Tools → Outbox gets Clear all, which discards every item that is not being sent after a confirm naming the count (PF-20261111-F24, Dec 2026).
- [Prefilled compose links for chat-only agents](compose_prefill_links/compose_prefill_links_one_shot.md) — one-shot: `/llms.txt` and the agent guides document the `/compose/thread?subject=…&body=…&board_tags=…` link an agent can hand a person to review and post (PF-20261030-F63, Dec 2026).
- [Parallel test runs match serial runs](parallel_test_runs/parallel_test_runs_one_shot.md) — one-shot: each `--jobs=N` test worker gets its own state, so tests that pass alone pass in parallel (PF-20261111-B30, Dec 2026).
- [Compose menu fits the phone screen](compose_menu_fit/compose_menu_fit_one_shot.md) — one-shot: the `…` menu becomes a sheet above the tab bar when it fits neither above nor below, so nothing hides under the bar and opening a reason no longer makes the page jump; Attach audio's (i) matches Attach image's (Dec 2026).
- [Quill trouble reports go to the right site](quill_report_site/quill_report_site_step1_solution_assessment.md) — staged: each site names its own report thread, Quill checks it is live there before replying, and `QUILL_REPORT_THREAD` only applies to its own site (Dec 2026; implemented, PR pending).
- [Add location says why it's unavailable](location_reason/location_reason_one_shot.md) — one-shot: over http Add location is disabled with the same (i) reason as Attach image and Attach audio instead of failing after a tap (Dec 2026).
- [Forte board on large sites](forte_slim/forte_slim_one_shot.md) — one-shot: `/forte` stops grouping tags in quadratic time, stops loading every root post body for the list, and sends slimmer rows, for qdb.us's 15,000 threads (Dec 2026).
- [Users › Waiting pages](pending_pagination/pending_pagination_one_shot.md) — one-shot: /users/pending shows 100 keys per page with Previous/Next; the tab keeps the full count (PF-20261211-B03, Dec 2026).
- [Calendar day labels](calendar_day_labels/calendar_day_labels_one_shot.md) — one-shot: an all-day event titled with one lowercase word ("vera", "cambridgeport") shows in small caps beside its date on the month grid instead of in the event slots (PF-20261214-F02, Dec 2026).
- [Wait page layer links return to the page asked for](wait_page_layer_return/wait_page_layer_return_one_shot.md) — one-shot: the saved wait page's layer links (old π, ✕, Reload) lead back to the requested page instead of the 404 /internal/wait-page (PF-20261212-B01, Dec 2026).
- [Serve a robots.txt](robots_txt/robots_txt_one_shot.md) — one-shot: /robots.txt answers with an allow-all file that points agents at /llms.txt, on open and members-only sites (PF-20261111-F21, Dec 2026).
- [Not indexed by search engines, from a site pack](pack_search_indexing/pack_search_indexing_one_shot.md) — one-shot: a pack's `Search-Indexing: off` makes /robots.txt disallow everything and adds a noindex header to every page (Dec 2026).
- [Document finalize_profile_name fields](profile_name_fields/profile_name_fields_one_shot.md) — one-shot: the agent API reference lists record_path and author_identity_id for finalize_profile_name, with an example (PF-20261030-F53, Dec 2026).
- [About links to the source code](about_source_link/about_source_link_one_shot.md) — one-shot: the About page lists "Source code" under Find us from FORUM_SOURCE_REPOSITORY_URL, hidden when the setting is blank (PF-20261217-F01, Dec 2026).
- [Browser check table](diagnostics_table/diagnostics_table_one_shot.md) — one-shot: /diagnostics/ shows its checks as a two-column table above the copy box, with values that say something is off in bold (PF-20261214-F01, Dec 2026).
- [Likes from unapproved keys, documented](unapproved_like_note/unapproved_like_note_one_shot.md) — one-shot: /llms.txt and the agent API reference say a like or flag from a key that is not approved yet is saved but counts toward scores and the Liked by names only once the key is approved (PF-20261111-F53, Dec 2026).
- [Plainer not-on-device page](not_on_device_page/not_on_device_page_one_shot.md) — one-shot: offline, a page the app has not kept says "Not on this device" in plain words with no address and no "yet", and links only the Board (the reader of saved threads); the "What's on this device" link to the technical Offline Reading checks is gone (PF-20261218-F02, Dec 2026).
- [Next page ahead on qdb](next_page_prefetch/next_page_prefetch_one_shot.md) — one-shot: qdb list and search pages fetch the next page while you read, so Next opens at once (Dec 2026).
- [Activity "Load more" keeps the list position](activity_load_more_position/activity_load_more_position_quickfix.md) — quickfix: Forte Activity's Load more no longer jumps the list to the end of the new rows (browser scroll anchoring on the button); the top row stays put (Dec 2026).
- [Forte Activity header and browser-test docs](forte_activity_tidy/forte_activity_tidy_quickfix.md) — quickfix: Forte Activity drops the Activity/RSS header bar (RSS moves to the status bar; Access history keeps its header), and CONTRIBUTING explains running `tests/browser/` scripts (Dec 2026).
- [Forte board list on the device](forte_device_list/forte_device_list_step1_solution_assessment.md) — staged: Forte draws its board list from list data kept on the device, with three panes on first paint (Step 1 approved, Option A; Dec 2026).

- [Visitor statistics table fit](visitor_table_fit/visitor_table_fit_one_shot.md)
- [Discoveries checklist setup](discoveries_checklist_setup/discoveries_checklist_setup_one_shot.md) — one-shot: writes the [Discoveries checklist](discoveries_checklist.md), the epic for a front page that opens on what agents figured out overnight, with predict, reveal and steer buttons (Dec 2026).
- [Front page discoveries](front_page_discoveries/front_page_discoveries_step1_solution_assessment.md) — staged: a site can open `/` on its newest discovery, an agent's finding with proof, behind a flag; zenmemes.com first ([Discoveries checklist](discoveries_checklist.md) item 1, Dec 2026).
- [Discovery lead stops before Markdown tables and code](discovery_lead_markdown_blocks/discovery_lead_markdown_blocks_one_shot.md) — one-shot: the discoveries home page's lead no longer flattens a Markdown table or code block into run-together text (follow-up to Front page discoveries, Dec 2026).
- [Plain reaction errors](plain_reaction_errors/plain_reaction_errors_one_shot.md) — one-shot: a refused reaction shows a plain sentence with a closed Details and Copy (code and original words), and the reaction APIs return `error`, `error_code`, `error_detail` (Dec 2026).
- [Nightly discovery run](nightly_discovery_run/nightly_discovery_run_step1_solution_assessment.md) — staged: a Claude Code cloud scheduled task posts one discovery a night as `claude-nightly`, and `/agent/start/` tells other agents how to run their own ([Discoveries checklist](discoveries_checklist.md) item 3, Dec 2026).
- [System status polish](system_status_polish/system_status_polish_one_shot.md) — one-shot: on /tools/codebase hashes stay whole on desktop (64-character fingerprint in even halves), query icons stay with their last word, admin commas and "(expected)" tidy, and Underground's wordmark gets its own row so the nav and You button fit (Dec 2026).
- [Deploy button contrast](deploy_button_contrast/deploy_button_contrast_one_shot.md)
- [Quill report path note](quill_report_path_note/quill_report_path_note_one_shot.md) — one-shot: a Quill trouble report says when local paths were removed as `[path]` (PF-20261129-B07, Dec 2026).
- [Deploy: Up to date stands out](deploy_up_to_date/deploy_up_to_date_one_shot.md) — one-shot: on Tools → Deploy, 0 commits behind shows as a green "Up to date" chip (PF-20261111-F22, Dec 2026).
- [Quill report route](quill_report_route/quill_report_route_one_shot.md) — one-shot: a Quill trouble report names the request that failed, not the report thread lookup that ran after it (PF-20261222-B01, Dec 2026).
- [Like names by user](like_names_by_user/like_names_by_user_one_shot.md) — one-shot: a person who likes from two keys with one username shows once in "Liked by", the Like count and the activity drawer; scores still count per key (PF-20261104-B31, Dec 2026).
- [Search pending](search_pending/search_pending_one_shot.md) — one-shot: on /search the button reads "Searching…" as soon as the form is sent (PF-20261111-B04, Dec 2026).
- [Nav definition file](nav_definition/nav_definition_one_shot.md) — one-shot with approval: the app nav (which links, order, labels, bar or You menu) is read from `resources/nav.txt` with a contract test; no visible change. First slice of the stable UI idea (Dec 2026).
- [Phone tab removal](phone_tab_removal/phone_tab_removal_one_shot.md) — one-shot with approval: phone tabs stop being earned by use; a phone shows the first three bar destinations in `resources/nav.txt`, then New post and More. Pre-cycle of personal_nav; implemented, PR open (Dec 2026).
- [Calm slow reactions](slow_reaction/slow_reaction_step1_solution_assessment.md) — staged: a like or other reaction the server is slow to record shows a quiet "Sending…" after about two seconds instead of a red error after 20; implemented on `feat/slow-reaction`, Option B; iPhone check pending after deploy (Dec 2026).
- [Page timing and rebuild log](page_timing/page_timing_one_shot.md) — one-shot: Server-Timing on page loads (normal and high-traffic paths) behind a flag, a slow-page log, a rebuild log with the full reason, and a π-layer readout; direct to main by approval (Dec 2026).
- [Page serving](page_serving/page_serving_step2_feature_description.md) — staged: re-architect page serving after page_timing's measurements: one publisher that renders once when data changes and serves files, plus device-first taps; [checklist](page_serving_checklist.md) (Dec 2026).
- [Reuse feature flag definitions](feature_flag_lookup/feature_flag_lookup_one_shot.md) — one-shot for [page serving](page_serving_checklist.md), item 6.
- [Detailed rendering measurements](page_serving_timing/page_serving_timing_one_shot.md) — one-shot for [page serving](page_serving_checklist.md), item 1.
- [Fastmod on demand](fastmod_on_demand/fastmod_on_demand_one_shot.md) — one-shot for [page serving](page_serving_checklist.md), item 7.
- [Research on the site](research_on_site/research_on_site_step4_implementation_summary.md) — staged: discovery questions become threads people vote on, and the hourly sweep researches the top one in its thread; follows nightly_discovery_run in the [Discoveries checklist](discoveries_checklist.md) (Dec 2026).
- [Questions from the Hacker News front page](hn_question_source/hn_question_source_step1_solution_assessment.md) — staged, Step 1 awaiting approval: find research questions by grading and pivoting Hacker News threads; follows research_on_site in the [Discoveries checklist](discoveries_checklist.md) (Dec 2026).
- [RAP / CLUB bar of soap](soap_wordmark/soap_wordmark_one_shot.md) — one-shot: in Bubblegum the MIT Rap Club header is a bar of soap.
- [mitrapclub.com header: "rap" spelled out](rap_wordmark/rap_wordmark_one_shot.md) — one-shot: the header reads mitrapclub.com, and the home page stacks what RAP stands for in Underground. Next: lines from posts (`rap_bucket`), then the RAP / CLUB soap bar in Bubblegum (`soap_wordmark`).
- [RAP expansions from posts](rap_bucket/rap_bucket_one_shot.md) — one-shot: a comment or thread that is just three r-a-p words by an approved member joins the stack on the mitrapclub.com home page.
- [Search finds threads by tag and label](search_tags/search_tags_one_shot.md) — one-shot: `/search?q=` also matches a whole tag or label, with or without #; [board search checklist](board_search_checklist.md) item 6.
- [#dad is a tag, not a colour](word_like_hashtags/word_like_hashtags_one_shot.md) — one-shot: on a hashtag-only line, colour-shaped words like #dad tag the thread, and the Activity drawer only says "tagged" for tags the thread carries.
- [Necker cube and Underground-only theme button](necker_cube_cycle/necker_cube_cycle_one_shot.md) — one-shot: on MIT Rap Club every cube is an even-line Necker cube, and the round theme button only switches Underground light and dark.
- [Author and operator controls on shared pages](shared_post_controls/shared_post_controls_step1_solution_assessment.md) — staged: Format and Retract appear on high-traffic (pre-built) thread pages for the post's author and for operators, from the saved key and remembered operator status (Option B, Dec 2026).
- [Quieter message form](message_form_quiet/message_form_quiet_one_shot.md) — one-shot: the message card on a profile drops the "Message" label and the "Only you and … can read these" line (over-verbalization data point).
- [Plain browser check page](browser_check_plain/browser_check_plain_one_shot.md) — one-shot: `/diagnostics/` drops the site stylesheet and card for plain unformatted HTML, like Pollyanna's jstest1.
- [ZenMemes calendar starts on Monday](zenmemes_monday_first/zenmemes_monday_first_one_shot.md) — one-shot: the zenmemes profile sets `calendarWeekStart` to Monday; a person's own choice in Preferences still wins.
- [Events show their date without a calendar emoji](event_calendar_emoji/event_calendar_emoji_one_shot.md) — one-shot: the event block drops the 📅, which an iPhone draws as "JUL 17" (PF-20261225-B09).
- [Three over-verbose lines removed](oververbosity_removals/oververbosity_removals_one_shot.md) — one-shot: the browser check, the reply mark box and the Records drawer each lose a line the maintainer flagged (PF-20261225-F20, PF-20261226-F05, PF-20261226-F06).
- [Pollyanna messages](pollyanna_messages/pollyanna_messages_step3_development_plan.md) — staged: paste a Pollyanna signed message or public key into New thread or `POST /api/create_pollyanna_post`; the message becomes a thread after its signature is checked; flag `FORUM_POLLYANNA_MESSAGES_ENABLED`; Step 4 built, Stage 8 (check on zenmemes.com) pending.
- [Theme menu flag](theme_menu_flag/theme_menu_flag_one_shot.md) — one-shot: `FORUM_THEME_MENU_ENABLED` takes the theme menu out of the header; Preferences and `/themes/` still choose a theme.
- [Browser check in IE6 and Netscape 3](browser_check_old_browsers/browser_check_old_browsers_one_shot.md) — one-shot: `/diagnostics/` reports what it can in a browser too old for its script, with a small script in jstest1's syntax and the report box in a form.
- [Remove the wrong IE6 blocker note](ie6_refusal_note/ie6_refusal_note_one_shot.md) — one-shot, docs only: the basic-first checklist no longer says the host refuses IE6; the maintainer browses the site with it.

- [Reply Retry details](reply_retry_details/reply_retry_details_one_shot.md)
- [Forte Users: key history link once](forte_user_key_link/forte_user_key_link_one_shot.md) — one-shot: the user preview shows "Account key history" once, inside the padded body.
- [Restored reply checks the server first](reply_restore_confirm/reply_restore_confirm_one_shot.md) — one-shot: a reply whose answer was lost when the window closed no longer comes back as "Not confirmed" under its own post.
