# UI copy audit checklist

## Local start MVP — November 16, 2026

Review: [one-shot record](local_start_import/local_start_import_one_shot.md). The development homepage uses existing cards and form controls. Import consequences and recovery remain visible; the detailed CLI output is collapsed. Redundant initial Browse local content was removed because Browse threads already provides that action.
Verification: Fresh-checkout ./v3 start browser check passed at 390px and 1280px across all offered themes, with native JavaScript-on/off failure/retry/import flows and expanded logs without overflow. Initial, pending, failed and imported screenshots were captured; light initial and Engagify failed/imported screenshots were inspected. Pending feedback was checked through a submit event with navigation prevented, then real native submissions verified the result. HTTP tests cover resume, partial results and local conflict preservation. Production and physical-device acceptance remain unverified. No new navigation icons or CSS were introduced.

*— Codex · 2026-11-16 UTC*

## Current audit status — October 30, 2026

Four copy-review candidates remain in the [current queue](#next-phase--new-candidates):
SQLite Viewer loading feedback, System State repository hashes, account rename
feedback and key restore feedback. These are source
observations; none has a rendered review or a removal decision for this queue.

All five recorded audit passes, including the original seven candidates, have
completion records below. Some reviews deliberately retained useful information.
Historical “Current phase,” “Next audit,” and dated status notes describe their
own checkpoints; they are not additional current queues. The Backup restoration
record supersedes the earlier removal of useful instance and snapshot data.

Deployment, physical-device acceptance and feedback replies are separate from
copy-review completion. Their historical unchecked notes remain evidence of what
was not verified then; this reconciliation does not establish their current live
status or authorize deployment or messages. Broader layout/interaction work stays
in the [UI redesign checklist](ui_redesign/implementation_checklist.md).

Process: [How to continue this audit](#how-to-continue-this-audit). Add completed
reviews and follow-ups above the final queue, keeping that queue at the bottom.
Reusable verification bullets are requirements for each review, not backlog items.

Reconciliation: inspected completion/supersession records and the two candidate
source locations on main e614fbd9. Documentation only; no product change, new
rendered checks or deployment verification. Preserved prior evidence and limits.

*— Codex · 2026-10-29 UTC*

## Tools launcher — October 31, 2026

- [x] **Tools page and Tools bar** — Removed the one-line description under each tool button after the user's review of the grouped page ("get rid of the text bits under the buttons"); at closeout the unused descriptions left the registry too, so the launcher shows labels only. Removed the Account entry from Tools and from the Tools bar inside every tool (Account lives in the main navigation). Renamed "System State" to "System status" in the registry, page title and heading. Added only the four group headings (Your device, Reading, Community, Operator), which replace the former long list and the Tools bar card on /tools/.
- Verification: `ToolsRegistryTest` and `LocalAppSmokeTest` (no description element on /tools/, no Account entry, four headings in order; the same three pre-existing smoke failures as `main`). `tests/browser/tools_launcher.mjs` on all four sites, every permitted theme at 390px and 1280px: each tool once, no Account, no description text, whole labels, no overflow, icons on tools and group headings in Word97/Chicago/Midnight. Midnight 1280px screenshot inspected. Details in the [implementation summary](ui_tools_launcher/ui_tools_launcher_step4_implementation_summary.md).
- No dependencies, data-contract or `todo.txt` changes. Physical devices and deployment were not checked.

## Backup section grouping — October 25, 2026

- [x] Split the page into three existing-style cards: Backup details, Downloads, and Recent included items. Added only the Downloads heading; preserved all fields, links, notes and empty states.
- Verification: 4/4 focused PHP checks (BackupPageTest and LocalAppSmokeTest portability/core routes); Chromium across 14 theme choices at 390px/1280px with populated, empty and long-value fixtures, all aliases, real downloads and revision-mismatch retry. No horizontal overflow. Inspected updated Word97 phone and Midnight desktop screenshots at `/tmp/backup-restored-{theme}-{width}.png`; browser evidence `/tmp/backup-restored-check.mjs`. Diff check passed.
- No dependencies, CSS, navigation/icon, data-contract or `todo.txt` changes. Existing tall Tools navigation on phones remains outside scope. Physical devices, other engines, full suite and deployment were not checked.


## Backup data restoration — October 25, 2026

- [x] Corrected the preceding cleanup: restored instance name, linked admins, generated time, snapshot hash and recent included items with All activity. These are useful data, not explanatory clutter. Kept direct download links; reduced notes to adjacent SQLite staleness/image matching and one short public-content-only limitation. “Index generated” accurately labels the existing read-model timestamp rather than implying archive generation time.
- Regression checks now assert actual instance/admin values, stored timestamp/hash and recent-item content/link presence, alongside unique downloads and essential limits. Focused PHP 8/8 passed, with the strengthened BackupPageTest rechecked. Browser verification passed on all three aliases and 14 theme choices at 390px/1280px, including populated data, template-rendered empty/missing metadata and long names/items, four successful downloads and wrong-revision failure/retry. No horizontal overflow; inspected `/tmp/backup-restored-word97-390.png` and `/tmp/backup-restored-midnight-1280.png`. Browser evidence: `/tmp/backup-restored-check.mjs` and `/tmp/backup-data-router.php`.
- Principle for later copy work: identify the information and actions a page supports first; remove duplicate explanations while preserving evidence, timestamps, identities, counts, previews and recovery controls. Verify preserved data as well as removed wording.
- No dependencies, schema, navigation/icon or `todo.txt` changes. Existing tall phone Tools navigation remains outside scope. Physical devices, other engines, full suite and production deployment were not checked. This record supersedes the earlier claim that removing the useful data completed the cleanup.


## Backup page reduction — October 25, 2026

- [x] Removed site/admin details, freshness headings/metadata, repeated download tables/descriptions, activity preview and the separate explanation card. All three Backup aliases now show direct format links, conditional image pairing guidance, SQLite staleness and a concise separate-backup warning. Removed the corresponding page-data queries and description strings; download behavior is unchanged.
- Verification: 8/8 focused PHP checks (`BackupPageTest`, `RepositoryContentExportTest`, and `LocalAppSmokeTest` portability/core-route methods). Actual Chromium rendering passed at 390px/1280px across 14 theme choices, with visible download links and no horizontal overflow; all aliases and all four real downloads passed. Wrong-revision HTTP 409 retained actionable refresh/re-download guidance and retry succeeded. Image-unavailable rendering showed three links and no pairing note at both widths. There is no activity empty state or disclosure after removal; native downloads add no success/pending UI.
- Inspected Word97 phone and Midnight desktop screenshots (`/tmp/backup-word97-390.png`, `/tmp/backup-midnight-1280.png`); browser check `/tmp/backup-copy-check.mjs`. Existing tall Tools navigation remains on phones and is outside this copy change. No navigation destination/icon changes, dependencies, schema changes or `todo.txt` edits. Physical devices, other browser engines, full suite and production deployment were not checked.


## Outstanding-item review — October 23, 2026

- Reviewed unchecked entries against the completion records and current source. Seven copy-audit candidates remain open: Outbox, Bookmarklets, Fastmod, Offline reading, Thread/post analysis, Feature Flags, and Users empty state. Their rendered-state review and acceptance checks below remain outstanding; source inspection does not close them.
- Current source still contains repeated Outbox summaries and technical timestamps, Bookmarklets introduction/group/button descriptions, Fastmod enabled-score and selection explanations, routine offline “Showing saved…” notices, and the Users empty-state explanation. These remain candidates for removal, subject to checking the affected flows and necessary recovery information.
- Reconciled the stale Browser identity ready triage entry with its completed implementation record below. Local completion does not establish deployment to the live instance. Deployment/live verification and the original feedback-comment reply remain open, as does the separate production legacy-ownership acceptance task.
- This review changed tracking only; no product changes, rendered checks, production inspection, or deployment were performed.

## Audio attachment composer row — December 5, 2026

- [x] Put filename, duration, size, and Remove in one row. The legend stays available to assistive technology. The checking and error messages appear below the row.
- Chromium verified long filenames at 320px, Gloss Dark at 390px, and the MIT Rap Club theme at 1280px. Keyboard removal kept the draft. Both signed upload tests passed. Physical phone and production checks are pending. [One-shot record](audio_compose_attachment_row/audio_compose_attachment_row_one_shot.md)

## Image attachment copy reduction — October 23, 2026

- [x] Attachment status now shows only dimensions and file size (for example, “175 × 68 · 2 KiB”). Removed the image description field from the shared composer and its unused field styling/visibility and lazy-signing selector. Existing preparation, error and recovery feedback remains.
- Verification: `node tests/browser/image_content_browser.mjs` passed with updated assertions for dimensions/size-only status and absent description input. Covered phone/desktop theme geometry and overflow, keyboard removal, busy/failure/offline recovery, dedicated reply, Forte reply/new-thread, QDB and real signed upload/retry. Inspected Midnight desktop screenshot `/tmp/image-content-browser-ZsPuUf/remove-preview.png`; PHP/JavaScript syntax and diff checks passed. No dependencies changed; `todo.txt` untouched.
- Limitations: local Chromium fixtures and emulated viewports; physical devices, other engines, production and full-suite checks were not performed.

## Image preview removal — October 23, 2026

- [x] Replaced the shared “Remove image” text button with an × in the preview’s upper-right corner. Retained its accessible name, tooltip, 44px target, keyboard focus, busy disabling, and separate “Remove attachment to post text” recovery action. Preparation/failure states retain removal even without a thumbnail. No dependencies added or updated; `todo.txt` unchanged.
- Verification: `node tests/browser/image_content_browser.mjs` passed, including all available standard themes at 390px/1280px for preview/control geometry and page overflow, keyboard removal, busy disabling, invalid-image removal, offline recovery removal, dedicated reply, Forte reply/new-thread dialog, QDB attachment and real signed thread/reply publication/retry. PHP/JavaScript syntax and diff checks passed. Inspected Midnight desktop screenshot `/tmp/image-content-browser-8iZ8xk/remove-preview.png` (extremely wide one-pixel-high image fixture).
- Limitations: local Chromium fixtures and emulated viewports; physical devices, other browser engines, production deployment and full suite were not checked.

## Standard Activity relevant evidence — October 23, 2026

- [x] Replace repeated full-commit file lists with Relevant files for each standard Activity item; keep the complete list behind the existing commit link. Preserve unsigned status, identity/signature/key evidence and recovery controls. Forte copy/behavior stays unchanged.
- Verified the Git-backed bulk-commit browser fixture with/without JavaScript, all 13 themes at 390px/1280px, historical source/full-commit links, pagination, empty/invalid/error/retry states and long values. Actual local Activity source access, Next/Back and overflow checks passed at both widths. Focused PHP 30/30 plus the core-route regression; signed-reaction and real Forte append/Commits browser regressions passed. [Outline and measured outcome](standard_activity_manifest_size_fix_outline.md).
- Existing deployed static HTML requires republishing; production rollout and physical devices remain unverified.

## Standard Activity pagination — October 23, 2026

- [x] Add only Previous/Next navigation, an empty state and actionable First page recovery for invalid/expired positions. Use native link and browser retry behavior; no routine success notice or help panel.
- Verified real standard Activity navigation with JavaScript enabled/disabled, empty/invalid/HTTP-failure/retry states, source evidence, keyboard links and history. All 13 standard themes passed at 390px/1280px with long subjects/paths and no page overflow; Word97 phone and Midnight desktop screenshots inspected. Forte production controls/copy remain unchanged; real append/detail/Commits and existing shared-reader/signed-button checks passed.
- Physical devices and production deployment remain unverified. [Implementation summary](activity_feed_pagination/activity_feed_pagination_step4_implementation_summary.md).

## Source-owned label removal — October 22, 2026

- [x] Keep legacy label uncertainty actionable after accepted retraction: the existing reload acknowledgment displays operator-review guidance only when ownership candidates remain unresolved. No new navigation, confirmation or routine explanatory panel.
- Verified real signed author/operator/account and partial-retry browser flows; legacy warning in all 13 themes at 390px/1280px without warning/page overflow. Inspected Word97/Chicago phone and Midnight desktop screenshots; existing menu keyboard/Escape/touch check passed. Fixture also verifies physical root deletion preserves conversation. Screenshots are local `/tmp/retraction-browser-evidence/` evidence, not deployment artifacts.
- [ ] Production ZenMemes rollout and live legacy ownership resolution remain operator acceptance tasks; missing historical proof is not silently inferred. [Implementation record](retraction_effects/retraction_effects_step4_implementation_summary.md).
## Access history in User Access — October 21, 2026

- [x] Removed the detached Feature Flags paragraph and loose User Access audit link. Show five recent events in User Access, with concise summaries, expandable canonical evidence and conditional View all.
- [x] Keep legacy uncertainty and authentication failure/retry feedback; protect history with authenticated operator authorization and no-store. Hint-only operators get recovery; authenticated members (including forged operator hints) receive no protected history.
- [x] Actual Chromium flow: Tools/User Access → event evidence → full history/older page → return; empty history, grant/invitation/policy/legacy events, 111-event shared-date paging, expired-session signing/retry, invalid cursor, keyboard expansion, pending approvals and source links. Existing Forte retry/parity harness passes.
- [x] Loaded phone/desktop at 390/1280 px across all 16 themes, recent and expanded full history; no page overflow. Reviewed `/tmp/access-history-light-1280.png` and `/tmp/access-history-midnight-390.png`. Existing User Access launcher/subnav icons verified in Word97, Chicago and Midnight; no destination/icon mapping was added or renamed.
- Evidence: `node tests/browser/access_history.mjs`, `node tests/browser/forte_activity_parity.mjs`, 47 focused PHP tests. The original user's browser session was not inspected; isolated tests reproduce hint-only one-line 403 and empty authorized history separately. Non-Chromium browsers, production deployment and the full test suite were not run in this cycle.


## Browser identity ready notice — October 21, 2026 triage

- [x] Remove the routine “Browser identity ready” notice and hide its empty status element; retain necessary pending/failure/recovery feedback and explicit Account results. [Triage and acceptance](browser_identity_ready_triage_2026-10-21.md).
- Implementation and local verification are recorded under [Browser identity ready](#browser-identity-ready--october-21-2026) below; this supersedes the initial source-only triage status.
- [ ] Deploy and verify the notice removal on the live instance; local checks did not establish production completion.
- [ ] After verified completion, reply under the original feedback comment as requested by the user; distinguish this fix from the other composer issues in that comment.

## Import CLI recovery guidance — October 20, 2026

- [x] Removed unconditional `--resume` advice from import failures; show recovery guidance only when the selected destination has a pending journal. Replaced generic public-download wording with HTTP status, bounded sanitized source detail, and source retry guidance.
- Verification: Actual CLI/HTTP tests cover initial preview/import success, source failure without a journal, failure with an independently pending journal, interrupted publication, and successful resume. Full suite: 1372/1377 passed; all five failures reproduced on unchanged `main` and are listed in the [implementation summary](legacy_backup_compatibility/legacy_backup_compatibility_step4_implementation_summary.md). Browser layout/theme checks are inapplicable: this change affects terminal output only. Production source and user WSL verification remain pending.
## Same-author collapse toggle — 2026-10-21

- [x] Added the concise “Collapse posts from same author” control using the existing Feature Flags UI and recovery feedback. No new explanatory panel or navigation destination.
- [x] Isolated Chromium acceptance: real signed disable/enable/reset, reload persistence, anonymous read-only/rejected writes, environment lock/rejected writes, and failed-save retry.
- [x] Loaded root/later continuation runs, agent/other author boundaries, separate metadata/actions/counts, empty replies, expanded reply composer and long prose at 390/1280 px across light, dark, console, Word97, Chicago, Midnight, Arena, Sticker, and Whitehot. No page overflow; reviewed phone Midnight and desktop Word97 screenshots.
- Evidence: `node tests/browser/same_author_collapse.mjs`; screenshots `/tmp/collapse-{theme}-{width}-{state}.png`. Synthetic author labels are seeded only in the isolated fixture read model. Production deployment and non-Chromium browsers were not tested.


## Next audit — candidates to verify

Historical intake: all seven candidates below were closed by the October 23 audit pass.

These source-review candidates are not confirmed removal decisions. Review the
rendered states before choosing changes; keep necessary consequences and recovery
visible. An unchecked item remains open until changes and verification are recorded,
or the review establishes that the existing copy should remain.

- [x] **Outbox** — Review repeated action summaries and technical timestamps,
  including “Action time (signed)” and “Integration time pending.” Check empty,
  draft, queued, published, failed, and retry states. Keep delivery uncertainty,
  unsaved work, and recovery actions clear. Source: `public/assets/outbox.js`.
- [x] **Bookmarklets** — Review overlap among the introduction, installation
  instructions, group notes, and button descriptions. Check same-window and
  new-window groups, copy success/failure, and phone installation. Retain necessary
  setup, compatibility, and popup-blocking guidance. Source:
  `templates/pages/bookmarklets.php` and its browser feedback.
- [x] **Fastmod** — Review the enabled-score summary against checked controls,
  repeated selection instructions, while keeping the full prompts visible as explicitly requested. Check operator/read-only views, settings failures, and save feedback.
  Preserve the meaning of scores, the minimum-selection requirement, and access
  recovery. Source: `templates/pages/fastmod.php` and its browser feedback.
- [x] **Offline reading** — Review repeated “Showing saved…” success feedback
  and overlapping missing-content notices. Check saved board, tags, thread,
  unavailable content, queued likes, and reconnect outcomes. Retain snapshot scope,
  freshness limitations, and actionable recovery. Sources:
  `templates/pages/offline_reader.php`, `public/assets/offline_reader.js`.
- [x] **Thread/post analysis** — Review expanded analysis for overlapping
  summaries and technical fields that do not help the reader make a decision.
  Check root/reply cards, post detail, and affected alternate views, including
  pending, failed, and completed states. Preserve useful attribution and moderation
  consequences. Source: `templates/partials/post_card.php` and shared feedback.
- [x] **Feature Flags** — Review descriptions, state badges, save feedback,
  and operator-access explanations for duplication. Check search/no matches,
  enabled/disabled/overridden flags, and save failure/retry. Keep site-wide effects
  and flag-specific consequences beside their controls. Sources:
  `templates/pages/feature_flags.php`, `public/assets/feature_flags.js`.
- [x] **Users empty state** — Review whether the explanation following “No
  visible users yet” adds necessary information. Check truly empty and
  approved-without-visible-content cases, including affected alternate views.
  Source: `templates/pages/users.php`.

Reusable verification requirements for each item:

- Inspect phone and desktop rendering after real content loads, including
  relevant expanded, empty, pending, success, partial, and failure states.
- Review shared templates and browser/server feedback together; remove
  repeated explanations and hide empty status elements.
- Verify the main action, necessary consequences, keyboard/touch access,
  recovery, page overflow, and primary-action stability in affected states.
- Update affected assertions, run relevant existing checks, and record the
  decision, changes, verification, and unresolved follow-ups before closing it.

Reduce reading required to complete ordinary forum tasks. Favor removing text over rewriting or relocating it, relying on an intuitive, explorable interface. For every finding below, first consider deleting the explanation; suggestions to shorten text or move it into help are fallbacks only when users need information the interface cannot communicate. Keep material consequences and recovery actions beside the affected control.

Source review dated October 17, 2026 covered page templates, shared partials, and selected first-party browser messages. The original review identified copy and presentation findings without rendered-state verification. Per-item notes below record the subsequent implementation and checks.

## First fixes

- [x] **Invite generation** — Removed policy mechanics; kept link-sharing and existing-account access warnings, with expiry beside the result. Verified phone/desktop rendering and issuance, redemption, and public/private zero-click browser flows. Commit: `30c4ab6e`.
- [x] **Public backup downloads** — Deleted repeated restoration explanations and preview instructions. Kept backup exclusions, matching image/repository guidance, and the index caveat. Phone/desktop rendering and five backup scope/image checks passed. Commit: `cafd7c64`. Core-route assertion follow-up: `49af02c1` (passed).
- [x] **Activity security notice** — Removed the repeated policy explanation from both activity views; kept current policy status. The Feature Flags control retains “Existing approvals remain valid.” Phone/desktop classic and Forte rendering plus seven approval history/policy checks passed. Commit: `882de3b6`.
- [x] **Profile diagnostics** — Deleted the redundant self-profile card. Technical diagnostics had already moved to User Access. Phone/desktop self-profile rendering and nine profile/access checks passed. Commit: `aa8c3cde`.

## Other cleanup

- [x] **Platform Docs discovery** — Removed the repeated source-path explanation and guide descriptions; retained paths, starting guides and the architecture disclosure. Library controls precede the explainer. Desktop/mobile search, recovery and both theme-icon surfaces passed across dynamic/static delivery; recorded in [Docs Discovery](docs_discovery/docs_discovery_step4_implementation_summary.md).
- [x] **Platform Docs landing** — Reverses part of the entry above by explicit, approved request: the landing view again shows the source-path note and one-line guide descriptions, because readers need them to choose a guide and the interface can't show that otherwise. The explainer is open again, ahead of the topic guides; the library moves to the results view. New results copy is limited to the filter, chip and page labels, plus one static no-JavaScript search notice. Verified across dynamic/static, JS on/off, 1280px/200%/320px and four themes; recorded in [Docs Landing](docs_landing/docs_landing_step4_implementation_summary.md).

- [x] **SQLite query prerequisite message** — Removed the initial database-loading explanation; retained the live status element for query feedback. PHP syntax and diff checks passed.
- [x] **Testing self-approval** — Added one conditional Account Key action, “Approve current account,” without setup explanations or a confirmation dialog. Reused existing feedback for failure/repair; recovery points back to the button. Desktop/mobile browser checks cover the action, overflow, marker removal, and persisted-failure/repair/retry. See [implementation summary](testing_self_approval/testing_self_approval_step4_implementation_summary.md).

- [x] **Activity site development heading** — [railspike_workflow.js](../../public/assets/railspike_workflow.js), activity panel. Removed “Site development · operators only” completely; workflow links remain. Browser regression passed. Commit: `6bf5bb65`.
- [x] **Account setup status** — Removed duplicate ready/setup explanations and hid empty mirrored status. Retained actionable feedback, one Ready badge, and username. Six hook checks, phone/desktop rendering, and Chromium-to-Firefox backup/restore/recovery browser checks passed. Commit: `cd95d388`.
- [x] **Key backup help** — Deleted backup/restore instructions already conveyed by controls and PNG format mechanics. Kept access-loss, forgotten-passphrase, and original-file warnings. Phone/desktop expanded panel, PHP syntax, and Chromium-to-Firefox PNG backup/restore/rejection checks passed. Commit: `01cf0f83`.
- [x] **Storage and privacy controls** — Shortened the guest-publication label and removed repeated publication timing from storage details. Kept one consequence sentence and browser/server/cookie scope. Phone/desktop expanded controls and guest-key runtime-option check passed. Commit: `2aaa9bf6`.
- [x] **Lobby recovery and invitation help** — Removed redundant approval and account instructions and optional username advice. Added direct sign-in recovery and kept automatic invitation acceptance notice. Phone/desktop lobby rendering and cleared-session, anonymous/pending access checks passed; invitation acceptance flows were verified with Invite generation. Commit: `6f1b5b27`.
- [x] **Visitor statistics** — Reduced the introduction to request scope and privacy, and shortened the existing counting details. Retained exclusions, overlapping estimates, retention, and unavailable/partial feedback. Phone/desktop expanded rendering and three statistics page/observer checks passed. Commit: `bfa5582e`.
- [x] **Composer introduction** — Deleted the paragraph describing the editor and optional sections. Phone/desktop rendered labels and compose disclosure keyboard/menu checks passed. Commit: `20809e16`.
- [x] **Backup success feedback** — Removed verification jargon and repeated storage advice. Kept “download started” and separated reminder-save failure onto its own line. Phone/desktop forced reminder failure, JavaScript syntax, and cross-browser download/restore/recovery checks passed. Commit: `1710c627`.
- [x] **Offline health recovery** — Replaced HTTP guidance paragraphs with a direct Open over HTTPS link; API explanations remain in diagnostics. Real insecure-origin phone/desktop checks verified the URL, missing-browser-API state, and no overflow. Offline health route and JavaScript syntax checks passed. Commit: `fe6b2e1f`.
- [x] **Private message send recovery** — Removed duplicate generic delivery failure and retained-draft reassurance; combined unconfirmed delivery and unsaved recovery into one outcome/action. Specific errors, duplicate-send protection, and keep-open warning remain. Four composer checks and full desktop/mobile messaging browser suite passed, including lost acknowledgments, reload, storage failure, and disabled messaging. Commit: `88d4bd21`.
- [x] **Root approval evidence** — Deleted the redundant introduction, repeated missing-facts notice, and history-count explanation. Missing authorizer/acceptance time now appears once beside repository history, with commit dates explicitly limited to file history. Phone/desktop rendering and all seven root-evidence checks passed. Commit: `55bdfb3f`.
- [x] **Image attach control** — [image_compose_fields.php](../../templates/partials/image_compose_fields.php), compose menus. The standalone “Choose an image” button became “Attach image” in the `…` menu of thread and reply forms; the error text no longer says “Choose an image”. Prior implementation: `2f1d224b`.

## Verify each fix

- [x] Read the rendered flow on desktop and mobile, including relevant empty, success, failure, and conditional states. Confirm the main action is easy to find.
- [x] Remove text that repeats visible controls or state. Check shared partials and browser/server feedback so the same explanation does not return through another source.
- [x] Confirm concise copy still explains material access, privacy, data-loss, and recovery consequences at the relevant decision. Keep useful help accessible without relying on hover alone.
- [x] Update copy assertions affected by the edits and run the relevant existing checks. Mark individual findings complete only after their UI changes are verified.

## Member directory / access split

- [x] Standard Users and member/profile subpages — removed approval controls, key inventories/history, and technical diagnostics; retained public status/attribution, messaging and contextual User Access recovery links. Prior verification: `7fd59cd1`.
- [x] Tools User Access — concise account/queue links; existing policy consequences and signing failures remain beside actions. Technical key details stay expandable. Standard legacy history anchors and pagination retain a path to Tools. Prior verification: `7fd59cd1`.
- [x] Forte compatibility — retained its combined directory/access UI; shared history links remain within Forte. Prior verification: `7fd59cd1`. This cleanup only changes the shared activity security notice in Forte.

## Completion verification — October 19, 2026

- Changes were completed as individual one-shots, with one implementation commit per remaining finding. Each commit included its completion note; the next documentation update recorded its hash. The backup core-route assertion required the follow-up recorded above.
- Isolated fixture pages were rendered at 390px and 1280px; no horizontal overflow was detected in the reviewed flows. Existing browser suites covered invitation success/failure, text/PNG backup and cross-browser restoration, composer controls, and message delivery/recovery. PHP checks covered access boundaries, backup scope, policy history, statistics, offline health, and missing/malformed/current root evidence.
- Recovery checks included a real insecure HTTP origin with a verified HTTPS link target and forced backup-reminder persistence failure. Specific message errors and unconfirmed-delivery/unsaved-recovery warnings remain visible.
- The core-route smoke check passed after its obsolete backup-copy assertion was updated. The account hook suite passed with pre-existing missing `identityHint` warnings in its minimal fixture. No production data or external services were changed by these checks.

- [x] **Security review entry** — Moved the operator-only link from standard and Forte Activity navigation to User Access beside Pending approvals; shortened it to “Security review”. Existing review URLs and authorization remain intact.
## New-member approval meaning — October 19, 2026

- [x] Kept the conduct/integrity consequence in the existing new-member review, because the approval control cannot communicate this responsibility alone. Account-key access warnings remain; own-key and cross-account-key grants omit the new-member wording. Pending approvals now use the same confirmation. Policy/access/prepared-approval checks passed (14/14); desktop/phone browser review covered cancellation, signing failure and retry; real HTTP signed approval covered all three classifications, 390px/1280px new-member rendering, history/rebuild persistence and no overflow. See the [implementation summary](user_approval_meaning/user_approval_meaning_step4_implementation_summary.md).

- Follow-up: at the user’s request, restored one-click pending-list approval, removing the confirmation introduced in this cycle. The pre-existing profile review and its conduct/integrity explanation remain. See the implementation summary for verification.

## LLM exchange display — October 19, 2026

- [x] Removed LLM exchange links from shared thread root/reply cards and stopped fetching exchange lists for thread pages. Post detail pages now render their own exchange links beside the post metadata, retaining approved-viewer, feature-flag, and retraction visibility checks. Two targeted write-API smoke tests passed, covering thread absence, root/reply detail links scoped to the selected post, anonymous/disabled UI absence, and retracted exchange privacy. PHP syntax and diff checks passed.

## Agent reply availability notice — October 19, 2026

- [x] Removed the completed-analysis availability notice and “View agent reply” link from shared root/reply cards and browser generation feedback. Pending and failure feedback remain. PHP/JavaScript syntax checks and three targeted write-API checks passed, covering selected-mode completion rendering and hidden browser feedback for generated/already-posted replies.
## Compose first paint stability

- [x] Dedicated thread and reply pages — moved existing identity/status feedback below the form so initialization does not move the action row. Existing errors and recovery feedback remain visible; no explanatory copy added. Reserved the image picker footprint during permission checks and rendered Outbox actions before JavaScript initialization. Verified mobile/desktop geometry across Light, Word97, Chicago, and Windark, upload permission states, and both Outbox saves with `node tests/browser/compose_layout_stability.mjs`.
- [x] Compose action alignment follow-up — aligned Create thread and More actions without adding UI text; removed inherited submit spacing and allowed both controls to share one row on mobile. Regression now checks equal top edges and heights as well as first-paint stability.

## Post retraction sweep

- [x] Separate accepted retraction from local cleanup: one-time “Local cleanup queued.” acknowledgment after reload; enqueue failures keep a concise warning and existing Retry retraction control visible. No new navigation or internal storage explanation in the flow. Verified author/operator/account/partial browser scenarios and keyboard/Escape/touch menu behavior.

- [x] Platform Docs retraction entry — concise title and task-focused description under Operations; reuses the existing document list and reader.

- [x] **Agent button label** — Shortened “Request agent response” to “Agent” on shared thread root and reply cards. Updated the existing rendered-page assertion; targeted write-API smoke test, PHP syntax checks, and diff checks passed.

## Pending reply identity notice — October 19, 2026

- [x] Removed “Posting as your browser identity” from pending reply cards; omit the metadata row when no author label is available. Existing author labels, posting status and failure/retry behavior remain. Four targeted browser-signing renderer/submission/recovery checks and JavaScript syntax passed. Tracks Zenmemes feedback Feature 33.

## SQLite viewer copy cleanup — October 19, 2026

- [x] Removed the backup warning, initial loading prerequisite/status copy, redundant query heading, preset descriptions, and query success announcement. Reduced the introduction to read-only/local execution, shortened download links and invalid-query feedback, and kept provenance plus the saved-data caveat in one place. Empty status elements are hidden; loading, errors, refresh recovery, pagination, and effective-query details remain.
- Verification: PHP/JavaScript syntax and diff checks passed; all six targeted SQLite smoke checks passed after updating copy assertions and one stale preset-selection assertion. Existing listing-query browser suite passed, including standalone/dialog use, pagination/sorting, storage denial, invalid queries, and load recovery. Live 390px/1280px checks covered initial/loaded/success/invalid-query states; desktop had no overflow. The loaded mobile page initially had horizontal overflow, also reproduced using the prior JavaScript (397px document at 390px viewport); resolved in the follow-up below.

- [x] **SQLite mobile overflow follow-up** — Constrained the query pagination flex item to its output width so its controls wrap on narrow screens. Added standalone browser coverage at 320px, 390px, and 1280px for page/container overflow and working Previous/Next controls; the full listing-query browser suite passed. Live 320px/390px checks also verified horizontal table scrolling and expanded effective-query details without page overflow. Diff checks passed.

## Markdown reader
- [x] Keep existing document/source navigation. Added only code-language captions, collapsed metadata, and unavailable-source/image labels where formatting alone cannot communicate the fallback. Table/code scroll regions have accessible names; no extra reading instructions or controls. Verified desktop/mobile and keyboard with JavaScript disabled.

## Shared Fastmod tagging flag — October 20, 2026

- [x] Removed the obsolete Fastmod explanation “Scores do not trigger actions” and shortened its existing Feature Flags link to the shared tagging control. Reused the existing flag row, signed save/failure feedback and tag presentation; no new styling or navigation destination.
- Verification: real-browser signed toggle, simulated failed-save/retry, anonymous refusal, no model call on save, root tagging and site-off behavior passed. At 390px/1280px, checked light/dark/console/Word97/Chicago/Midnight flag and tag discovery without page overflow; inspected phone Midnight and desktop Word97 screenshots. Existing Feature Flags toolbar browser checks passed for filtering, empty/read-only states, keyboard and failed-save preservation. No unresolved layout issue introduced by this row was observed.

## System State query controls

- [x] Restored visible inline SQL on System State, with compact magnifying-glass buttons opening the query viewers. Accessible names and tooltips retain the query context; other pages keep their existing controls. PHP syntax and existing query coverage checks passed.

- System State follow-up: query viewer icons use flat, transparent buttons without borders or shadows, including hover/pressed theme states; keyboard focus remains visible. CSS diff check passed.

## Board composer first focus — October 21, 2026

- [x] Removed the redundant readonly prompt textarea and its disclosure arrow; one editable textarea uses the existing board prompt and expands actions in place. No extra instructions or repeated controls.
- Verification: Real-board Chromium/Firefox/WebKit checks at 390px/1280px across Light, Word97, Chicago and Midnight; first focus without scripted scroll/transfer, draft/selection, empty collapse, failure/retry, successful publication, native image chooser and no-script controls passed. Inspected phone Word97 collapsed and Midnight expanded screenshots. Physical iPhone keyboard acceptance remains pending; inline-reply focus and floating-action overlap are separate work.

- Board composer correction: Restored the compact prompt and full expanded controls while retaining one editor and no disclosure arrow. Initial CSS applies before deferred scripts, preventing Post flashing and relocating after paint. Chromium/Firefox/WebKit first-paint geometry, true height expansion/empty collapse, drafts, selection, retry, attachments and no-script checks pass across phone/desktop and four themes; refreshed Light phone screenshots inspected. Actual iPhone keyboard acceptance remains pending. Reply-form Railspike remains paused.

## Browser identity ready — October 21, 2026

- [x] Removed routine “Browser identity ready” copy and hid empty status containers. Pending, failure, technical-details recovery, and explicit Account outcomes remain visible when needed.
- Verification: 88 browser-signing, lazy-compose, and identity-diagnostics checks passed. Chromium checks passed for 24 standalone composer route/theme/viewport/permission cases and 32 shared board, expanded inline-reply, paned New Thread, and QDB Add Quote cases at 390px/1280px across Light, Word97, Chicago, and Midnight. Checked empty/loaded readiness, focus, preserved drafts, pending/failure-to-ready transitions, stale technical-details cleanup, action geometry, and page overflow. Explicit Account feedback, both Outbox saves, and real signed thread/reply publication passed. Inspected the expanded Midnight phone screenshot. Syntax and diff checks passed.
- Limitations: browser checks use local fixtures and emulated viewports; physical phones and production were not checked. Deployment and the source-comment closeout remain pending. Separate composer focus/jumping requests are not resolved by this change.

## Saved home-page draft stays collapsed — October 21, 2026

- [x] Bug 03: restored home-page drafts stay compact until focused. Text, selection, empty-collapse, warning, and attachment behavior are preserved. No UI text or controls added; inline reply behavior is unchanged.
- Verification: 85 signing/lazy-compose checks and Chromium/Firefox/WebKit at 390px/1280px across Light, Word97, Chicago, and Midnight passed. Covered long restored drafts, background status/pageshow, focus, overflow, failure/retry, signed publication, and no-script controls. Inspected phone collapsed and desktop expanded screenshots; syntax/diff checks passed.
- Pending: physical-phone and production checks, deployment, source-comment reply. Other composer-jumping reports remain separate.
## Reply composer focus and layout — October 21, 2026

- [x] Removed the redundant readonly inline-reply prompt and collapsed disclosure arrow. The canonical editor preserves real compact/expanded behavior from first paint; no extra explanatory copy or repeated submit control.
- [x] The phone editor, status/validation feedback and original action row share reserved space, including the open menu. Oversized feedback/attachments, tiny viewports or zoom return to usable ordinary flow. Desktop and Forte do not activate the phone panel.
- Verification: Chromium/WebKit/Firefox matrices cover explicit editor/action/error/menu separation, viewport changes, long draft/selection, rotation, reopening, fallback and restoration. Real inline/dedicated reply checks cover unsupported-character correction, failed prepare/retry, repeated pending activation and one persisted reply; native anonymous/attachment handling and signed image reply pass. Four-theme phone/desktop first-paint and true collapse/expansion checks pass; Light, Word97, Chicago and Midnight phone composing screenshots inspected. Fixed Midnight spacing overriding the panel boundary and added a whole-panel viewport assertion. No-script and the corrected board composer retain behavior. Physical iPhone Safari/Firefox keyboard and browser-chrome acceptance remains pending user testing; browser emulation is supplementary.

## Detached Activity workflow block — October 23, 2026

- [x] Removed the private workflow block above Activity, its client rendering/fetching and Activity workflow script inclusion. Existing thread/post workflow controls and documented APIs remain available; no replacement copy or navigation added.
- Verification: operator/anonymous, JavaScript enabled/disabled, 390px/1280px Activity matrix passed with ordinary filter navigation and no overflow. Observed zero workflow requests through the former polling interval and visibility refresh. Existing signed start/answer/revise/approve, failure/retry and saved-key resumption journey passed. Standard Activity native pagination, empty filter, invalid-position/HTTP recovery, RSS and opening an entry passed with scripts on/off. All 13 themes passed phone/desktop overflow checks; inspected phone Activity heading/navigation screenshot and Word97 loaded-content/pagination screenshot. Existing Forte append/detail checks also passed.
- Limitations: local fixtures and emulated viewports; production deployment/reload and physical-device checks pending. This removes one non-repository workflow block; complete repository coverage and script-free private workflow reading are separate proposals. See the [implementation summary](./railspike_workflow_visibility/railspike_workflow_visibility_step4_implementation_summary.md).

## Access history merge verification — October 23, 2026

- [x] Retained shared standard Activity Previous/Next/First page controls and private sign-in recovery when merging Access history. Relevant-file evidence preserves signature and unavailable-commit status.
- Passed merged-code browser checks for Access history (16 themes at 390/1280), standard Activity (13 themes, native controls, JS on/off) and Forte append/Commits/parity; 15 focused PHP checks passed. Full-suite and deployment verification remain unperformed.


## LCD palette selector — October 21, 2026

- [x] Added Green, muted Amber, grayish Purple, and Gray choices to one LCD-only control left of the theme selector. No explanatory copy or settings page. Theme selector top/right offsets remain stable.
- Verified pointer/keyboard, phone/desktop rendering, text/control contrast, saved preferences/first paint, fallback and stylesheet recovery. See the [implementation summary](lcd_color_choices/lcd_color_choices_step4_implementation_summary.md) for commands, coverage, and the existing blocked-storage composer limitation. Physical-phone and production checks remain pending.

## LCD palette merge verification — October 23, 2026

- Merged current remote main and LCD palette work, retaining both verification histories. Adapted restored home-page draft engagement to the shared composer binder while preserving inline-reply expansion behavior.
- Passed `node tests/browser/lcd_palettes.mjs` and `node tests/browser/board_compose_focus.mjs` on merged code: Chromium phone/desktop palette, contrast, layout, persistence, keyboard, rotation/recovery, four-theme draft focus, failure/retry, signed publication and no-script checks. JavaScript/PHP syntax and diff checks passed. Existing blocked-storage composer errors remain separately identified by the LCD check. Full-suite, physical-device and production checks were not performed for this merge.

## Consecutive reply continuation — October 23, 2026

- [x] Keep routine identity/posting chatter out of the active composer. Pending/failed status and Retry belong to each captured reply; confirmed replies use the complete canonical post card and its normal actions. Phone re-entry uses the existing field without a help panel or new navigation control.
- [x] Actual local signed text/image flows cover immediate display with requests held, concurrent/reversed completion, retained newer draft, lost-response/reload/two-tab/expiry/storage recovery, anonymous and no-script posting. Chromium phone/desktop rendered continuation passes both routes across all 16 explicit themes; Firefox and WebKit pass the same functional flow across Light/Word97/Chicago/Midnight. Long content stays within the local stack and page bounds; representative desktop Word97/Midnight and phone Word97/Midnight screenshots inspected in `/tmp/reply-continuation-review/`.
- [x] Removed an initially hidden stack's first-paint spacing shift, corrected fixed theme status-bar overlap and preserved the desktop editor through the browser's cleared-caret rendering adjustment. Existing layout/readiness and image browser regressions pass; detailed commands and browser limits belong to the [implementation summary](reply_continuation/reply_continuation_step4_implementation_summary.md).
- [ ] Physical iPhone Safari/Firefox keyboard, caret, rotation and one-tap re-entry acceptance; production rollout/F01 acceptance remain pending. No new/renamed navigation destination or external dependency.

- Reply continuation correction, October 23: removed the accepted placeholder's “Open reply” presentation. Reconcile the full canonical body/metadata/actions in place; pending and rendering-failure recovery remain distinct from publication. Verified complete long reply HTML, signed Like, draft isolation and rendering-only Retry in three engines; phone four-theme layout/one-tap checks and representative Midnight/Word97 screenshots pass. This corrects an omission in the original acceptance coverage.

- Ordinary-flow correction: removed the separate “Your replies” region and its fixed-height/inner-scroll styling. Posted cards are direct siblings in the existing page, with canonical same-author grouping, bylines and counts reconciled in place. No new help text or navigation was added. Full-card/reload parity and phone reading/re-entry pass on both routes in Chromium/Firefox/WebKit (four themes); Chromium continuation/recovery also passes all 16 desktop/phone themes. Shared restoration fetches prevent the long-history request burst exposed by the first sweep. Device/deployment limits remain in the implementation summary.

## Outbox copy cleanup — October 23, 2026

- Removed the unlinked duplicate action summary, unchanged Last updated timestamp, absent signed/integration timestamps, and routine queued/accepted/cancelled explanations. Retained linked targets, actual signed/integration times, draft locality, sending uncertainty, failures and recovery controls. Empty status elements are hidden.
- Verification: six existing Outbox presentation/state/storage checks passed. Chromium production-script fixture covered nine expanded states, empty state, keyboard disclosure, Queue transition and failed Send feedback with retry control; Light/Word97/Chicago/Midnight at 390px/1280px passed overflow checks. Inspected Midnight phone screenshot (`/tmp/copy-outbox-midnight-390.png`). Local controlled browser fixture; actual server delivery, physical devices and production deployment were not exercised. No dependencies added or changed.


## Bookmarklets copy cleanup — October 23, 2026

- Removed the general introduction and repeated same-window note; removed repeated Compose Thread/window mechanics from seven button descriptions. Kept the installation instruction, content differences between Clip/Rip/Tweet/+URL, x.com scope, iPhone grouping and popup/iPhone warning.
- Verification: existing seven-variant behavior/copy checks and real Chromium clipboard/keyboard/fallback/failure/retry suite passed. The actual isolated Bookmarklets route loaded through Tools; available themes at 375px/1280px passed copy-button geometry and focus checks. Inspected `/tmp/bookmarklet-copy-mobile.png`. PHP syntax and diff checks passed. Physical-phone installation, qutebrowser and production deployment were not verified. No dependencies changed.
- Previous task commit: Outbox `a927c3c3f`.

## Fastmod surrounding copy — October 23, 2026

- User refinement: keep full Fastmod prompts on the page. Preserved the complete introduction and every rubric prompt, visible without expansion. Removed the enabled-score list repeated by checked controls and the extra selection explanation; retained minimum selection, score semantics in the prompts, read-only access guidance and recovery. Hid initially empty status; removed the transient Saved notice before reload.
- Verification: three rubric checks and the existing real signed-save/scoring browser suite passed (including rejected empty selection, selected-rubric persistence, no scoring on save and scoring retry). Controlled production-template/script Chromium checks covered operator/read-only/settings-error views, full prompt equality/visibility, validation/signing recovery and overflow in Light/Word97/Chicago/Midnight at 390px/1280px. Inspected Word97 phone screenshot. Syntax/diff checks passed. Physical devices and production unverified; no dependencies changed.
- Bookmarklets follow-up: four-theme 375px/1280px page-overflow checks passed. Its task commit is `88b02d864`.

## Offline reader copy cleanup — October 23, 2026

- Removed routine saved-content success strings (already hidden by existing status policy), duplicate missing-tag status/count and duplicate missing-thread paragraph. Missing content retains one reconnect instruction; saved-image scope and archive indicators remain. Explicit queued-Like and reconnect-processing outcomes are now visible rather than hidden with routine load successes, preserving delivery uncertainty and the Outbox recovery path.
- Verification: 19 existing snapshot presentation/thread/cache-worker checks passed. Chromium loaded the production reader template/script and real SQLite runtime with isolated loaded/empty snapshots; board, tags, existing/missing tag and existing/missing thread states passed. Checked single missing-content recovery, queued Like/Outbox access, reconnect outcome and four-theme 390px/1280px overflow. Inspected Midnight queued-Like screenshot. An initial browser probe lacked UTF-8 metadata; corrected the temporary fixture before the successful run. Real network reconnection/delivery, physical devices and deployment remain unverified. Syntax/diff passed; dependencies unchanged.
- Previous task commit: Fastmod `0e2663ba3`.

## Thread/post analysis copy — October 23, 2026

- Removed the generated Post summary and Question classification beside the original content in both shared root/reply templates. Kept provider attribution, moderation summary/recommended action, quality/respondability/reasons, suggested response and Unicode evidence. Canonical analysis and API data are unchanged; this is reader presentation only.
- Verification: four existing write-API checks passed for idempotent analysis, missing configuration, Unicode warnings/visibility and related content. Updated existing assertions and checked approved post-detail output as well as thread output. Actual HTTP-rendered root/detail/anonymous fixture output passed Chromium keyboard expand/collapse, retained attribution/moderation and four-theme 390px/1280px overflow checks; inspected Midnight phone detail screenshot. The initial detail assertion lacked the approved identity cookie; corrected the test setup before passing. Syntax/diff passed. No browser pending/failure generation lifecycle rerun, physical devices or production verification; those paths were not edited. No dependencies changed.
- Previous task commit: Offline Reading `e9a611a7c`.

## Feature Flags copy cleanup — October 23, 2026

- Removed routine Saved feedback after successful toggle/reset; the switch/state/override now communicate the result. Empty statuses are hidden; Saving, failed saves and navigation-refresh recovery remain visible. Reduced three repeated Fastmod help links to one concise Fastmod link beside the parent scoring flag. Kept site-wide consequences, effective-state labels, flag descriptions, dependencies and locked/read-only reasons.
- Verification: existing toolbar browser suite passed search/no matches, filters/counts, enabled/overridden/locked/read-only/no-JS states, signed-save lifecycle with controlled responses, toggle/reset, delayed saves, failure recovery and keyboard/focus preservation. Extended its actual stylesheet/layout coverage to Light/Dark/Console/Word97/Chicago/Midnight at 375px/1150px and asserted hidden successful-save status. Inspected Word97 phone screenshot. Targeted PHP flag/evaluator/private-message checks passed; syntax/diff passed. Physical devices and production unverified; dependencies unchanged.
- Analysis follow-up: repeated four-theme root/detail/anonymous rendering with every theme stylesheet explicitly loaded; inspected the corrected Midnight phone screenshot. The first pass changed attributes without loading all stylesheets. Analysis task commit: `173b897ee`.

## Users empty-state copy — October 23, 2026

- Removed the explanation beneath “No visible users yet.” Populated directory, agent attribution and profile links are unchanged. Review found the explanation could mislead: existing approved profiles with zero thread/post counts are still returned by the directory query.
- Verification: eight existing profile-content/theme and directory-invalidation checks passed. Controlled production-template Chromium empty/populated views passed keyboard member-link navigation and Light/Word97/Chicago/Midnight overflow checks at 390px/1280px; inspected Midnight phone empty screenshot. The actual isolated Users route covered a populated approved profile, that profile with zero content counts, and no approved profiles by modifying only the disposable fixture read model. The first actual-route probe assumed bootstrap had no profiles; corrected that assumption and explicitly exercised all three states. Forte has its own template and was not changed. Physical devices/production unverified; syntax/diff passed and dependencies unchanged.
- Previous task commit: Feature Flags `d587823f4`.

## Audit pass closeout — October 23, 2026

- All seven original Next audit candidates now have individual cleanup/verification records and task commits, each including this checklist. The initial tracking review was committed as `9e0225c47`; earlier task hashes are recorded in subsequent entries. `git log -- docs/plans/ui_copy_audit_checklist.md` identifies each task's own commit.
- Final core-route and Bookmarklets/compose-prefill smoke checks passed (2/2). Feature Flags targeted PHP checks passed (25/25). No new or updated dependencies, navigation destinations, icon mappings, generated assets or `todo.txt` changes.
- Newly observed candidates remain unchecked under Next phase. These local changes have not been deployed or verified on the live instance; existing production acceptance and source-comment follow-ups remain open. Temporary browser scripts/screenshots are under `/tmp/`; no full-suite or physical-device acceptance is claimed.

## Outbox aggregate summary — October 23, 2026

- Removed the loaded total/attention sentence repeated above state-labelled rows. Nonempty Outbox status is hidden; individual action states, local-draft scope, delivery uncertainty and recovery remain. Empty-state and storage/action errors still use the visible status.
- Verification: six existing presentation/state/storage checks passed. Chromium production-script fixture passed nine expanded states, hidden loaded summary, empty state, keyboard disclosure, queue transition, failed-send feedback and four-theme 390px/1280px overflow. Screenshot evidence: `/tmp/copy-outbox-*.png`. Local controlled fixtures; server delivery, physical devices and deployment unverified. JavaScript syntax/diff passed; dependencies unchanged.

## Analysis no-finding copy — October 23, 2026

- Omitted empty/none moderation recommendations and benign Unicode sections in both root/reply templates. Unicode labels, suspicious code points, non-none review priority, review concerns or recommended review actions keep the section and its script/evidence details visible. Analysis storage/API data and moderation severity remain unchanged.
- Verification: three targeted write-API checks passed for benign/idempotent analysis, missing configuration and mixed-script risk. Updated benign assertions and added risky thread coverage alongside risky post detail. Chromium replayed actual rendered benign/risky root/detail and anonymous outputs, checking keyboard disclosures, retained risk attribution/evidence, omitted no-finding fields and Light/Word97/Chicago/Midnight overflow at 390px/1280px. Inspected Midnight phone risky detail screenshot (`/tmp/copy-analysis-risk-detail-midnight-390.png`). Syntax/diff passed; physical devices, live provider generation and deployment unverified. No dependencies changed.
- Previous item commit: Outbox aggregate summary `ed7f14f33`.

## Post-detail evidence review — October 23, 2026

- Decision: retain the evidence header. Thread is the return path, Score is the post's score, Source opens its canonical record, Commit exposes history, and Signature distinguishes signed/unsigned provenance. Public key links open the key record; the bootstrap-only Advanced disclosure instead exposes raw public-key contents. These serve distinct navigation/provenance purposes; this review found no safe duplicate evidence to remove. No product changes in this item.
- Verification: production TemplateRenderer/shared partials rendered signed, unsigned, unavailable-commit, retracted and bootstrap-identity states in Chromium. Verified one source presentation, visible score, signed key/signature links, explicit unavailable history, retraction notice and expanded identity key; keyboard Source navigation passed. Light/Word97/Chicago/Midnight at 390px/1280px passed overflow checks; inspected Word97 phone signed screenshot. Two existing post-exchange/retraction API checks passed. Evidence links used controlled local destinations, not live Git/signature verification. Physical devices and production unverified; dependencies unchanged.
- Previous item commit: analysis no-finding cleanup `526dde43f`.

## LLM Exchanges introduction review — October 23, 2026

- Removed “newest first” from the introduction; descending time order is visible in the table. Retained “Private provider conversations.” because private-data scope is not conveyed by the title or columns. Empty feedback, record links, statuses and access/visibility policy are unchanged.
- Verification: eight existing exchange-recorder/store and post-exchange/retraction API checks passed, including visibility filtering and provider transport failures. Production-rendered loaded/empty list states passed four-theme 390px/1280px Chromium overflow checks with visible post/exchange links; inspected Midnight phone list screenshot. Syntax/diff passed. Browser fixtures used controlled rows; actual provider calls, physical devices and deployment unverified. Dependencies unchanged.
- Previous item commit: evidence retention review `48d4f7f95`.

## Visitor statistics initialization copy — October 23, 2026

- Removed the sentence explaining when counts appear; retained the initializing state itself. Unavailable-state recovery, incomplete-period warning, request/privacy scope, chart/table and expanded counting limitations remain.
- Verification: ten existing statistics configuration/store/observer/page checks passed, including initialization, partial periods and operator-session access. Chromium production-renderer fixtures covered initializing, unavailable, loaded, partial and zero-request periods; expanded counting/privacy details and Light/Word97/Chicago/Midnight overflow passed at 390px/1280px. Inspected Midnight initializing and Word97 partial phone screenshots. Final core-route smoke passed. Syntax/diff passed; physical devices and production deployment unverified. Dependencies unchanged.
- Previous item commit: LLM Exchanges introduction `6dfc100cf`.

## Second audit pass closeout — October 23, 2026

- Closed all five current-phase candidates, each in an individual commit including this checklist. Four copy changes; evidence-header review retained the existing UI with its rationale. No new dependencies, navigation destinations, icon mappings, Fastmod prompt edits or `todo.txt` changes.
- Collected five further candidates below; these remain observations for a future pass. Local controlled browser fixtures and targeted regression checks do not establish live-instance deployment. Full-suite and physical-device acceptance were not performed.

## Current phase — October 23, 2026

Reviewed candidates; decisions and verification are recorded above.

- [x] **Outbox loaded summary** — Assess whether the total/attention count adds value above the visible state-labelled rows, especially with many completed items. Retain actionable storage failures and empty-state feedback.
- [x] **Post analysis no-risk fields** — Review routine “Recommended action: none,” “Unicode risk: none” and script inventories in expanded analysis. Check benign and risky posts; retain actual warnings, moderation consequences and useful evidence. Sources: `templates/partials/post_card.php`, `templates/partials/thread_root_card.php`.
- [x] **Post-detail evidence header** — Review whether the Thread/Score/Source/Commit/Signature block repeats nearby post identity/evidence disclosures. Check signed, unsigned, unavailable-history and retracted posts before deciding; preserve provenance and recovery. Source: `templates/pages/post.php` and shared identity details.
- [x] **LLM Exchanges introduction** — Review whether “Private provider conversations, newest first” adds information beyond the title, access context and time-ordered table. Preserve private-data scope and empty/error feedback. Source: `templates/pages/llm_exchanges.php`.
- [x] **Visitor statistics initialization** — Review the two-sentence initialization notice for repetition and whether unavailable/initializing states need different recovery. Retain request scope and privacy limitations. Source: `templates/pages/visitor_statistics.php`.

## Outbox row labels — October 23, 2026

- Removed the generic “Local action” suffix when a row has no saved title. Retained action and state: a thread subject alone does not identify the operation, and delivery state is necessary before expansion. Saved titles and linked target text remain unchanged.
- Verification: six existing Outbox presentation/state/storage checks passed. Production-script Chromium fixture covered all nine states plus an unknown state, untitled draft, long title, reaction, expanded controls, keyboard disclosure, Queue, failed Send/recovery and empty state. Light/Word97/Chicago/Midnight at 390px/1280px passed overflow checks; inspected Midnight phone screenshot (`/tmp/copy-outbox-midnight-390.png`). Controlled storage/sender fixtures; real delivery, physical devices and production unverified. Syntax/diff passed; dependencies unchanged.

## Analysis response assessments review — October 23, 2026

- Decision: retain the expanded assessments. Generation recommendation, numeric score and response risk are independent inputs to automatic-reply gates; a positive recommendation can still accompany a skipped reply. Audience/author benefit and the response reason explain the assessment, while the actual reply status remains separate. Removing these would hide useful decision evidence. No product changes.
- Verification: current production templates rendered root/reply/detail cards with generated, low-score, declined and high-risk assessments. Chromium checked visible distinct assessments, keyboard expansion/collapse and four-theme (Light/Word97/Chicago/Midnight) 390px/1280px overflow. Inspected `/tmp/copy-assessment-root-high-risk.png`. Two existing API checks passed for idempotent generated analysis and low-score skip/visibility. The first temporary root fixture lacked its title; corrected that setup and reran successfully. Controlled assessment data does not establish live provider behavior; physical devices and deployment unverified. Dependencies unchanged.

## Post-detail Reply duplication — October 23, 2026

- Removed the header’s “Reply to this post” link. The card’s existing Reply action remains beside the content and points to the same thread/parent composer, including retracted posts. No composer or retraction behavior changed.
- Verification: current production renderer covered signed/unsigned, unavailable history, retracted, bootstrap root and long evidence-header states before/after removal. Chromium verified one remaining Reply, its thread/parent URL, keyboard navigation to the controlled compose destination, provenance links and Light/Word97/Chicago/Midnight 390px/1280px overflow. Inspected Word97 phone signed screenshot. Three existing analysis/post-exchange/retraction API checks passed; updated the existing post-detail copy assertions. Initial browser probes assumed the root fixture shared the reply’s thread ID and checked navigation before completion; corrected both probe assumptions before the passing run. Actual composer submission, physical devices and deployment unverified. Syntax/diff passed; dependencies unchanged.

## LLM Exchange absent request ID — October 23, 2026

- Omitted Request ID when it is missing, null or empty; available identifiers remain beside provider/model. Status, prompt/response, raw JSON, missing-response feedback and error evidence remain unchanged.
- Verification: eight existing recorder/store/post-exchange/retraction checks passed, including updated actual-route assertions for absent and available IDs and unchanged rows through retraction. Production-rendered completed, provider-error and transport-error fixtures covered present/missing/null/empty IDs, keyboard raw-evidence expansion and four-theme 390px/1280px overflow. Inspected Midnight phone transport-error screenshot (`/tmp/copy-exchange-after-transport-error.png`). Controlled provider records; real provider calls, physical devices and deployment unverified. Syntax/diff passed; dependencies unchanged.

## Visitor statistics zero-request period — October 23, 2026

- Removed “No eligible requests were observed in this period” beside the five zero totals and empty trend/table. Initialization and unavailable recovery remain distinct; incomplete collection still displays its warning, including zero-request periods. Privacy/counting limits remain in the existing disclosure.
- Verification: ten existing statistics configuration/store/observer/page checks and the core-route smoke passed. Current production renderer covered initialized zero traffic, loaded, initializing, unavailable, partial and partial-with-zero-traffic states; Chromium checked zero totals, empty rows, retained warnings/recovery and expanded privacy details across Light/Word97/Chicago/Midnight at 390px/1280px without page overflow. Inspected Midnight phone zero/partial-zero screenshots (`/tmp/copy-phase-visitor_statistics-*.png`). Controlled dashboard data; real collection interruptions, physical devices and deployment unverified. Syntax/diff passed; dependencies unchanged.

## Third audit pass closeout — October 23, 2026

- Closed the five next-phase candidates below: four copy reductions and one evidence-retention decision. Individual commits include each item’s checklist record. Outbox rows: `f9841409c`; analysis review: `1522ff68c`; post-detail Reply: `2d548631e`; absent request IDs: `2ac8ce8f9`.
- Targeted regression checks and controlled rendered phone/desktop checks passed as recorded per item. No new dependencies, navigation destinations, icon mappings, Fastmod prompt edits, generated assets or `todo.txt` changes. Full suite, physical devices and live deployment remain unverified; existing production acceptance and original feedback-comment follow-ups remain open.
- Collected three further source observations for a future pass at the bottom of this file; none is an approved removal decision.

## Third audit phase — October 23, 2026

Reviewed candidates; decisions and verification are recorded above.

- [x] **Outbox row labels** — Review action/state prefixes and generic “Local action” fallbacks against meaningful saved titles. Check long titles, reactions, untitled drafts and unknown states; preserve delivery-state distinctions. Source: `public/assets/outbox.js`.

- [x] **Analysis response assessments** — Review numeric Respondability, “generate yes/no,” Response value and Response reason together for overlap. Check why a reply was generated or skipped and what moderators need; preserve meaningful decision explanations. Sources: shared root/reply analysis templates.

- [x] **Post-detail Reply duplication** — Review the header's “Reply to this post” link against the card's Reply action. Check long evidence headers, root/reply details and retracted posts; retain an easy-to-find reply action. Source: `templates/pages/post.php`, `templates/partials/post_card.php`.

- [x] **LLM Exchange absent request ID** — Review the routine “Request ID: unavailable” field on detail pages when no provider identifier exists. Check completed, provider-error and transport-error records; retain available trace IDs and error evidence. Source: `templates/pages/llm_exchange.php`.

- [x] **Visitor statistics zero-request period** — Review the “No eligible requests” paragraph alongside zero totals and an empty chart/table. Distinguish no traffic from initialization, collection gaps and failures; retain privacy/counting limits. Source: `templates/pages/visitor_statistics.php`.

## Offline health pending feedback — October 23, 2026

- Removed the duplicate checking and refreshing sentences. The existing CHECKING/REFRESHING status remains; the empty summary is hidden while pending and shown again for results or failures. Readiness, storage errors, offline guidance and refresh recovery remain.
- Verification: existing offline-health route test passed. Chromium controlled service-worker/cache/publication fixtures covered initial and repeat pending checks, ready/missing archives, storage denial, offline and unavailable-publication states, refresh failure and successful retry. Light/Word97/Chicago/Midnight at 390px/1280px passed overflow checks; inspected Midnight phone storage-failure screenshot (`/tmp/copy-health-cycle4-storage.png`). An initial temporary browser script had a brace typo; fixed before the passing run. Physical devices, actual worker/cache lifecycle and deployment unverified. No dependency or navigation changes.

## LLM Exchange missing-content review — October 23, 2026

- Decision: retain both messages. “No prompt content extracted” identifies the reader's extraction limit without claiming the raw request is empty. “No response body was recorded” distinguishes absent body data from a successful readable response; raw non-text response data and provider/transport errors remain separately accessible. Blank sections or raw disclosures alone would not communicate those distinctions. No product change.
- Verification: eight existing exchange recorder/store/database checks passed. Production-template Chromium fixtures covered empty records, non-text request/response JSON, raw bodies, decoded text, provider errors and transport errors. Keyboard raw-JSON expansion and Light/Word97/Chicago/Midnight 390px/1280px overflow checks passed; inspected Midnight phone non-text screenshot (`/tmp/copy-missing-cycle4-nontext.png`). Controlled provider fixtures; actual calls, physical devices and deployment unverified. Dependencies unchanged.

## Analysis quality fallback cleanup — October 23, 2026

- Removed the manufactured discussion-value “unknown” when Quality contains only a good-faith estimate. Present discussion values and good-faith estimates (including zero) remain, with no leading comma when discussion value is absent/null. Root, reply and post-detail views share the decision. Retained moderation, provider and respondability unknowns because missing safety/provenance/decision inputs are materially different from a populated assessment.
- Verification: two existing post-analysis/Unicode-risk API checks passed. Production-template Chromium fixtures covered absent, complete, discussion-only, good-faith-only, null, zero and high-moderation records in root/reply/detail views; checked retained moderation action/summary and response assessments, keyboard disclosure and Light/Word97/Chicago/Midnight 390px/1280px overflow. Inspected Midnight phone moderation screenshot (`/tmp/copy-quality-cycle4.png`). Controlled historical-analysis fixtures; live providers, physical devices and deployment unverified. Syntax/diff passed; dependencies unchanged.

## Offline reader image-backup notice — October 23, 2026

- Removed the unconditional image-backup paragraph from the shared saved-reader shell, so it no longer appears above every saved board/tag/thread view. Backup still offers its separate Images collection download. Offline mode, missing-content reconnect guidance, queue outcomes and Outbox recovery remain.
- Verification: fourteen existing worker/navigation/thread-presentation and offline-reader route/control checks passed. Chromium used the real SQLite runtime with controlled loaded/empty snapshots across board (All/Newest), tags, found/missing tags and found/missing threads. Confirmed notice absence, one recovery message per missing view, queued Like and reconnect outcomes, and Light/Word97/Chicago/Midnight 390px/1280px overflow. Inspected Midnight phone board screenshot (`/tmp/copy-offline-cycle4-board.png`). Snapshot fixtures and sender stubs do not establish live delivery, worker upgrades on existing devices or deployment to the reported other instance. Syntax/diff passed; dependencies unchanged.

## Feature Flags account-key notice review — October 23, 2026

- Already removed by `904e055a7` (expired operator-session recovery), which deleted the exact detached paragraph and link from Feature Flags. No further product change. Access history remains in User Access with authenticated operator access and sign-in recovery. The other instance's intermittent display cannot be diagnosed or declared deployed from this checkout.
- Verification: three existing feature-flag behavior/operator-security API checks passed, including Feature Flags notice absence, authenticated history, permission denial and operator sign-in recovery. Existing Chromium toolbar/save checks passed for search/filter/counts, empty recovery, keyboard focus, failed/delayed saves, read-only and no-JavaScript views, and six themes at 375px/1150px; a temporary copy also asserted the exact notice is absent from editable/read-only/no-JavaScript fixtures. Inspected Midnight phone screenshot (`/tmp/feature-flags-midnight-375.png`). Controlled fixtures; actual signatures covered by existing API checks, not browser stubs. Physical devices and deployment unverified. Dependencies unchanged.

## Fourth audit pass closeout — October 23, 2026

- Reviewed all five candidates: three copy changes (offline pending feedback, sparse analysis quality, shared offline image-backup notice), one retained missing-content decision and one verification of an existing removal. Each item has its own commit with this checklist. Earlier item commits: `f10e5a5b9`, `5cf1b52a7`, `973150ad0`, `52907671e`; the Feature Flags verification is in this entry's commit.
- Targeted PHP checks and controlled rendered phone/desktop checks passed as recorded per item. No dependencies, navigation destinations, icon mappings, Fastmod prompts or `todo.txt` changes. Full-suite, physical-device and live-instance acceptance remain unverified; prior deployment and layout follow-ups remain open.
- The three observations below are future review candidates, not completed changes.

## Offline health result summary — October 23, 2026

- Removed the routine ready/not-ready sentences beside READY, PARTIAL and NOT READY. Empty summaries stay hidden; the existing live status announces results, and diagnostic rows and guidance retain missing/partial distinctions. HTTPS and refresh-failure summaries remain visible. Fixed the existing saved-content/publication warning branch to unhide its guidance instead of assigning text to a hidden element.
- Verification: existing offline-health route check passed. Production-script Chromium fixtures covered initial/repeat pending checks, ready, missing archive, storage denial, offline, unavailable publication, insecure context, refresh failure and retry. Confirmed the publication warning and HTTPS recovery are visible, routine summaries stay hidden and recovery summaries reappear. Four themes (Light/Word97/Chicago/Midnight) at 390px/1280px passed overflow; inspected Midnight phone storage-error screenshot (`/tmp/copy-health-cycle5-storage.png`). Controlled worker/cache/publication fixtures; actual lifecycle, physical devices and deployment unverified. Syntax/diff passed; zero dependency delta.

## Offline reader refresh success — October 23, 2026

- Removed “Saved reader refreshed and rechecked.” The REFRESHING status/disabled button transitions to the checked status, freshness rows and enabled button, including unchanged revisions. Refresh completion no longer overwrites missing-archive, storage or published-snapshot recovery guidance returned by the check. Refresh failures and offline recovery remain visible.
- Verification: four existing route/worker checks passed for refresh success/failure, unchanged revisions, preservation of failed-refresh data and forced refresh. Updated the route test's obsolete copy assertion after its initial expected failure. Production-script Chromium fixtures held the refresh pending, then covered changed/unchanged revisions, failure/retry, missing archives, storage denial, unavailable publication and offline refusal; confirmed retained warnings and revision/freshness output. Light/Word97/Chicago/Midnight 390px/1280px overflow passed; inspected Midnight phone publication-failure screenshot (`/tmp/copy-refresh-cycle5-publication.png`). Controlled worker/cache fixtures; actual lifecycle, physical devices and deployment unverified. Syntax/diff passed; zero dependency delta.

## LLM Exchange return-link duplication — October 23, 2026

- Removed the extra “Back to LLM Exchanges” link. The controller already supplies the shared Tools subnavigation with an active LLM Exchanges link to the same list. No destination, label, icon mapping or access rule changed.
- Verification: seven existing exchange recorder/store/retraction checks and two core-route/exchange-link checks passed. Production-template Chromium fixtures used the real Tools registry and covered decoded, empty, non-text, provider-error, transport-error and long expanded prompt/response records. Confirmed exactly one list-return link, keyboard navigation to the rendered list, raw-JSON disclosure, unclipped focused link and Light/Word97/Chicago/Midnight 390px/1280px overflow. Inspected Midnight phone navigation screenshot (`/tmp/copy-return-cycle5-long.png`). A temporary application-route probe confirmed anonymous and disabled-UI list/detail requests remain 403 and approved missing records remain 404. Controlled records; actual providers, physical devices and deployment unverified. Syntax/diff passed; zero dependency delta.

## Fifth audit pass closeout — October 23, 2026

- Closed all three candidates with individual commits including this checklist: redundant readiness summaries (`e8d66daae`), routine refresh success (`e7de37f44`) and the duplicate LLM Exchange return link (this entry's commit). Readiness warning visibility and preservation of checked recovery guidance were verified alongside the removals.
- Targeted PHP and controlled rendered phone/desktop checks passed as recorded above. No dependencies, navigation destinations, icon mappings, Fastmod prompts or `todo.txt` changes. Full-suite, physical-device and deployment acceptance remain unverified. Changes remain local; origin has advanced and synchronization is still needed before publication.
- Two further source observations are collected below for later review.

## App shell navigation (ZenMemes) — October 27, 2026

- Cycle [`ui_shell_navigation`](./ui_shell_navigation/ui_shell_navigation_step4_implementation_summary.md) moved ZenMemes to a new shell; Chouse, QDB and MIT Rap Club headers are unchanged. Copy added: "New post" (one button instead of none in the header), "You" for the account menu trigger (accessible name "You, account menu"), and "Account and more" as the menu's navigation label. No destination label changed; About, Tools, Account, Invite and a members-only Profile link moved into the account menu. Icon mappings updated for Word 97, Chicago and Midnight (Messages, Profile, New post, the account trigger).
- Verification: placement and render tests for guest, unapproved, approved and members-only viewers; existing markup-sensitive smoke tests unchanged and passing; Chrome checks with JavaScript on and off at 1280px and 390px (every guest destination reachable, New post reaches the composer, theme choice persists); all 13 permitted themes plus Auto reviewed with the menu open. Limitations: signed-in viewer states were checked through server-rendered tests, not in a browser session; no physical device.
- Follow-up for the Board cycle: the board toolbar still has its own "New Post" control beside the shell's New post.

## Board list (ZenMemes) — October 27, 2026

- Cycle 2 of the [UI redesign checklist](./ui_redesign/implementation_checklist.md#cycle-2-ui_board_list), Direct process. Removed: the board's "New Post" link (the shell has New post), "by … on … at HH:MM UTC" bylines (now "author · Oct 6", full UTC time in the date's tooltip), "(unapproved)" (now a "Pending" chip), the "Pinned" badge on each pinned thread (now one "Pinned" section label). Added: "Latest" section label, the sort menu's hidden "Sort by" prefix for screen readers, "Show older threads" / "Newer threads" pager links, and the empty Liked state ("No liked threads yet", "Threads you like will show up here.", "Show all threads"). Chouse, QDB and MIT Rap Club boards unchanged.
- Verification and limitations are recorded in the redesign checklist entry.

## How to continue this audit

Work through the unchecked next-phase candidates one at a time, favoring removal of redundant copy while preserving necessary warnings, provenance, recovery actions and the full visible Fastmod prompts; verify each decision in rendered phone/desktop states and affected themes under `CONTRIBUTING.md`, then close the item and commit it separately with its decision, verification and limitations recorded in this checklist. As you work, collect newly observed verbosity candidates for the following phase, keep that candidate section at the very bottom of this file, and distinguish local completion from live-instance deployment.

## Fourth audit phase — October 23, 2026

Reviewed candidates; decisions and verification are recorded above.

- [x] **Offline health checking feedback** — Review “CHECKING” alongside “Checking offline reading status…” in initial and repeat checks. Preserve pending feedback, offline readiness, storage failures and actionable recovery. Sources: `templates/pages/offline_health.php`, `public/assets/offline_health.js`.

- [x] **LLM Exchange missing content** — Review “No prompt content extracted” and “No response body was recorded” alongside raw request/response disclosures and errors. Check empty, non-text, provider-error and transport-error records; retain the distinction between extraction limits and absent provider output. Source: `templates/pages/llm_exchange.php`.

- [x] **Analysis quality fallbacks** — Review “Quality: unknown” when only good-faith likelihood is present, and other conditional unknown values. Check partially populated historical analyses alongside complete assessments; preserve meaningful quality and moderation evidence. Sources: `templates/partials/post_card.php`, `templates/partials/thread_root_card.php`.

- [x] **Offline reader image-backup notice** — Remove the user-reported unnecessary notice: “Saved snapshots preserve image references but do not include image files. Download the separate image backup from the online Backup page to preserve them.” Reported at the top of board newest/all and apparently every page on another instance. Verify the affected saved views. Source: `templates/pages/offline_reader.php`.

- [x] **Feature Flags account-key review message** — Remove the user-reported unnecessary message that intermittently appears in Feature Flags: “Review account key grants and approval-policy changes (authenticated operator session required).” Verify when it appears and the affected rendered states.

## Fifth audit phase — October 23, 2026

Reviewed candidates; decisions and verification are recorded above.

- [x] **Offline health result summary** — Review READY/NOT READY alongside “Offline reading is ready/not ready on this device.” Preserve PARTIAL distinctions, publication failures, actionable guidance and accessible result announcements. Sources: `templates/pages/offline_health.php`, `public/assets/offline_health.js`.

- [x] **Offline reader refresh success** — Review “Saved reader refreshed and rechecked” alongside the resulting health status and freshness rows. Check changed/unchanged revisions and failed refresh/retry; retain enough acknowledgment to distinguish a finished refresh from stale results. Source: `public/assets/offline_health.js`.

- [x] **LLM Exchange return-link duplication** — Review “Back to LLM Exchanges” against the existing LLM Exchanges Tools subnavigation link on detail pages. Check keyboard and phone navigation, access restrictions and long expanded raw records before removing any route back to the list. Sources: `templates/pages/llm_exchange.php`, `templates/partials/tools_nav.php`, `src/ForumRewrite/Http/LlmExchangesController.php`.

## Retraction simplification — October 25, 2026

- Replaced the obsolete completed-retraction promise with concise repository deletion/delayed-cache/history limits. Removed the legacy label-review warning from accepted retractions; independent labels remain independently owned. Existing signing, partial refresh and recovery feedback remains visible.
- Verification: real browser author/operator/account-attribution flows and partial refresh/retry; all 13 themes at 390px/1280px without overflow, Word97 phone result screenshot inspected. Long embedded source-record/signature content wraps; surviving replies remain navigable. Keyboard activation, Escape/focus restoration and touch pass. Offline update cases 16/16; API retraction scenarios 18/18. No navigation/icon changes or dependencies. Local controlled browser checks only; physical devices and production pending. See [implementation summary](retraction_simplification/retraction_simplification_step4_implementation_summary.md#stage-8---acceptance-recovery-and-closeout).

## QDB historical Add and Search copy — October 25, 2026

- Restored the exact user-supplied Add guidance above the quote form and the Search verse above the search form, preserving its three explicit lines. This restoration is explicitly requested; the general preference for removing explanatory copy does not apply to these historical lines. No navigation, icons, behavior or shared compose copy changed.
- Verification: `QdbExperienceRoutingTest` passed (3/3). Chromium against isolated Apache with real templates/assets checked both pages at 375px/1150px in QDB, Light, Word97, Chicago and Midnight (20 page/theme/size cases). Verified exact rendered copy, Search line breaks, editable quote body, visible Post action, search submission and zero-result recovery, and no horizontal overflow. Inspected QDB phone Add and desktop Search screenshots. Temporary evidence: `/tmp/qdb-haiku-tests.log`, `/tmp/qdb-haiku-visual.log`, `/tmp/qdb-copy-{add,search}-{theme}-{width}.png`.
- Limitations: signed quote submission, populated/paginated search results, server failures and expanded compose options were not retested for these static paragraphs. No new dependencies; no `todo.txt` changes. Local changes only; deployment remains outstanding.

## 2026-10-24 — Current-content repository export wording

- Replaced full-history download descriptions with “Current content; Git history excluded.” Updated the backup scope notice to list Git history among separately backed-up data. Preserved image-pair revision guidance and private-data limitations; no extra confirmation or navigation change.
- Verified initial/loaded backup pages at 390/1440 widths in Light, Dark, Word97, Chicago and Midnight, with images present/absent (20 Chromium states), real styles loaded, visible download controls and no horizontal overflow. Inspected Midnight phone/Light desktop screenshots. Actual stale-revision failure followed by Backup refresh and successful TAR.GZ/ZIP downloads passed. BackupPageTest and affected LocalAppSmokeTest checks pass. No expanded state exists in the changed copy. Full suite, physical devices and deployment unverified.
- [Implementation and archive/import evidence](repository_content_export_one_shot_summary.md). Zero dependencies. Early temporary harness checks without fingerprinted assets were discarded and rerun through FrontController.

## 2026-10-26 — ZIP image backup

- Backup now labels its image download “Images (.zip)”. Instance, admins, generated time, snapshot, recent included items and existing sections remain intact; no navigation changes or extra UI explanations.
- Passed Chromium checks at 390/1280 widths across all 14 available themes, with populated, empty and long-value fixtures; no horizontal overflow. All three Backup aliases, four browser downloads and revision-mismatch refresh/retry passed. Visually reviewed Word97 phone and Midnight desktop screenshots (`/tmp/backup-zip-word97-390.png`, `/tmp/backup-zip-midnight-1280.png`). No expanded state exists in this change. Physical devices and deployment unverified.
- [Implementation and recovery evidence](image_backup_zip/image_backup_zip_step4_implementation_summary.md). Zero dependency delta.

## Archive export contention — 2026-10-26

Change: Download failures now distinguish 503 busy/retry, 409 refresh-and-pair, and 500 operator recovery. Raw exception paths are logged privately rather than returned publicly. Existing Backup warnings and links remain.
Verification: `node tests/browser/archive_export_browser.mjs` exercises normal Backup links, cold/warm downloads, two-viewports (390/1280) busy/conflict/retry and generic failure, extraction and overflow checks. Backup links checked in light, Word97, Chicago and Midnight; plaintext error responses are theme-independent. Phone/desktop screenshots inspected locally; no navigation destinations/icons changed. PHP route/import tests cover integrity repair and retry.
Limits: No physical-device, screen-reader or qdb.us deployment/recovery claim. No expanded/empty widget state added; those states are inapplicable to this plaintext download response change. Existing page layout otherwise unchanged.
Evidence: [Implementation summary](archive_export_contention/archive_export_contention_step4_implementation_summary.md); [operator recovery](../runbooks/archive_export_recovery.md).

## High-traffic toggle — 2026-10-27

- [x] Replaced the separate High-traffic mode card and its full-width “Enable/Disable high-traffic mode” button with one flag-style row beneath the Feature Flags heading: label, existing staleness line, shared switch and on/off state. Shortened the failure text while keeping reload and `./v3 high-traffic restore` visible. No navigation destination or icon change.
- Verification: `node tests/browser/high_traffic_control.mjs` passed real signed enable/disable, failure and keyboard retry, unauthorized absence, and 13 themes at 375/1150px without clipping or overflow; toolbar counts/search unaffected. Row screenshots inspected for light, dark, Word97, Chicago and Midnight in disabled, enabled and failure states at both widths. No physical-device or deployment claim.
- Evidence: [implementation summary](high_traffic_toggle/high_traffic_toggle_step4_implementation_summary.md).
- [x] Feature Flags toolbar: removed the visible “Search flags” label and “N of N flags shown” line at the user's request. The search input keeps “Search flags” as its accessible name; the count remains a screen-reader-only live region. Toolbar, High-traffic and Fastmod browser tests passed.

## Operations page — 2026-10-27

- [x] Moved High-traffic mode from Feature Flags to a new **Tools › Operations** page (`/tools/operations/`), named for site-serving controls generally. The row reuses the flag-row/switch layout; managers can switch it, others see a disabled switch with the existing read-only hint and no error details. Launcher description: “Control how the site is served, including high-traffic mode.” Teal gear icon in Word97/Chicago/Midnight.
- Verification: high-traffic browser test passed on the new page (signing, failure/retry, 403, 13 themes at 375/1150px); launcher, subnav and row screenshots inspected in light, dark, Word97, Chicago and Midnight at both widths. No physical-device or deployment claim.
- Evidence: [implementation summary](site_operations_page/site_operations_page_step4_implementation_summary.md).

## Backup feature flags — 2026-10-27

Change: Backup removes disabled download links and hides itself from Tools when both categories are off. Bookmarks show unavailability; SQLite full/embedded viewers omit unusable controls while text backups are disabled. Codebase download links follow the same policy. Retain matching-revision/incomplete-restore warnings, including image-only mode, and hide irrelevant SQLite freshness copy. No new navigation destination or confirmation.
Verification: `node tests/browser/backup_feature_flags.mjs` exercises real signed operator toggles, HTTP denial/recovery, SQLite loading and archive-link recovery, four combinations plus restored defaults, and 240 page/theme/viewport states (Backup, Tools, SQLite Viewer, Feature Flags; light/dark/console/Word97/Chicago/Midnight; 390/1280). Checks overflow and actual Backup icon backgrounds/dimensions in both launcher/subnavigation for all three icon themes. Phone Midnight image-only and unavailable screenshots inspected. Expanded disabled query dialog also checks zero database requests, message, close and no JS errors. Existing toolbar test covers search empty/recovery, details/toggle/reset, delayed/failure/read-only/no-JS states; archive browser test covers busy/conflict/failure/retry at both widths. See cycle summary for final results.
Limits: Local Chromium/HTTP evidence; no physical devices, screen-reader, production deployment or full-suite claim. Existing theme navigation height remains unchanged. New recovery copy remains limited to material availability and matching-backup consequences.
Evidence: [Implementation summary](backup_feature_flags/backup_feature_flags_step4_implementation_summary.md); [operator instructions](../runbooks/image_backup.md#operator-download-controls).

## Canonical feature-flag ordering — 2026-10-27

Work type: Authorized one-shot application change; no Railspike cycle.
Change: Registry-owned presentation order fixes groups as Access and identity, Authored content, Forum experience, Site rendering, Backups, Fastmod, Agent replies, LLM exchanges. Stable key lists preserve relative row positions independently of registration order, labels and effective state. Media embed controls now use Site rendering; response requests use Agent replies. CONTRIBUTING.md requires new flags to append within their group, with dependent controls kept beside their parent/siblings; deliberate reordering requires an intentional UI change. Existing search/status filters only hide rows. Unexpected entries remain visible at the end rather than disappearing; completeness tests require every production flag exactly once in its assigned group.
Verification: FeatureFlagsBehaviorTest and FeatureFlagEvaluatorTest pass 22/22, including registration coverage, duplicate/group/dependency validation and production-template order from reversed input. Existing Chromium toolbar suite passes search/status/counts, empty recovery, signed-save UI success/failure/delay, toggle/reset, keyboard, read-only/no-JS and sticky-banner checks. Added real-registry render checks confirm all eight headings, stable filtered subsequences and restored order across light/dark/console/Word97/Chicago/Midnight at 375/1150px (12 states), with no horizontal overflow. Midnight phone full-page screenshot inspected; existing toggle actions remain visible beside flags. Diff check passes.
Evidence: /tmp/flag-order-php.log, /tmp/flag-order-browser.log, /tmp/feature-flags-order-{theme}-{width}.png. Rendered browser checks use production template/script and isolated states; this task does not claim a new live signature/backend acceptance run. Full suite, deployment and physical devices not checked.
Dependency delta: Zero. No navigation destination/icon, schema, canonical record format or todo.txt change. Commit authorization: User requested committing the reviewed change on feat/backup-feature-flags.

## Backup main-merge verification — 2026-10-27

Resolution: Preserve upstream instance/admin/snapshot details, recent items, image ZIP link, inline SQLite freshness and compact public-scope copy alongside the new flag-based unavailable state. Image-only mode retains the matching-content requirement. ZIP and legacy TAR remain under one image flag.
Verification: Backup/Tools/SQLite/Feature Flags signed browser matrix passes all 240 states across six themes and 390/1280 widths; actual ZIP/TAR denial, recovery and icon checks pass. Merged Midnight phone image-only screenshot inspected at /tmp/backup-flags-browser-lBKMAg/backup-01.png. Canonical-order toolbar suite passes. See backup feature-flags implementation summary for 50 passing PHP checks and evidence paths. No new layout/overflow issue observed; full suite, physical devices and deployment remain unverified.

## Invitation signing recovery — October 27, 2026

- [x] Recover session/signing-key disagreement on Invite without an Account detour. Reserve Account restore guidance for genuinely unusable/unapproved saved identities; retain keys and input.
- [x] Provide actionable signature failure text with the diagnostic status. For unknown creation outcomes, retain the pending token in this page and use Check invitation rather than issuing again; keep-page-open guidance remains visible.
- Verified 160 rendered public/members-only, five-theme, phone/desktop states covering initial, pending, successful, uncertain, invalid-signature, unapproved, missing-key and restored flows. No page overflow; main action remains available and recovery stays beneath it. Representative screenshots reviewed with expanded revocation/long values. Existing app-version notifications appeared during the fixtures; notification behavior is outside this correction.
- Actual signing, permission denial, restore/retry, lost-response inspection, recipient redemption and revocation checks passed. Full suite, production and physical-device verification are not claimed. [Implementation evidence](invite_signing_readiness/invite_signing_readiness_step4_implementation_summary.md).

## Board New Post link — 2026-10-27

- [x] Removed the board controls' New Post link; the inline composer replaces it. `/compose/thread` stays as the full-page and no-JS route, and the Tags page and offline reader controls are unchanged. The controls' right-aligned last-item rule now skips view/sort options, so Top stays with its group.
- Verification: `php tests/run.php LocalAppSmokeTest` passes except the two failures that were already present (quick-reply continuations, archive filename). `node tests/browser/board_compose_focus.mjs` passes across light, Word97, Chicago and Midnight at 390px/1280px, including no-JS controls. Nav alignment was not inspected in screenshots.

## Inline composer expand spacing — 2026-10-27

- [x] Expanding the board thread composer or inline reply no longer moves the editor down. Two causes: the logged-in identity status (empty, `hidden`, `data-kind="ok"`) was forced visible with 1rem margin, and the expanded padding top was 1rem against the collapsed 0.8rem. Hidden statuses now stay hidden; expanded top padding matches collapsed. Real identity messages still display.
- Verification: `board_compose_focus.mjs` and `reply_compose_focus.mjs` now assert equal editor-to-card-top distance collapsed/expanded, failing before the fix; both pass in light, Word97, Chicago and Midnight at 390px/1280px. The touch-phone reply's fixed panel is excluded by design. Inspected light board and Word97 reply desktop screenshots. Status display checked for empty-hidden, info and error states.

## 2026-10-27 — Public profile identity details

- Change: Replaced the misleading “Member activity” destination label with a supplementary username link; the profile now shows its own Threads and Posts. Public key material is initially collapsed, with concise Copy/unavailable/manual-copy recovery states.
- Verification: Real Chromium HTTP flows with JavaScript on/off; keyboard disclosure and navigation; exact copying and denied-clipboard fallback; independent pagination and invalid-position recovery; 13 permitted themes at 390px and 1280px, initial/expanded/loaded/empty/unavailable states and overflow. Inspected Word97, Chicago and Midnight screenshots. Shared account/access/Forte/source and messaging tests passed.
- Limits: No physical-device or production deployment verification; zenmemes.com replay remains pending. Full suite not run. No navigation destinations added or renamed, so icon mapping unchanged.
- Record: [Implementation evidence and host handoff](profile_public_details/profile_public_details_step4_implementation_summary.md).

### Accepted profile navigation refinement — 2026-10-27

- Removed the supplementary “User <username>” link and standalone “User Access” link from the standard profile. Approval now reads “Approved” or “Not approved” with “Approval details” beside it; the existing Tools route and account-keys anchor remain intact. The detail-link text stays together on narrow screens.
- Verification: Focused profile/access/messaging/core-route checks 16/16 plus private-session/recovery checks 2/2; actual HTTP Chromium flows with JavaScript on/off and 13 themes at phone/desktop widths passed, including expanded/empty/unavailable states and overflow. Reviewed updated phone screenshot. No new navigation destination or icon mapping; production and physical-device checks remain pending.

## 2026-10-27 — TUI operator workspace

Change: Removed read-only launch confirmation, repeated config/feature-flag explanations and verbose launcher labels. Home shows concise shared health/queue observations and freshness; failures, stale observations and recovery remain visible. LLM fields show sources/locks before values, use explicit presets and show actual redacted differences. Successful saves are visible in the editor without a separate routine success notice.
Verification: Focused terminal/status/config/schema/collector/health PHP checks 37/37; real whiptail WSL keyboard journeys at 80x24 and 50x18, live home/editor resizing, 40x12 recovery, unavailable health, no-match search, diagnostic return, edit/review/save/reopen/cancel and long-value scrolling review passed. PTY tests cover early output, interruption/child cleanup, failed commands and terminal restoration. Deterministic editor/writer tests cover locks, validation, conflicting/failed saves, correction, secret redaction and unchanged unrelated values. A clipped-buttons defect found during live resize was corrected with shared dialog recreation; keyboard acceptance waits for the replacement dialog.
Limits: Terminal-only change; browser phone/theme/icon checks are inapplicable because no web destination or markup changed. Actual remote SSH, physical-device terminals, full suite and deployment were not verified; SSH-style PTY environment is explicitly distinct from remote evidence.
Record: [Implementation summary](tui_operator_workspace/tui_operator_workspace_step4_implementation_summary.md).
Dependency delta: Zero.

## 2026-10-28 — Phone tab bar scroll-away (ZenMemes)

Change: No copy added, removed or moved. The ZenMemes phone tab bar hides while scrolling down and returns on scroll up, at either page end, on focus and while the account menu is open; the post-send reply box and private message composer follow it. Without JavaScript the bar stays as before.
Verification: `tab_bar_scroll` browser test (phone, desktop, reduced motion, no JavaScript); 13 permitted themes plus Auto at 390px with the bar shown and hidden, including a private message composer; no page errors. No navigation destination added or renamed, so icon mapping unchanged.
Limits: Real-iPhone feel (bounce, Safari toolbar resizing) pending with the user. Observed, not changed: the private message composer is see-through in Vapor and Arena, with or without the bar.
Record: [Implementation summary](ui_tab_bar_scroll_away/ui_tab_bar_scroll_away_step4_implementation_summary.md).

## 2026-10-28 — Account page states (all sites)

Change: "Account Key" became "Account", built around the name as the user and this browser's key. Removed: "Not set up yet", "Signed in as guest", "Fingerprint: No key yet", "Set up this browser", "Choose username" and its prompt, "Start over with a new key" / "Re-setup / change name", "Clear identity", "Clear Saved Keypair", the Backup/Restore tabs and the two per-format download buttons. Added: "You're posting as guest" / "Pick a name if you like. No email or password." with Name (optional) and Continue; "This browser's key" with Waiting for approval or Approved; "You can post now. Posts from this key show as pending until a member approves it."; "Approved members already use {name}. Posts from this key join {name} once a member approves it."; "All of {name}'s posts"; rows Name (Change), Fingerprint (Copy), "Save a copy of this key", "Use a key from another device", "Advanced  Keys, linking, storage", "Remove this key"; Name editor "Posts from this key move to the new name."; "Saved {Mon D}" on the Save row once a copy exists (a separate save reminder was removed at review as a duplicate of the row); save sheet (passphrase strength Too short/Weak/Fair/Good/Strong, Format Text file / Starfield image, "Download copy", "Close"); use sheet ("Choose a saved copy of a key and enter its passphrase.", "Use this key"); remove dialog ("Remove this key from this browser?", consequence per approval and saved copy, "Save a copy first", Remove, Cancel); inline "Couldn't publish your key." with Retry; Undo beside the removal message; "Type a name first."
Verification: `account_states`, `key_backup_ui` (three configurations), invite, approval, self-approval and access browser tests; every permitted theme on ZenMemes (14), Chouse, MIT Rap Club and QDB (15 each) at 390px (approved page, save sheet, remove dialog) and 1280px (approved), plus guest and waiting in each site's default theme, with automatic overflow, transparent-dialog and page-error checks; contact sheets reviewed. Fixes from review: solid sheet background (Arena), theme buttons in the remove dialog (Arena, Word97). No navigation destination added or renamed, so icon mapping unchanged.
Limits: The dialog sits at the top in some themes and as a bottom sheet in others, following each theme's dialog styling. The Starfield sheet note says to keep the original file, matching current decoding; the user expects Starfield to survive screenshots and quality loss, which the format does not do yet (follow-up). Real phones and production not verified.
Record: [Implementation summary](ui_account_states/ui_account_states_step4_implementation_summary.md).


## 2026-10-28 — First post without dialogs (all sites)

Change: a new visitor posts, replies or likes without browser dialogs. Removed: the name prompts "What should we call you?", "Choose a username for this browser keypair:" and "Choose your username:"; the confirm "Continue with the default username 'guest'?"; the composer statuses "You may be asked to choose a username." and "Publish your browser identity before signed actions."; the Account setting "Publish guest key immediately" with "Otherwise, this browser publishes its public key at your first signed action."; the action statuses "Generating browser keypair..." and "Publishing your public key in the background..." (Account's own members-only setup keeps its wording). Added: "Post as {name} · Change" in every signed composer, with an inline name field, Done, and "Couldn't save your name. Check your connection and try again." / "Names can't be changed on this site."; "Creating your account…" during a first post, reply or reaction; "Couldn't create your account." with Retry beside the composer, the reply card or the Like. Account's guest card heading is now "You're posting as {name}".
Verification: `first_post_identity`, `compose_identity_row`, `account_states`, `reply_viewport`, `lobby_local_key` and related browser tests. Every permitted theme plus Auto on ZenMemes (15), Chouse, MIT Rap Club and QDB (16 each), 59 combinations: at 1280px the row; at 390px the row, the open editor, and the creation failure with Retry. Automatic overflow, row-text and page-error checks found nothing; contact sheets reviewed. In themes that style every button (Chicago, Word 97, Sticker, Whitehot, Midnight), Change and Retry take the theme's button look, as Account's Change does. No navigation destination added or renamed, so icon mapping unchanged.
Limits: in the phone keyboard panel the row is one text line, and with a landscape keyboard (under 320px visible) it is hidden. Forte's toolbar name for a key kept in the browser is set by an inline script before paint. Real phones and production not verified; the real-iPhone check on ZenMemes is pending with the user.
Record: [Implementation summary](ui_first_post_identity/ui_first_post_identity_step4_implementation_summary.md).
Revision (same day): a registered key named `guest` now gets Account's member card, so Name, Save a copy and "Remove this key" are visible; cycle 4 had put it on the guest card. The guest card ("You're posting as {name}") is now only for no key, or a key not yet registered.

## 2026-10-28 — Composers (cycle 6, all sites)

Change: one shared composer (`partials/composer.php`). Removed: "New thread", "Create thread", "Create reply", "Create thread anonymously", "Post anonymous reply", "Clear fields", "Save thread to Outbox" / "Save reply to Outbox", the "Subject & tags" disclosure, the "Body" label on New post, the "Event date / Event time / Event location / Event link" labels, the reply page's "Replying to" card with "Post {post-id}", "Parent post {id} could not be found for this thread.", the tab titles "Compose Thread" / "Compose Reply", and Forte's panel heading "Compose Reply". Added: "New post", a Title line "Title — or we’ll use your first line", a "# {tags}" tool, "Event" with Date / Time / Place / Link, "Post", "Post reply", the ··· menu "Post anonymously" / "Reply anonymously", "Save to Outbox", "Discard draft", "Reply to {name}" with "{author} · {date} · in {thread title}", "Show more", "That post was removed or isn’t in this thread. Reply to the thread instead.", and the tab titles "New Post" / "Reply".
Verification: new `composers` browser test. A titled post with tags, and an untitled post whose first line becomes the title. The ··· menu wording. The reply page context and a reply. A missing parent. Both pages posting without JavaScript. Also `compose_disclosure`, `compose_layout_stability` (now passing), `image_content_browser`, `reply_viewport`, `compose_identity_row`, the board and reply focus tests, `reply_actions_layout`, `reply_viewport_flow`, `inline_reply_link`, `forte_activity_parity`, `first_post_identity` and `signed_reactions`. Every permitted theme plus Auto on ZenMemes (15), Chouse, MIT Rap Club and QDB (16 each), at 390px and 1280px: New post with Title and tags open, and the reply page. Automatic checks found no overflow, Post always visible and no page errors; contact sheets reviewed. One fix from review: the reply page's heading and quote went back inside a card, because on the bare page background they read poorly in some themes (Arena). No navigation destination changed, so icon mapping unchanged.
Limits: see the cycle 6 scope notes in `ui_redesign/implementation_checklist.md` (image stays in the menu; deferred phone header bar, event card, tag chips, offline Save mode, Keep draft/Discard). Pages that sign in on load can still reload while someone types; that is a separate handoff in `backlog/unexpected_page_reload_handoff.md`.

## 2026-10-28 — Users and person pages (cycle 7, all sites)

Change: Removed: "User {name}" heading and tab title, "Combined threads:" / "Combined posts:", "Approved by: …" on the person page, the person page's "User Access" link for non-operators, the embedded send-only message form on the person page, "No approved profiles currently use this username.", "{n} threads, {m} posts" cards, "No visible users yet.", "Users Awaiting Approval" (on Users; User Access keeps it), "Back to approved users", "No users are awaiting approval.". Added: "Members" / "Waiting (N)" tabs (approved members only), "Search {n} members", "Activity" / "Name" sort, "No members match.", "Agent" chip, "N threads · M posts", "Approved" chip, "Message", "Edit in Account", "Threads" / "Replies" tabs, "No threads." / "No replies.", "Identities" with "Approved by {name}", "Manage access" (operators), "No approved member uses this name.", "No one is waiting." with "New members appear here until someone approves them.", "No members yet."
Verification: new `users_profile` browser test covers search, sort, own page (Edit in Account, identities, banner slot), Replies tab, approve from Waiting in place with the count updating, a new member's Message opening the conversation, Waiting returning 403 for visitors, and no-JavaScript controls. `account_key_approval` was updated: `/users/pending` now renders, and Manage access leads to the key history. It still fails later at the approval-cancel step, as on `main`. Every permitted theme plus Auto on ZenMemes (15), Chouse, MIT Rap Club and QDB (16 each), 390px and 1280px, Users and a person page: automatic overflow, visible-control and page-error checks found nothing; contact sheets reviewed. No navigation destination added or renamed, so icon mapping unchanged.
Revision (same day, after review): rebuilt on the existing board filter, Account card and grouped rows, and thread rows, because the first version's one-off styles looked inconsistent; wording unchanged. See `ui_redesign/ui_profile_users_debug_log.md`.
Limits: the person page is rendered for the viewer like before (Message, Edit in Account and Manage access are decided on the server, as the old message form was); a static copy of the page shows none of them. Deferred items are in the cycle 7 notes in `ui_redesign/implementation_checklist.md`.

## 2026-10-28 — Short key form

Change: Account's Fingerprint row (cycle 4) and the person page's Identities (cycle 7) had introduced a grouped form "4886 B67C … 1AA3". Both now use the interface's standard short form from `$shortenProfileSlug`, "openpgp-4886b67c7...", in plain text like everywhere else (pending approvals, User Access, Forte). The full slug stays in the tooltip, and Copy still copies the full `openpgp-…` slug.
Verification: `account_states` (now asserts `openpgp-` plus 9 hex digits and "..."), `users_profile`, `AccountKeyPageHooksTest` and `LocalAppSmokeTest` (the known unrelated failure aside) pass; phone screenshots of both pages reviewed.


## Background sign-in — 2026-10-29 UTC

- [x] Public background restoration completes quietly, without routine success text or document navigation. Explicit failures retain actionable feedback; text, selections, focus, scroll, menus, name editors and pending submissions survive completion. Account's testing-only automatic reload is removed; its approval button remains available on the next intentional visit.
- [x] Chromium: 80 delayed-auth cases across Light, Word97, Chicago and Midnight; 72 further name/Account cases across Dark, Console, LCD, Vapor, Forge, Sticker, Arena, Thermal and Whitehot; all at 390/1280 widths and approved/unapproved states. Firefox/WebKit each passed 20 Light-theme cases; strengthened open-menu/primary-action stability checks passed four cases per engine. Overflow assertions passed; representative Light, Word97, Chicago, Midnight, LCD and Arena screenshots inspected. Existing Account, compose, first-post and invitation flows passed.
- Limits: Phone viewports are emulation, not physical devices. Site-specific Chouse/QDB/MIT Rap Club themes are not permitted on this ZenMemes fixture and are not claimed verified. No navigation destinations/icons changed. Production/deployment and version-check reload work remain pending. See [full evidence and baseline failure](background_sign_in/background_sign_in_step4_implementation_summary.md#closeout).

## 2026-10-28 — Phone tab bar steps aside while typing

Change: no wording change. Reported on iPhone: with the keyboard up, the "Post as" row plus the bottom tab bar covered a composer's Post button. On phones, `tab_bar_scroll.js` now hides the tab bar while a text field outside it has focus (text inputs, textareas, selects, editable text; not buttons or checkboxes), and brings it back when focus leaves. Focusing the bar itself still shows it.
Verification: `tab_bar_scroll` (new typing checks: hidden while typing even at the top of the page, back after focus moves to a button) and `composers` (new: on a 390px thread page, typing a reply hides the bar and Post is not covered) pass. So do `reply_viewport`, `reply_viewport_flow`, `board_compose_focus`, `compose_identity_row` and `nav_active_theme_styles`. `reply_compose_focus` fails ("empty focus exit restores the compact editor"), but it fails the same way on `origin/main` before this change and passes on `206143aea`, so it comes from the merged background sign-in work and is flagged for that thread.
Limits: browser emulation cannot raise the iPhone keyboard; the real-iPhone check is pending with the user.

## 2026-10-28 — Composer "Post as" row removed; ··· beside Post

Change: at the user's request ("takes up way too much space"), the "Post as {name} · Change" row and its inline name editor are gone from every composer. Removed: "Post as {name}", "Change", "Done", "Couldn't save your name. Check your connection and try again.", "Names can't be changed on this site." (composer only). Names are set and changed on Account. The board's quick compose now keeps the ··· menu to the right of Post on phones, as the other composers already did.
Verification: `composers` (new: ··· beside Post at 390px on board quick compose, New post and thread reply), `first_post_identity`, `reply_viewport`, `reply_viewport_flow`, `board_compose_focus`, `image_content_browser`, `background_sign_in` (its composer-name mode dropped) and `tab_bar_scroll` pass, as do `BrowserSigningNormalizationTest` and `LocalAppSmokeTest` (the known unrelated failure aside). `compose_layout_stability` fails with "Draft remains intact" shown twice, the same way on `main`.
Limits: the composer no longer shows who you post as; the first post still registers under the Account name or `guest`.

## 2026-10-29 — No empty image area in composers

Change: no wording change. On sites with image attachments (live ZenMemes; off locally, so the local copy looked fine), an approved member's composer showed an empty image area between the text and Post, a moment after it expanded, once the browser confirmed they may attach images. The empty fieldset still added its margins and the form gap (reported from Firefox's phone simulation on zenmemes.com). `image_upload.js` now shows that area only when it has something in it (an attachment preview or a message). Eligibility still controls the ··· menu's Attach image entry and the file input.
Verification: `image_content_browser` passes (new: eligible with nothing attached shows no image area; its eligibility waits now use the Attach image entry), as do `compose_layout_stability`, `image_compose_transport.cjs`, `composers`, `reply_viewport`, `board_compose_focus`, `reply_compose_focus` and `LocalAppSmokeTest` (the known unrelated failure aside).

## 2026-11-04 — No reserved image space on the compose pages

Change: no wording change. Reported again on `/compose/thread` and `/compose/reply`: a wide gap between the text and Post. The 2026-10-29 fix hid the empty image area, but a `.compose-page` rule still kept its hidden footprint at 640px and wider. That rule predates Attach image moving into the ··· menu. Removed it; Post now moves only when an image is actually attached.
Reuse: `public/assets/compose.css` and the existing `compose_layout_stability` fit pass, extended rather than adding a test.
Verification: `compose_layout_stability --phone-fit-only` passes (13 themes at 375x667, 375x300 and 1280x1000, both pages; Midnight at 1280x1000 is 31px body to Post, against about 64px in the report). The new check fails on the old CSS. Midnight screenshot reviewed. `composers`, `image_content_browser` and the smoke set pass.
Limits: the rest of `compose_layout_stability` times out at its first `networkidle` wait, the same on unchanged main, so its before/after geometry pass did not run. Live ZenMemes and physical devices not checked; the full suite was not run.

## 2026-10-29 — Phone reply box docks only with an on-screen keyboard

Change: no wording change. Reported from Firefox's phone simulation: the reply box filled the whole screen and the page could not be scrolled. `reply_viewport.js` docked the reply box into a fixed panel the height of the visible area whenever someone typed on a touch-sized screen; with no on-screen keyboard (desktop phone emulation, a hardware keyboard, a tablet) that panel covered the page. It now docks only while an on-screen keyboard has shrunk the visible area below 75% of the tallest seen at that width (or the window height, if larger). Otherwise the reply stays in the page. Phones behave as before.
Verification: `reply_viewport` (new: with the visible area equal to the window, the reply is not docked and focus stays; docking returns once the keyboard shrinks the area; four themes, rotation, zoom), `reply_viewport_flow`, `reply_compose_focus`, `composers`, `first_post_identity`, `background_sign_in`, `inline_reply_link` and `reply_actions_layout` pass. In Chromium phone emulation on the local 50-reply thread, typing leaves the reply in the page at its normal height and the page scrolls (3839px → 2339px).
Limits: real iPhone and Android keyboards still need a check; the 75% threshold assumes a keyboard takes at least a quarter of the screen.


## 2026-10-29 — Score-derived Fastmod tagging

Removed the misleading “Disabling preserves existing tags” sentence from the shared tagging flag; disabling now hides derived labels while preserving human labels. No new controls or navigation. Signed Fastmod browser verification covers enabled/disabled, failed-save recovery and loaded/empty tag discovery at 390/1280 across light, dark, console, Word97, Chicago and Midnight with no horizontal overflow. Inspected phone Midnight flag and desktop Word97 tag screenshots. No-JavaScript tag/Forte reads verify labels/discovery in server-rendered output without post-paint injection; no viewer-specific rendering added. See [implementation evidence](./fastmod_virtual_tags/fastmod_virtual_tags_step4_implementation_summary.md#stage-8--normal-flow-acceptance-and-closeout). Production verification not performed.

*— Codex · 2026-10-29 UTC*

## 2026-10-29 — Tags page uses the board toolbar

Change: /tags/ replaces its old controls card (Tags · All · Liked · Newest · Oldest · Top · New Post) with the board's toolbar: All / Liked, the Newest ▾ sort menu, and Tags at the right, marked current. Removed: the page's own "New Post" link (the header's New post button remains, as on the board). Reuse: the toolbar markup moved from `pages/board_list.php` into `partials/board_toolbar.php`, now used by both pages; its styles were already global in `site.css` (`.board-toolbar`, `.board-filter`, `.board-sort`, `.board-tags-link`). On /tags/ no filter or sort option is current.
Verification: `LocalAppSmokeTest` (Tags current, no "All" current, no "New Post" link; one long-standing unrelated failure, `testRepositoryArchiveDownloadFilenamesIncludeReadableTimestamp`), `QuoteCardDisplayNumberTest`, and the new `tags_toolbar` browser test: all 14 ZenMemes themes at 390px and 1280px, toolbar geometry matches the board, sort menu opens and leads to the board, no overflow or page errors. Contact sheets reviewed.
Offline reader: `appendBoardControls` in `offline_reader.js` now builds the same toolbar for the saved board and Tags views (disabled "New Post" removed; choosing a sort closes the menu). Verified by `OfflineSnapshotPresentationTest` and the new `offline_board_toolbar.cjs` browser test (real snapshot; board and Tags; Default/Word97/Chicago/Midnight at 390px and 1280px; current states, sort change in place, layout, no overflow or page errors; contact sheets reviewed). That test's page stands in for the app header with top padding.
Limits: in Auto with a dark preference, the current Tags link shows as an empty box; the header's current Board link does the same, so this is an existing Auto active-link issue, tracked in `todo.txt`. `/tags/{tag}` keeps its `#tag` heading card and thread cards by request.

### Railspike feature gating — 2026-10-29

- [x] Replaced late-arriving exposed workflow panels with a static collapsed **Development** control on eligible thread/post views. Local operator-key hints decide visibility before paint; API authorization remains authoritative.
- [x] Kept disabled/authentication and transient-failure recovery visible inside the workflow, and preserved typed drafts across polling, revisions and reloads. Older drafts are copyable under **Saved draft**.
- [x] Controlled-clock browser tests cover retained drafts, revision changes, terminal refusal, bounded retries and recovery. Signed workflow and shared Feature Flags toggle regressions pass; final theme/network evidence is recorded in the [implementation summary](./railspike_feature_gating/railspike_feature_gating_step4_implementation_summary.md).
- Limitations: session drafts are tab-local; physical devices and production deployment/replay remain pending. No new navigation destinations or icon mappings.

## 2026-10-29 — Member-only links final from first paint

Change: no wording change. Messages, Invite and the Users page's Members / Waiting (N) tabs were rendered by the server only for approved viewers, so they vanished on cached high-traffic and shared pages and came back on live ones; in the app shell that moved a whole phone tab. They are now in every viewer's HTML, hidden by an inline critical rule, and the head script shows them before paint when the browser remembers that its current identity is approved. Sign-in, sign-out and revocation update them in place; nothing else changes after paint. Messaging scripts load only for remembered members. Removed nothing visible; no new copy.
Verification: `viewer_nav_prepaint.mjs` (visibility recorded from parse, positions on every painted frame once styles load): ZenMemes, five themes (light, dark, Word97, Chicago, Midnight), 390/1280px, Board, thread, About, Users, Tools, anonymous and member; chouse forum header, qdb (no Invite) and messaging disabled at light/Midnight; keyboard order and the open account menu; in-place sign-in, sign-out and revocation; no-JS hidden. `viewer_nav_high_traffic.mjs`: high-traffic mode on and off, cached pages identical for member and anonymous, links final from first paint, unread ready on cached pages. Phone tab bar shares its width evenly with no empty slot; Messages icon present in Word97/Chicago/Midnight; no overflow. Screenshots inspected: Midnight and Word97 phone, Chicago desktop, Midnight phone Users.
Limits: browsers that last signed in before this change show the links after one background check per session (an in-place change). A revoked member with a live session keeps seeing the links until the next sign-in; the routes still refuse them. No physical-device or deployment check. Found but not fixed: in Word97 the whole app-shell header can shift right after first paint for every visitor while styles are still loading.
Evidence: [implementation summary](viewer_nav_prepaint/viewer_nav_prepaint_step4_implementation_summary.md).

## 2026-10-29 — Messages redesign (cycle 8, `ui_messages`)

Change: the conversation list and conversation read like a messaging app, failures are recovered on the item that failed, and visitors who aren't approved members are told their next step. Plans and per-stage records: [ui_messages](ui_messages/ui_messages_step4_implementation_summary.md). Removed: "Conversation with {name}", "Back to Messages" (now the back chevron's accessible name), "Send private message", "Encrypted to all approved keys." and its title "Encrypted to every approved key associated with this username.", the ✓ "Signature verified" on every message and row, per-message timestamps (day separators instead; full time stays as the title), "Encrypting and sending private message...", "Private message sent.", "Checking previous delivery...", "Delivery is unconfirmed. Check previous send before sending again.", "A previous send is unconfirmed. Check it before sending again.", the "Check previous send" button, "Decrypting and verifying message..." and "Decrypting preview…" (placeholders instead, the word kept for screen readers), "Message unavailable · Details", "Retry reading message" and "Retry preview" as visible text (now "Retry"), raw reader errors on messages and rows (moved under Details or the row's title), "N messages unavailable", "All history loaded.", "N older messages loaded.", "N conversations loaded.", "All conversations loaded." (announced, not shown), the list's raw load errors, "Retry loading", "Reload Messages" and "Retry unread status" as visible text, "Seen status could not be confirmed. Retry to check it; your messages and draft are unchanged.", "…Reopen for a fresh read position. Copy your draft first as a precaution.", "No private messages with this user yet.", "Authentication Required" / "Authenticate an approved browser identity to view private messages.", and "Messages Unavailable" / "Conversation Unavailable" for unapproved keys. Added: the name as the conversation title, "Only you and {name} can read these, on your approved devices.", "Today" / "Yesterday" / short-date separators, an arrow Send button (accessible name "Send"; "Send" on the profile page), "Not sent · Retry", "Not confirmed · Check", "Checking…", "Couldn’t verify this message", "Couldn’t decrypt this message", "Couldn’t load this message", "Details", "Couldn’t decrypt N messages · {sender} · {times}", a ··· menu with "Restart history", "Couldn’t mark this conversation as seen." (and "…Copy your draft, then reopen it."), "No messages with {name} yet.", "Couldn’t decrypt preview", "Couldn’t verify preview", "Couldn’t load preview", an unread dot, "Couldn’t check for new messages. Retry", "Couldn’t load messages. Retry", "Messages are for approved members", "Set up an account with a name. Messages open once a member approves you." with Set up account, "You’re waiting for approval as {name}. Messages unlock once someone approves you.", and "Couldn’t sign you in. Retry".
Verification: `private_message_list_browser.mjs` (with all its modules), new `private_message_redesign.mjs` on ZenMemes, Chouse, QDB and MIT Rap Club in every permitted theme at 390px and 1280px (conversation, sending, Not sent, empty conversation, list, failed list load, access page; access states from cold loads; no overflow, no page errors), `account_states`, `background_sign_in`, the private-message, account and private-site PHP tests, and the full suite once (see the Step 4 summary). Contact sheets reviewed.
Limits: real phones, members-only sites beyond the guest redirect to the lobby, and deployment are unchecked. Two panes, a new-message picker and scroll loading are the follow-up `ui_messages_panes`. No navigation destination changed, so icon mapping is unchanged.

## 2026-10-29 — Account Continue registers the key

Change: Continue on Account's guest card registers the new key on every site, not only members-only sites, and the page switches to the signed-in card (Waiting for approval or Approved). Before, on public sites the key stayed in the browser, the guest card came back under the new name, and Messages' "Set up account" led back to it. Enter in the Name field presses Continue. Removed: Advanced's "Load Saved Public Key" button and its status "Loaded your saved public key into the advanced form." (the key viewers above it already show and copy the key). Reuse: Continue now always uses `publishNewKey` in `browser_signing.js`, the members-only path, with its existing "Couldn't publish your key." and Retry; no new markup or copy.
Verification: `account_states` (replays the report: fresh visitor types a name and presses Continue → Waiting for approval card, no guest card, Remove visible, same state from first paint after reload, Messages shows "You’re waiting for approval as mouse." without Set up account; a refused registration shows the error with Retry and Retry signs in; a local unregistered key is replaced and registered), `compose_layout_stability` (its explicit Account outcome now uses Copy Public Key), `lobby_local_key`, `private_message_redesign`, `BrowserSigningNormalizationTest` (public-site Continue now registers), `AccountKeyPageHooksTest`, and the full PHP suite.
Limits: `account_key_approval.mjs` times out waiting for "cancelled" signed-approval feedback; it fails the same way on the unchanged `feat/ui-messages`, so it is pre-existing. Built on `feat/ui-messages` because the Messages access page is there.

## 2026-10-29 — Testing Approve works after Remove and Continue

Change: no copy change. Account's testing-only "Approve current account" could answer "Testing approval is unavailable. Refresh Account and try again." after Remove this key and Continue: the button stayed on the page while the session was signed out, Continue didn't sign the new key in on public sites, and a single refresh didn't bring a working button back. Now Continue signs the session in with the new key on every site (`PrivateSiteAuth.authenticateInPlace`, newly exported, so the page doesn't navigate); Remove forgets the page's signed-in identity; the button is rendered whenever testing approval is on and shown only while this browser's key waits (`data-account-when="waiting"`), so it appears on a first visit and after Continue without a refresh; its token is a double-submit cookie (`testing_self_approval`, HttpOnly, SameSite Strict) instead of session data; and a refused Approve signs in again with the current key and retries once. The endpoint's checks are unchanged (marker, local peer and host, signed-in key, token, Origin, no extra fields).
Verification: `testing_self_approval` (now passes from a first visit; adds Remove → Continue → Approve without a refresh, reusing Continue's sign-in, and Approve after the session is signed out behind the page), `account_states`, `background_sign_in`, `lobby_local_key`, `compose_layout_stability`, `private_message_redesign`, `TestingSelfApprovalTest`, `AccountKeyPageHooksTest`, `BrowserSigningNormalizationTest`, `LocalAppSmokeTest` (one long-standing unrelated failure).
Limits and follow-up: signing in regenerates the session ID and deletes the old session (`AuthApiController`, `session_regenerate_id(true)`). A request already in flight with the old ID (seen with Remove right after a background sign-in) gets a new empty session under strict mode, and its cookie replaces the signed-in one, so the browser is quietly signed out. Approve now recovers from this, but other signed-in actions may not; fixing the rotation itself is not done here. Update 2026-10-30: fixed by forwarding the old ID for 30 seconds; see the [session rotation decision](session_rotation_race_decision.md).

## Invite creation success feedback — October 30, 2026

- [x] Removed the routine “Invitation created.” notice when the generated link and QR code appear. Empty feedback is cleared and hidden, including after Check invitation recovers a lost response. Pending, failure, QR fallback, copy and revocation feedback remain, as do sharing/account-access warnings and expiry.
- Verification: `InvitationIssuanceTest` passed (10/10), including QR fallback and uncertain-creation recovery assertions in `invitation_issuance.cjs`. `invite_signing_readiness.mjs` passed on public and members-only sites: real creation/redemption/revocation, delayed authentication, lost-response recovery without reissuance, rejected signatures, QR failure followed by successful retry, and missing/unapproved-key recovery. Rendered initial, pending, success, uncertain, recovered, failure and restored states at 320/1280px in Light, Dark, LCD, Word97, Chicago and Midnight; no horizontal overflow and the Generate action remained visible. Updated the existing visual harness to open the account menu before choosing a theme.
- Evidence: screenshots in `/tmp/invite-copy-review`; inspected Chicago phone success, Midnight desktop success, Midnight phone QR fallback and Light phone members-only success. Diff check passed. Limits: physical devices, other browser engines, screen-reader announcements and deployment were not checked. No navigation, dependencies or `todo.txt` changes.

## Invite default expiry — October 30, 2026

- Reuse: extended the existing `setFeedback` helper and issuance request in `public/assets/invite_issuance.js`, preserving the signed `expires_at` contract; updated the existing result paragraph in `templates/pages/invites.php`. No new component or API field.
- [x] Changed new browser-issued invitations from seven days to 30 days and updated the result label to “Expires 30 days after creation.” No expiry selector. Existing signed expiry timestamps and API custom-expiry support remain unchanged.
- Verification: `InvitationIssuanceTest` passed 10/10, including the 30-day request assertion. A real signed-issuance browser probe (`/tmp/invite-expiry-review.mjs`) verified the prepared canonical expiry and rendered result at 320/1280px in Light, Word97, Chicago and Midnight on public and members-only sites, with no horizontal overflow. Inspected Chicago phone and Midnight desktop screenshots (`/tmp/invite-expiry-*.png`). `invite_zero_click.mjs` passed the complete public/members-only entry, redemption, naming/rebuild, expiry/revocation and recovery flows; the deliberately short-lived expiry fixture is checked against its own lifetime. Template syntax and diff checks passed.
- Limits: physical devices, other engines and deployment unchecked. Multi-redemption remains proposed in [the Step 1 assessment](multi_redemption_invites/multi_redemption_invites_step1_solution_assessment.md); no change to single-use behavior.

Publication verification: 2026-10-30 UTC — user authorized commit and push. Integrated current `origin/main` at `ade35a65`, preserving both study-ledger append blocks. On the combined tree, `InvitationIssuanceTest` passed 10/10 and `invite_zero_click.mjs` passed public/members-only creation, redemption and recovery. Earlier theme evidence remains scoped to the pre-integration tree; no new visual run or deployment claim. Multi-redemption remains a Step 1 proposal.

## 2026-10-30 — Recent conversation

Change: Recent reuses the board's thread rows: thread title linking to the thread anchored at the reply (own page only when the thread is unavailable), one-line excerpt, compact "guest · Oct 30 · Reply" meta; shared Previous/Next controls and the board's empty block. Removed the page heading, the long byline, the separate thread link and the page's own stylesheet. Essential empty/invalid-position recovery retained; no technical event details or feed explanation.
Verification: 13 themes at 390/1280px, six themes visually reviewed at both widths plus invalid-position recovery, long-content overflow, keyboard/no-JavaScript paging, anchored reply, thread open/Back/reload and offline reconnect passed. PHP checks cover empty, invalid, unavailable context and escaping. [Evidence and limits](recent_activity/recent_activity_step4_implementation_summary.md#design-revision--2026-10-30-direct-work). Physical phone and production acceptance pending; screenshots outside repository.

## Tag link follow-up — November 4, 2026

- Added the operator-facing “Hashtag links in posts” flag, scoped to body hashtags, and always linked existing post metadata labels without adding explanatory post copy. Existing label text and comma separators remain.
- Verified on/off behavior in Chromium with JS on/off, light/dark/Word97/Chicago/Midnight and 390px/1280px layouts, including labels moved to a continuation footer and actual tag-page navigation. No horizontal overflow. Phone/desktop screenshots inspected. Smoke and affected tests: 497 passed; extra checks: 10 passed. Full suite not run; deployment, production acceptance and physical-device checks pending.
- Clarification verified: Header/footer labels always link; the flag gates body hashtags only. Updated smoke plus affected tests passed 455/455, and browser on/off checks passed the same five themes, phone/desktop and JS states, including footer navigation while disabled. Full suite not run; still local and undeployed.
- Implementation record: [inline hashtag links](inline_hashtag_links.txt). No new cleanup candidates.

## Next phase — new candidates

Current queue, expanded October 30, 2026. These observations need rendered review before deciding what to remove. Keep this section at the end of the file. A decision to retain useful copy can close a review; source matches alone cannot.

- [ ] **SQLite Viewer loading feedback** — Review “Loading...” on the disabled Load Database button alongside “Loading the published read-model database...” in the live status. Check initial load and refresh, standalone and embedded views; retain an accessible pending signal, source freshness and actionable failures. Sources: `public/assets/sqlite_viewer.js`, `templates/pages/sqlite_viewer.php`.

- [ ] **System State repository head duplication** — Review “Short head” alongside the full Repository head and the abbreviated hash in Latest commit. Check long hashes, missing Git/history and stale read-model comparisons; preserve useful provenance and mismatch diagnosis. Source: `templates/pages/codebase_state.php`.

Source recheck: both loading messages remain in `public/assets/sqlite_viewer.js`;
`templates/pages/codebase_state.php` still lists Repository head, Short head and
Latest commit. Their presence confirms candidates, not redundancy. Start with
SQLite Viewer, checking standalone and embedded loading/failure/retry states.

- [ ] **Account rename success feedback** — Review “Username saved. Your key and approval are unchanged.” after `saveProfileName` closes the editor and calls `renderSavedState`. Check whether the updated Name and approval state already convey the result, including normalization, pending/approved identities and failure/retry. Retain any information necessary to distinguish a name change from a key or membership change; do not assume those states are interchangeable. Sources: `public/assets/browser_signing.js` (`saveProfileName`), `templates/pages/account_key.php`.

- [ ] **Key restore success feedback** — Review “Backup restored. Your public key is linked and this browser is ready.” against the identity state actually displayed after `identity.restore`. Check both text and PNG backups, existing and fresh browser identities, and the expanded backup panel at phone/desktop sizes. Establish whether completion is otherwise visible before removing feedback; preserve passphrase/file errors, access-loss warnings and any distinct registration or approval state. Sources: `public/assets/key_backup_ui.js` (restore handler), `templates/pages/account_key.php`.

Scan evidence: inspected current templates and browser status writers on commit
`2e17c971`, then cross-checked the completed audit records. The three scan findings (invite creation now closed above)
are narrower follow-ups to previously reviewed pages, not a reopening of those
whole reviews. Excluded the Docs landing source-path explanation and guide
summaries because their restoration was explicitly approved; excluded QDB's
search instructions because they were deliberately added and rendered-verified.
Also retained copy/revocation confirmations and backup download feedback as
potentially necessary signals for effects outside the visible page. The scan itself was documentation
only; subsequent implementation and verification are recorded separately above.

## Inline invitation username — 2026-11-01

- [x] Replace the untargeted invitation's missing naming step with Username above Redeem; remove the redundant destination explanation and routine “Choose Redeem” notice. Preserve validation/storage/access errors and retry links. Existing Account editor supports initial guest naming with later renaming off.
- [x] Verify public/private fresh and automatic guest flows, same-key lost-response retries, field retention, Account cancellation/recovery, and named/targeted compatibility. Rendered checks cover 16 permitted themes at phone/desktop widths, first-frame controls, long values, errors, expanded editor and overflow. Existing name normalization retained; no silent guest fallback.
- [x] Keep authenticated state and naming hints in the client; streamed Account markup now determines guest control/state before child markup. No new server personalization.
- [ ] Actual user-site replay remains unverified; no instance/browser was supplied. Local results are not a deployment claim. See [implementation evidence](restore_invitation_prompt/restore_invitation_prompt_step4_implementation_summary.md#stage-5---release-proof).

## System State codebase Git information — 2026-10-31

- [x] Added a separate Codebase facts table with application commit, branch, latest commit date/subject and clean/modified working-tree status. App version now uses the application checkout rather than the content repository. No remote URLs or changed file paths are exposed.
- [x] Source-only deployments and failed Git commands show unavailable; detached HEAD is identified. Linked-worktree .git files are accepted. Existing content-repository and read-model details remain separate.
- [x] Core-route rendered HTML smoke check passed; PHP syntax and diff whitespace checks passed. Reused the existing wrapping facts table. Dependency delta: zero.
- [ ] Browser verification remains outstanding for phone/desktop, affected themes, long commit subjects, source-only deployments and detached HEAD; the HTML smoke check does not establish visual layout.

## Compose keyboard fit — 2026-11-02

- [x] Full composer order is now body, Post row, Title, tags and event; no copy added, removed or reworded. The Title placeholder and all button labels are unchanged.
- [x] Phone body height and the dropped picker reservation are layout only; verified in 13 themes at 375 by 667 and 375 by 300 in Chromium (`compose_layout_stability.mjs --phone-fit-only`).
- [ ] Maintainer's iPhone SE check in Firefox and Safari with the keyboard open is pending.
## Username changes flag warning — 2026-11-01

- [x] Replaced the flag's ordinary description with a visible warning to keep username changes disabled on public instances: renamed keys retain approval and can appear under another account's name. Retained the consequences of disabling: stops new renames, hides rename activity, leaves saved names/approvals intact. Reuses the existing always-visible description beside the toggle; no new controls or post-paint text.
- [x] PHP syntax and 23 existing FeatureFlagEvaluator/FeatureFlagsBehavior tests passed. Rendered the production template using its canonical-registry browser fixture at 375/1280 widths with light/dark/console/Word97/Chicago/Midnight theme settings, JavaScript on/off: 24 combinations showed the warning and default-off toggle with no horizontal page overflow. Inspected representative phone/desktop row screenshots. The initial disposable probe stalled on dynamically loading styles with JavaScript disabled; stopped it and used stylesheet links in initial HTML for the completed run.
- [x] Whitespace checked; dependency delta zero. No instance settings, permissions or flag defaults changed. Live deployment, actual flag-mutation success/failure, physical devices and full application suite were not exercised for this copy-only change.


## Key retirement — 2026-11-01

- Reused profile access, approval history, Account state and browser signing. Retirement review shows the exact target/replacement and one permanent-action warning; retained history is distinct from pending approval. No navigation destination or icon mapping added.
- Verified: `tests/browser/key_retirement.mjs`, ordinary Account/member and operator replacement-first flows, six roles, first-frame visibility, keyboard, canceled review, accepted-response loss/retry, no-JavaScript retained history, all 16 themes at phone/desktop widths. Phone and desktop screenshots visually inspected; full fingerprints wrap. Focused profile/history/access tests passed.
- Boundaries: Local Chromium, not physical devices or deployed instances. Browser-local Remove/Undo remains a separate local operation. Implementation evidence: [Stage 6](key_retirement/key_retirement_step4_implementation_summary.md#stage-6---shared-retirement-journeys-and-retained-status).

Key retirement final integration — 2026-11-02: Ordinary message readers verified retained signatures with retired keys during the real private-history browser journey. Existing active-key Approved yes/no labels retained after focused regression verification; retirement keeps its distinct status. No additional UI copy or navigation destinations. See [acceptance](key_retirement/acceptance.txt).

## Post signals line — 2026-11-03

- [x] Added one server-rendered line per thread root and reply card: `Liked by a, b, c +N · Flagged by d · Title set by e`, names linking to profiles, hidden when empty. No other copy added or changed; Like/Flag button labels are untouched, so the line is the only place names appear. Classic, single-post, paned reply tree and Forte article variants share `templates/partials/post_signals.php`.
- [x] Server HTML is identical for every viewer; the viewer's own saved, counted Like or Flag appends their name in place (`public/assets/thread_reactions.js`). Unapproved viewers see no change, matching the score.
- [x] Verified in Chromium (`tests/browser/post_signals.mjs`): 16 themes at 375×667 and 1280×800 on the thread page and Forte pane, line inside the viewport and Like button visible; no-JavaScript anonymous render; in-place append then reload parity. `PostSignalsTemplateTest` covers the +N cap, empty state and all page inclusions.
- [ ] Firefox/WebKit and a physical phone remain unchecked; long usernames at phone width wrap but were only checked visually by bounding box, not by eye.

## Thread title live update — 2026-11-03

- [x] After an accepted retitling reply, the thread page's root heading, tab title and `Title set by` line update in place from the same server-rendered document the reply render pass already fetches. No new copy; this is a post-paint update for a real state change the viewer just caused, per `CONTRIBUTING.md`.
- [x] Verified in Chromium (`tests/browser/title_directive_replay.mjs`): author and approved-member retitles update before any reload; inline reply, signed reaction and signals browser tests still pass.
- [ ] Forte pane composer is outside this path; Firefox/WebKit and a physical phone unchecked.

## 2026-11-05 — Adaptive navigation

Change: Desktop bar shows every main destination (Board, Recent, Calendar, Users, Messages, Search, About, Tools); You keeps Profile, Account, Invite and theme controls. Phones show Board, Calendar, New post, one or two personal slots and More, a full-screen panel. New copy is limited to the More label (which shows the current page's name on pages listed in the panel, with an arrow in themes without a More glyph) and the menu trigger's `aria-label="Menu"`; no explanatory text. The Pin toggle was removed on 2026-11-05 after the maintainer found it confusing and cluttered. Slots fill from use; see [navigation slots](../concepts/navigation_slots.md).
Verification: placement and calendar PHP tests; pre-paint, high-traffic, tab bar, board search, unread and slot browser checks at 390/1280px (light; icon themes in Stage 7 of [the cycle](adaptive_nav/adaptive_nav_step4_implementation_summary.md)). Physical iPhone acceptance pending (Stage 8).


## Forte Activity category removal — 2026-11-07

Change: Applied the user-selected forte-remove-empty-categories.patch, removing Identity Keys and Codex Handoffs from the existing server-rendered category list. Reuses the existing filter partial; no added copy or post-paint behavior.
Verification: See local patch application results in [the implementation record](forte_activity_kind_filters/forte_activity_kind_filters_implementation_summary.md). Phone/desktop and theme browser checks remain unverified locally. Full suite not run.

## Composer Options — 2026-11-09

Change: the composer's ··· menu holds only actions. Markdown, Formatting help and the theme choice moved out of it into a collapsed "Options" disclosure in the compose form (beside tags and event on New post, its own row under Post on the board, thread and reply composers); its summary shows what is set, e.g. "Markdown · Gloss". Added: "Options". No other wording changed. Record: [compose menu options](compose_menu_options/compose_menu_options_one_shot.md) (PRs #103, #107).
Verification: see the record; headless Chrome at 390/1100px in default, Gloss and Word97 (plus dark and Chicago for the menu in #103). Other themes and the phone reply panel with Options open unchecked.
Follow-up 2026-11-09: Options became a settings list (name left, switch or menu right); the "Formatting help" link became a "?" beside Markdown with "Formatting help" as its accessible name and tooltip. No wording added.

Follow-up 2026-12-06: “Formatted text” is the switch label and the checked Options summary on the shared composer. The adjacent “?” still opens Formatting help. See the [verification record](compose_formatted_text/compose_formatted_text_one_shot.md#verification).


## Site Update and busy pages — 2026-11-11

Change: the read-model recovery page ("Site Update") and the busy page now share `FrontController::renderWaitPage`. The redundant "Site Update" heading and boxed card are gone; the page shows one heading ("Back in a moment", or "Down for maintenance" for an unknown state), one line, and a slow progress bar (pulses instead under reduced motion), placed near the optical center. "Please try again in a moment" was replaced with "This page will reload on its own" on both pages, since the meta refresh already retries every 10 seconds; the internal updating/rebuilding distinction is no longer shown. Docs and the deploy hint in `AppUpdate` use the new name.
Verification: Playwright at iPhone SE (light, dark) and 1280px (dark) with system theme; affected FrontController tests plus smoke set pass. Not checked: user-selected themes (the page has no theme bootstrap, so it follows system light/dark only, as before). Full suite not run.
Follow-up 2026-11-11: wait pages reload with backoff (about 10, 20, 40, 80, then every 120 s, ±20% jitter, per tab; hidden tabs wait until shown; 30 s meta refresh without JavaScript; `Retry-After: 30`). Preview routes `/preview/site-update`, `/preview/maintenance`, `/preview/busy` render them on a healthy site. No visible copy changed. Verified with FrontController tests and a Playwright fake-clock run (retry counter advances per reload). Full suite not run.

## Conversation history menu — 2026-11-12

Change: the always-present ··· menu above a conversation, which held only "Restart history", is gone. Restart history is a recovery action, so it now appears only when it is the way out: after "Load older" reports that the history position is no longer usable, or after a restart fails. It hides again once a restart succeeds. Removing that row exposed a scrolling bug: "latest message" scrolling assumed the pinned composer touched the screen bottom, but it sits above the site's bottom navigation, so new messages and "Not sent" could land under the composer. It now measures the composer's real top.
Verification: Chromium; `private_message_redesign.mjs` (all themes and widths, including "Not sent stays above the composer") passes; `checkHistoryRecovery` asserts the button is hidden before a stale position and after a successful restart; `PrivateMessagePageControllerTest` checks the markup. Not checked: iPhone Safari.

## Automatic high-traffic mode — 2026-11-12

Change: the Operations page gains two rows, **Turn on automatically** and **Turn off automatically**, beside the High-traffic mode row, in the same row style. Copy added: the two labels; under the mode row, a reason line only after an automatic change ("Turned on automatically, 4.2 requests/s (2026-11-12 11:02 UTC)") or a withdrawal ("Turned off for review after a content or access change."); under the turn-off row, one line only when cron cannot read the access log, saying why. No descriptions on the new rows; no navigation destination or icon change. Phone layout: rows with only a name gained a minimum height so the switch and its state label stay inside the row.
Verification: Playwright at 375 and 1150 px in light, dark, console, lcd, chicago, vapor, forge, sticker, arena, thermal, whitehot, word97, midnight, gloss and engagify: switches inside the viewport, no horizontal overflow, state labels inside their rows; operator and non-operator views. Not checked here: a successful signed click, because this environment creates no viewer session (the existing `tests/browser/high_traffic_control.mjs` stops at sign-in on unchanged `main` too).

## Conversation ↓ (Latest message) button — 2026-11-13

Change: the ↓ button beside Send now appears only when the newest message is out of view (you scrolled up, or new messages arrived below), and hides once it is back in view; Send takes the whole row otherwise. Server HTML renders it hidden, matching the opening position at the newest message. Seen-marking is unchanged: it follows scrolling, not the button.
Verification: Chromium; `checkChatLayout` asserts ↓ appears when scrolled away, returns to the newest message, then hides; messaging suite through `checkHistoryRecovery` with the cache flag on and off; `private_message_redesign.mjs`; 375px screenshot. Later checks that click ↓ (seen windows, unavailable) now click it only when shown; they sit behind baseline failures and did not run. Not checked: iPhone Safari.

## Phone tab bar inside a conversation — 2026-11-14

Change: on phones a single conversation shows no bottom tab bar; the back arrow leads to Messages, which keeps it. The composer sits at the bottom edge, including in a short conversation (the page now fills the screen). Desktop is unchanged. Cycle `dm_conversation_tabbar`.
Verification: Chromium; `checkConversationTabBar` at 375×667 (no bar after load, scroll and typing; composer at the bottom edge; back arrow returns to Messages with the bar; desktop header intact); `private_message_redesign.mjs` in every theme with 390px screenshots reviewed. Engagify's floating Exit and help buttons overlap the Send row exactly as on main. Not checked yet: iPhone Safari.
## Conversation composer on one line — 2026-11-14

Change: in a conversation the composer is a plain bar instead of a card (themes that decorate cards, such as Bubblegum's window frame, no longer frame it), and the message field, ↓ (when shown) and Send share one row. The field starts as one line and grows with its text; the buttons stay at its bottom edge. The person-page composer is unchanged.
Verification: Chromium; `private_message_redesign.mjs` in Bubblegum, Gloss, Light, Dark, Word97 and Console with 390px screenshots reviewed; a probe in Bubblegum at 390px measured the field growing from 44px to 109px for four lines with Send's bottom aligned to it; messaging suite through `checkHistoryRecovery`, cache flag on and off. Not checked: iPhone Safari.

## Conversation as one window — 2026-11-14

Change: the whole conversation (header, messages, ↓, the message field and Send) is now one card, so themes that frame cards (Bubblegum's window, Word97 and Midnight panels) frame the entire conversation instead of just the header. The privacy line ("Only you and … can read these, on your approved devices.") is removed from the conversation header; the person-page composer still shows it.
Verification: Chromium; `private_message_redesign.mjs` in all 18 themes with 390px screenshots reviewed (now asserts no privacy line in the conversation); `checkConversationTabBar` now checks that the conversation reaches the bottom edge with the composer inside it; messaging suite through `checkHistoryRecovery`, cache flag on and off. Not checked: iPhone Safari.

## Messages list as one window — 2026-11-14

Change: /messages is now one card with a visible "Messages" title, matching a conversation's window (Bubblegum draws its title bar; Word97 and Midnight render the title as a window title bar). This is a maintainer-requested exception to the rule that main-nav pages show no visible title (PR #142); the active nav item still names the page too.
Verification: Chromium; `private_message_redesign.mjs` in all 18 themes with 390px screenshots reviewed (asserts the visible title and the card); messaging suite through `checkHistoryRecovery`, cache flag on and off; `PrivateMessagePageControllerTest`. Not checked: iPhone Safari.


## No-JavaScript truthful controls — 2026-11-16

- [x] Members-only page without scripts: "Reconnecting / Verifying this browser identity…" is replaced by "Members only" and "Check your browser key or go to the lobby." Removed copy that can't come true; no new explanation. With scripts the page is unchanged ("If this does not complete automatically, check your browser key…"; the link text is now "your browser key").
- [x] Without scripts, "View query" and Like/Flag no longer show (they need scripts); with scripts they are unchanged. Verified in 13 themes in Chromium with scripts on and off ([nojs Step 4](nojs_basic_access/nojs_basic_access_step4_implementation_summary.md)).
- [ ] Browsers without support for the `scripting` media feature (e.g. Firefox before 113) show both the scripted and no-script copy on the members-only page; not verified.

## Tools → Import page — 2026-11-16

- [x] New operator page: no explanatory intro. Copy is kept to consequences and recovery: who can import, "Resume finishes it; cancel removes what it installed." (or "Content is committed; resume finishes publishing."), the task worker not running, and the last failed request. Per-file detail is folded under Advanced. Checked in 8 themes at 390 and 1280 px for idle, running, result, pending and signed-out states ([Step 4](import_instance_gui/import_instance_gui_step4_implementation_summary.md)).

## Tools → Import progress — 2026-11-17

- [x] The step list replaces the "Importing…" status line and the Task worker row. The form is hidden while an import runs. Raw output is folded under Log. New copy is limited to step names, "Elapsed · updated · time left", and the not-started recovery: "The task worker didn't start.", the command and Try again. Checked in 8 themes at 390 and 1280 px ([Step 4](import_without_worker/import_without_worker_step4_implementation_summary.md)).

## Local start page import progress — 2026-11-22

- [x] Removed "Importing… This can take several minutes. Keep this page open." The shared step list replaces it; the form and its explanation are hidden while an import runs. No new copy beyond what Tools → Import already uses, plus one line of counts after an import. The review sentence drops "Local content is available below." when records were imported and the link to them shows. Checked in every offered theme at 390 and 1280 px, scripts on and off ([Step 4](local_import_progress/local_import_progress_step4_implementation_summary.md)).

## Local start page import status — 2026-11-22

- [x] After an import the card is a status, not the form again. Removed: the "Some content needs review…" alert, the bare count line, "Import again", and the explanation paragraph once a copy has imported. Added: one status line (source, age, what came in), the held-back line as the details label, "Check for new content", "Downloads everything again; last time took N s." and "Change source". Checked in every offered theme at 390 and 1280 px, scripts on and off ([Step 4](local_import_status/local_import_status_step4_implementation_summary.md)).
- 2026-11-17, [new instance home quickfix](./new_instance_home/new_instance_home_quickfix.md). Changed: the empty Liked text ("Threads you like will show up here." → "Threads people like show up here.", since Liked is anyone's likes). Added: a "Getting started" link on the board only while it falls back to All, and on "No threads yet"; the `/start/` page. `/local/`'s "search your local content" became "search" (shared partial).
- 2026-11-17, [issue tagset quickfix](./issue_tagset/issue_tagset_quickfix.md). Changed: the tag-unlocks flag description and the tour line now name #issue instead of #meta. No text added.
- 2026-11-18, [guest name visibility](./guest_name_visibility/guest_name_visibility_one_shot.md). Added: "Posting as guest · Choose a name" under Post in every composer, for guest browsers only (hidden before paint once this browser's key has a name). Changed: Account's Name row action reads "Choose a name" instead of "Change" for a key still named guest. The removed "Post as {name} · Change" row (2026-10-28, "takes up way too much space") was a full-width row with an inline editor for everyone; this is one meta line, guests only.

## Event support search — 2026-11-20

- Clarified the flag's existing description so the calendar query finds Event support as well as Calendar feed. No new UI or renamed switch.
- Verified exact query and clearing using the rendered canonical fixture and actual filter script. Added the browser regression; Chromium launch and visual checks remain pending in this executor. [Verification record](calendar_flag_search/calendar_flag_search_one_shot.md#delivery-and-verification).

## Backlog page — 2026-11-23

- [x] New pages `/backlog` and `/backlog/start` ([backlog view](./backlog_view/backlog_view_step4_implementation_summary.md)). Text on the list: the link labels (five sorts, five show words, four kinds), one count line ("288 of 346 open · version … · text"), each row's own values, and Start. No headings, no explanation of the sorts and no help text. The three link rows carry their names (Sort by, Show, Kind) for screen readers only.
- [x] Status text appears only when there is something to say: "Not understood, so the default is shown: …", "Left out, no such item: …", "Left out, already closed: …", "Nothing to start." and, with scripts, "N selected" once an item is ticked.
- [x] The start page reuses the Agent Prompts copy control and its messages; no new copy for copying.
- Verified in `tests/BacklogPageTest.php` and `tests/browser/backlog.mjs` (every permitted theme, 375 and 1280 px, scripts on and off). Not checked on a real iPhone.
- [x] 2026-11-23 follow-up ([record](./backlog_start_followups/backlog_start_followups_one_shot.md)): one more mode link, "Agent decides", first and chosen by default, before One-shot and Staged cycle. No explanation of the modes on the page; the prompt carries it. The maintainer checked the first version on his iPhone.
- [x] 2026-11-23 follow-up ([record](./backlog_prompt_access/backlog_prompt_access_one_shot.md)): no page text added. The prompt itself gains one paragraph (work in a clone, open the pull request, no patch files) and, for several items, one sentence (say so first if they do not belong together). The prompt is the page's content, read by an agent; the page still explains nothing.
- [x] 2026-11-23 backlog claims ([summary](./backlog_claims/backlog_claims_step4_implementation_summary.md)): text added only on a site with a claims thread, and only state the page cannot show another way: who holds an item ("Claimed by NAME", "Also claimed by NAME", "· stale", "· waiting for approval", "Claimed by a guest · not counted", "Not claimed" on the start page), one filter word ("Hide claimed") and two buttons ("Claim", "Release"). Failures say "Not claimed." or "Not released." with the reason. No explanation of how claims work is on either page. Checked in the browser check at 375 and 1280 px in every permitted theme.
- [x] 2026-11-24 Tools launcher ([record](./tools_developer_group/tools_developer_group_one_shot.md)): one heading added, "Developer"; Platform Docs and Backlog moved under it. No other text. Checked in the launcher's theme and width matrix on both sites.
- [x] 2026-11-25 waiting-keys card ([record](./private_access_card_settle/private_access_card_settle_one_shot.md)): no new text except the status line "Confirmed CODE.", which replaces the row's "Confirmed"; the heading keeps the server's two wordings and counts down as keys are confirmed; when none are left only the status line stays. Same on Tools → User Access (rows go, status line shows). Checked in `tests/browser/private_access_card.mjs` at 390 and 1280 px in the default theme; other themes not checked.

## Pi public information — December 6, 2026

Scope: [pi_button_expansion](pi_button_expansion/pi_button_expansion_step4_implementation_summary.md). Added compact facts and existing destination links rather than explanatory prose. Base composers, playback, event/contact information and manual controls remain available. Advanced public disclosures open automatically; diagnostic Details and secret reveals remain deliberate. Switch failures provide a short recovery sentence and closed copyable details.
Verification: focused server tests and Chromium page flows are recorded by stage in the linked summary. Stage 8 completed geometry checks across all twenty permitted themes at 375px/1280px, plus screenshot review in Light, Underground, and Underground Dark. Rendered review corrected squeezed Crew/Music rows, duplicate Music source text, and recovery positioning on long pages. A populated Calendar and final source rendering were checked across all themes; no-script/native details, blocked storage, drafts, and failure/retry passed. Real iPhone Safari and production acceptance remain unverified. Full suite not run.

*— Codex · 2026-12-06 UTC*

## Backup download notes — December 10, 2026

- [x] Removed "(may be out of date)" from the SQLite row. Each download now has one short note on what it holds; the limits line names Git history, application code and private settings as excluded. Requested by the maintainer; partly reverses the Oct 25 reduction's removal of download descriptions.
- Verification: smoke set plus BackupPageTest and LocalAppSmokeTest portability check; Chromium Light/Dark/Word97/Midnight at 390px/1280px, no overflow; inspected Word97 phone. See [record](backup_page_details/backup_page_details_one_shot.md).

## System status polish — December 11, 2026

- [x] Schema version and fingerprint print "59 (expected)" instead of "59 / expected 59"; a mismatch still names the expected value. Admin list loses the space before each comma.
- Verification: 21 themes at 1280px and four at 1024px with an automated hash/icon/comma check, phone at 390px; mismatch wording not rendered in a browser. See [record](system_status_polish/system_status_polish_one_shot.md).

## Over-verbalization data point: offline reader Like — December 18, 2026

- [x] Removed the status line "Like queued. Open Tools → Outbox to review it." that the offline reader showed after a Like. The maintainer, on his iPhone while offline: "Please get rid of this message. It's not necessary and also makes the page jump." The Like button already turns to "Liked"; that is the feedback. The Outbox still lists the queued Like, and a failure still shows its error.
- Pattern, for the over-verbalization tally: a message that repeats what a control already shows, and points at internals (Tools → Outbox) the member didn't ask about. A status line that appears after an action also shifts the page. Prefer the control's own state change; keep status lines for failures.
- Verification: smoke set; `tests/browser/absent_retraction_snapshot.cjs` (390 and 1280 px; Default, Word97, Chicago, Midnight). See [record](reader_like_quiet/reader_like_quiet_one_shot.md).

## Over-verbalization data point: not-on-device page — December 19, 2026

- [x] The offline not-on-device page drops the address in code font, the "yet" in "Not on this device yet", and the "What's on this device" link to the technical Offline Reading checks. The maintainer, offline on his iPhone at Tools → Deploy: "This message is not very helpful, in particular the 'what's on this device' link doesn't give a user-friendly page." Offline, the Board link already opens the saved threads, so one sentence points there instead.
- Pattern, for the over-verbalization tally: a page that shows an internal (the raw address) and links to a diagnostics page for a question the member didn't ask. "yet" also promised a copy that no-store pages never get.
- Verification: smoke set; `tests/browser/instant_taps.mjs`; screenshots at 390 and 1280 px in Gloss, Light, Word97, Chicago, Midnight and Bubblegum. See [record](not_on_device_page/not_on_device_page_one_shot.md).

## Over-verbalization data point: Choose a name in the composer — December 19, 2026

- [x] "Choose a name" under the composer no longer leaves the page: it opens a Name field with Save in place (no Cancel), and a failed save reads "Not saved. Try again." with Details closed. Requested by the maintainer after a guest lost his place in Brave on iOS (choose_name_inline, 2026-12-19). The guest note in the image and audio menus lost its trailing space.
- Verification: smoke set; `tests/browser/compose_choose_name.mjs`; screenshots at 375 px in Gloss, Gloss Dark, Word97 and Bubblegum. See [Step 4](choose_name_inline/choose_name_inline_step4_implementation_summary.md).

## Over-verbalization data point: message form — December 25, 2026

- [x] The message card on a profile drops the "Message" label above the text box and the line "Only you and … can read these, on your approved devices." The maintainer, with a screenshot of the "Message ben-g" card: "please remove "Message" and "Only you and ..." and log as oververbosity".
- Pattern, for the over-verbalization tally: one card said "message" three times (heading, label, placeholder), and a standing line explained internals (who holds keys, approved devices) nobody asked about. The conversation page had already dropped both, but the profile copy of the same form kept them: when copy goes from one place, check the other places that share the component.
- Verification: smoke set plus `PrivateMessageComposerTest`; all 28 themes at 390 and 1280 px in Chromium. See [record](message_form_quiet/message_form_quiet_one_shot.md).

## Over-verbalization data points: browser check, reply marks, post records — December 26, 2026

- [x] The browser check page drops "Paste this with your report." above the report box. The maintainer: "remove this message and log as oververbosity: Paste this with your report." (PF-20261225-F20). The box and its Copy button already say what it is for; the box keeps its accessible name.
- [x] Claiming, resolving or closing a reply as an approved member shows no status box. The maintainer, with a screenshot of "claimed. Others will see you're on it.": "Please remove this message and log it as an oververbosity" (PF-20261226-F05). The reply's state label changes at the same moment ("claimed by ilyag"), so the box only repeated it; Resolve and Close printed the same kind of echo ("resolved.") and went quiet too. Unapproved members still see "Saved. Only approved members' marks change a reply's state.", because their mark changes nothing they can see. Failures and "Sending…" are unchanged.
- [x] A post page's Records drawer drops "Every signed record that targets this post. Each one has its own page." The maintainer: "please remove message "Every signed record...", log as oververbosity" (PF-20261226-F06). The drawer's title and table say it; each row's Kind link shows it has a page.
- Pattern, for the over-verbalization tally: a line that tells you what the control right next to it already shows (a report box, a state label, a table of records). The mark box also started a sentence with a lowercase tag name. Prefer the control's own state change; keep status lines for failures and for marks that change nothing visible.
- Verification: smoke set plus DiagnosticsPageTest, ReactionSendOrderTest, ReactionOutboxTest, ReactionRefusalTest, PostSignalsTemplateTest and ThreadActivityTest; a local `./v3 start` checked in headless Chromium at 390 px (unapproved Claim keeps its line; approved Reopen, Claim and Resolve show no box while the state label changes), `/diagnostics/` and a post page with FORUM_POST_RECORDS_ENABLED on. See [record](oververbosity_removals/oververbosity_removals_one_shot.md).

## Over-verbalization data point: Getting started welcome — December 26, 2026

- [x] The welcome's intro drops "First steps:" ("This v3 board is running. First steps:" → "This v3 board is running."), and the separate "More to try" card with its heading goes; its links join "Go to the board" in the welcome card's footer. The numbered list already says these are steps. Part of the "Tidied list" restyle Ilya chose from the design mockups ("I like tidied list the most", then "go ahead and update it").
- Pattern, for the over-verbalization tally: a label announcing a list that is plainly a list, and a heading over three links.
- Verification: `BoardListTest`, `FirstOperatorTest`, `tests/browser/first_operator.mjs`; Plain at 1280 and 390 px, dark mode, Console and Word 97. See [record](first_root_bootstrap/first_root_bootstrap_step4_implementation_summary.md#stage-6---tidied-list-welcome).

## Toys page row — December 28, 2026

- [x] "Saved on this device" is now "Saved", beside Keep offline. Another oververbosity data point: the switch next to it already says where.
- Verification: `tests/browser/toy_update.mjs` in every theme at 375 and 1280 px. See [record](toy_row/toy_row_one_shot.md).

## Toy panel, less in it — December 28, 2026

- [x] The panel for writing about a toy drops the toy's name, the ··· menu, "Posting as guest", "Choose a name" and "Read the thread (12)". The maintainer: "please remove extra stuff from the posting dialog". Another oververbosity data point. The text box, Post and × stay, and "Posted. See it" after a post.
- Verification: `tests/browser/toys.mjs` pins what the open panel says; looked at in Gloss, Gloss Dark and Chicago at 1280 and 375 px: open, offline, failed and posted.
## Plain word: post menu Format choice — December 28, 2026

- [x] A post's ... menu says "Formatted" instead of "Markdown" under Format. The maintainer: "please change 'Markdown' to 'Formatted' in the dropdown selector under the ... menu for an item" (PF-20261228-F01). The first version said "Formatted text" to match the composer; on the PR the maintainer asked for the bare word. The stored value stays `markdown`.
- Verification: `WriteApiSmokeTest::testFormatSwitchIsSharedMarkupMarkedWithTheAuthor`, `tests/browser/post_retraction_menu.mjs`, `tests/browser/shared_post_controls.mjs`; every theme at 390 px in Chromium. See [record](post_menu_formatted_text/post_menu_formatted_text_one_shot.md).

## Toy panel, quiet after Post — December 29, 2026

- [x] After Post, a toy's write panel closes and shows nothing. "Posted. See it", "Preparing signed reply…", "Posting signed reply…" and "Saved on this device, not sent. It will be sent when you're back online. Outbox" are gone from it. The maintainer: "i don't need to see any technical details, only that it's on its way". Another oververbosity data point. A note under the write button says "On its way" for four seconds; "Saved. Not sent yet." with no connection; "Not sent. Outbox" when the post was refused.
- Verification: `tests/browser/toys.mjs`, with the train set added; the three notes looked at at 375 px. See [record](toy_send_close/toy_send_close_one_shot.md).

## Restored reply checks the server — January 1, 2027

- [x] A reply whose answer was lost no longer comes back as "Not confirmed. Check and retry." under its own post. While the page checks the server the card says "Checking…", the word the message conversation already uses. One new failure line: "Checking this reply took too long. Retry."
- Verification: `tests/browser/reply_continuation.mjs`. See [record](reply_restore_confirm/reply_restore_confirm_one_shot.md).
