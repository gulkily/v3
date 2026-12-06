> **Feature plan:** [Step 1](./pi_button_expansion_step1_solution_assessment.md) · [Step 2](./pi_button_expansion_step2_feature_description.md) · [Step 3](./pi_button_expansion_step3_development_plan.md) · [Step 4](./pi_button_expansion_step4_implementation_summary.md)

Debug mode: enabled; inherited.
Effort study: railspike-effort / v3/pi_button_expansion; standing P2 enrollment; [ledger](../effort_ledger/pi_button_expansion.md).
Extended estimates: enabled.
**Cycle estimate: 0.95**
Storage changes: none. Dependency changes: none.
Status: local implementation and verification complete; release and real iPhone Safari acceptance pending.

## Entry and reuse

2026-12-06 UTC: user approved Step 3. Verified planning commits f335b7e04, 2db9de7fd, and 20a4a219c on plans/pi-button-expansion. Entry projection 0.95 reaffirmed; original baseline 6c15b8a0d7b8b2e6e9626b57b2e15d0d828fb813, R1/P2, Codex single exposed rater. Pristine intake remains missing. No measured work duration claimed.

Reuse: approved Step 2/3 inventory governs existing LayerSetting, layout, switch script, disclosure partials, page controllers/templates, metadata and identity contracts. No new equivalent UI component, storage format, dependency, or authorization rule is planned. The head bootstrap owns initial mode; explicit disclosure designations exclude secrets, editors, action menus, media, folded replies, and error Details.

Original stage-work estimates, copied from approved Step 3: S1 0.14 initial expansion; S2 0.16 manual/switch state; S3 0.18 recovery; S4 0.12 Gallery/Music; S5 0.10 Calendar; S6 0.12 Crew; S7 0.07 About/docs; S8 0.18 integrated verification. These are independent annotations, not additive forecasts. Stage retrospectives remain pending until verified.

Completion uses normal site navigation and π, including return visits, independent beginner state, other tabs, failure/retry, no-script manual disclosures, and preserved work. Deployment/production acceptance and real Safari checks remain pending separately from local verification. Full suite will not be run.

*— Codex · 2026-12-06 UTC*

## Stage 1 - Initial expansion

**Original estimate: 0.14**
**Retrospective stage work: 0.14**

- Changes: explicit conditional designation on Activity, Records, bootstrap public-key details, and completed analysis. Head observer initializes designated disclosures during parsing; flag-off markup remains unchanged. Reused existing layout and partials, with no equivalent component added.
- Verification: browser layer flow passed, including actual page frame sampling with deferred switch delayed, nested/inserted disclosures, manual closing, excluded child, no-script switching, storage reconciliation and tabs. The browser fixture explicitly enables Records; the first test attempt correctly found its default-off flag and was corrected.
- Verification: ./v3 test --smoke LayerSettingTest completed: 511 run, 507 passed, four failed (AgentPostingApiTest::testSignedControlDiagnosticsBeforeGenericParserFailure, AgentPostingApiTest::testRulesErrorsAndLegacyCompatibility, SingleRequestHttpTest::testUnicodeRoundTripAndSymbolRejection, and SignedPostBundleValidatorTest::testStrictSubsetAndExactBytes). All four reproduced unchanged on detached planning baseline 20a4a219c at /tmp/pi-expansion-baseline; PCRE reports an unsupported Unicode property in unchanged UnicodeTextPolicy.php. LayerSettingTest and other selected checks passed. Logs: /tmp/pi-stage1-tests.log, /tmp/pi-stage1-browser.log, /tmp/pi-baseline-validator.log, /tmp/pi-baseline-posting.log. Full suite not run.
- Notes: actual iPhone Safari and release remain pending. Initial frame test is Chromium, not Safari. Estimate unchanged. This stage retains pre-open states for Stage 2.

*— Codex · 2026-12-06 UTC*

Stage 1 verification correction: the first summary overlooked three failures listed earlier in the smoke output. All four are now explicitly recorded and reproduced on the unchanged baseline; no product fix was attempted for these unrelated failures.

## Stage 2 - Switching and manual choices

**Original estimate: 0.16**
**Retrospective stage work: 0.16**

- Changes: shared bootstrap applies real advanced transitions, remembers pre-expansion state, tracks summary interactions and coalesced toggle events, and restores only untouched automatic choices. Switch-script successful loads apply this contract. Unrelated storage and beginner changes do not reopen manual closures.
- Verification: LayerSettingTest and FastNavigationLayoutTest passed; browser layer flow passed, including activation/deactivation, nested reactivation, manual open restoration, excluded child, and unrelated storage. Logs: /tmp/pi-stage2-tests.log and /tmp/pi-stage2-browser.log. Smoke already run in Stage 1 with four reproduced baseline failures; full suite not run.
- Notes: state belongs to this page visit. Stage 3 now owns atomic CSS replacement, failure/retry, and concurrent requests. Estimate unchanged; real Safari pending.

*— Codex · 2026-12-06 UTC*

## Stage 3 - Bounded switching and recovery

**Original estimate: 0.18**
**Retrospective stage work: 0.20**

- Changes: atomic stylesheet replacement keeps the working sheet and identifier until success; pending requests cancel stale results. Loads time out after ten seconds. Owned failures restore applied settings without overwriting newer tabs. Initial failures install canonical basic CSS. Retry/Reload and closed copyable Details reuse the existing native disclosure pattern; denied copying offers selection. Clipboard work times out after five seconds. No new diagnostic framework.
- Verification: LayerSettingTest and FastNavigationLayoutTest passed (8 tests). Browser flow passed CSS abort, ten-second timeout, initial failure/fallback/retry, rapid toggles, another tab superseding a failed request, denied clipboard, and earlier expansion/state checks. Logs: /tmp/pi-stage3-tests.log and /tmp/pi-stage3-browser.log. git diff --check passed; full suite not run.
- Notes: CSS link errors do not expose HTTP status; Details state that limitation rather than inventing it. Initial reconciliation restarts load tracking. Applied disclosure state changes only after successful replacement. Retrospective 0.20 reflects initial fallback and competing-tab verification; cycle projection remains 0.95. Safari/production acceptance pending.

*— Codex · 2026-12-06 UTC*

## Stage 4 - Gallery and Music context

**Original estimate: 0.12**
**Retrospective stage work: 0.12**

- Changes: Rap Club-only information flag reuses the shared LayerSetting contract. Gallery extends tile captions with dimensions, author/date, and post identifier; tile destination retains source context. Music adds author and original track URL, reusing the existing date and leaving media disclosures deliberate. Advanced CSS keeps this information visible with compact Gallery or collapsed media cards. Shared rows and flag-off markup stay unchanged.
- Verification: LayerSettingTest, GalleryPageTest, MusicPageTest, MusicMediaEmbedTest passed (29 tests). Browser flow passed ordinary Gallery/Music entry, metadata hidden/basic then shown/advanced, and 375px overflow. The fixture enables its required default-off Image attachments feature; an initial absent-image attempt was corrected in the fixture. Prior recovery and expansion checks pass. Logs: /tmp/pi-stage4-tests.log and /tmp/pi-stage4-browser.log (latest run exit 0). Full suite not run.
- Notes: existing public data only; no provider calls, fabricated durations, new schema, or dependencies. Phone/desktop and full theme matrix continue in Stage 8. Estimate unchanged.

*— Codex · 2026-12-06 UTC*

## Stage 5 - Calendar information

**Original estimate: 0.10**
**Retrospective stage work: 0.10**

- Changes: Rap Club advanced Calendar uses existing title/state presentation and opens Subscribe when the feed is enabled. Head initialization sets remembered titles during parsing. Mode changes derive the effective view from advanced plus the existing title preference, hide the redundant title control while advanced, and never rewrite that preference. No-script advanced CSS also reveals event entries.
- Verification: LayerSettingTest, CalendarPageTest, and CalendarIcsTest passed after updating the all-layers-visible assertion to check layer groups rather than unrelated redundant-count CSS. Browser flow passed phone titles, Subscribe opening, base restoration, retained title preference, and overflow, plus earlier cases. Logs: /tmp/pi-stage5-tests-fixed.log and /tmp/pi-stage5-browser.log. Full suite not run.
- Notes: no new event data or feed; disabled feed stays absent. Existing Calendar tests cover feed/event off. No third-party or storage change; estimate unchanged. Real Safari remains pending.

*— Codex · 2026-12-06 UTC*

## Stage 6 - Crew public identities

**Original estimate: 0.12**
**Retrospective stage work: 0.10**

- Changes: one bulk approved-profile read supplies existing username_token, profile_slug, and retired_at fields, grouped consistently with the existing directory. Advanced Crew rows link full public profile identifiers to canonical identity/approval evidence. Multiple keys remain distinct; unapproved profiles never enter this payload. Existing search/sort hides or moves complete rows.
- Verification: LayerSettingTest, UsersDirectorySortTest, ProfilePublicDetailsTest, PresentationProfileMatrixTest passed (24 tests). Added two-key/same-person and pending-exclusion regression. Browser phone flow is pending after a rerun stopped at the earlier one-second cross-tab check. The initial Crew assertion counted the bootstrap operator; it was scoped to its fixture person after discovering the local bootstrap's additional approved operator. Logs: /tmp/pi-stage6-tests.log, /tmp/pi-stage6-browser-fixed.log. Reviewed one explicit additional bulk query with no per-person reads. Full suite not run.
- Notes: existing read-model fields suffice; no schema change. Public keys/approval history remain on their existing profile pages. Retrospective 0.10 reflects reuse of canonical evidence links. Real Safari pending.

*— Codex · 2026-12-06 UTC*

Stage 6 verification correction: the preceding commit recorded the browser pass before checking its final process result. Rechecking found an earlier cross-tab timeout. The expanded fixture also increased PHP server logging; the browser harness now drains both server pipes and retains bounded diagnostic output. A clean rerun is required before proceeding.

Stage 6 corrected result: /tmp/pi-stage6-browser-drained.log completed with exit 0, including the cross-tab check and Crew identifiers/search/375px overflow. Draining the test server pipes prevents its request log from blocking subsequent HTTP responses. This correction is committed before Stage 7; product behavior was unchanged by the harness fix.

## Stage 7 - About and durable guidance

**Original estimate: 0.07**
**Retrospective stage work: 0.08**

- Changes: Rap Club editorial contract supplies compact public-record/API, backup, contribution, and agent links. About shows them only in advanced mode; disabled backup/agent entry points are omitted using existing availability checks. Club contact/event copy stays base. Updated concept, layer inventory, progressive disclosure exception, and UI audit.
- Verification: LayerSettingTest, ProfilePresentationContentTest, PresentationProfileMatrixTest passed (19 tests), including disabled backup/agent cases. Browser flow passed advanced About visibility, phone overflow, and HTTP success for every displayed link. Earlier cases also passed. Logs: /tmp/pi-stage7-tests-final.log and /tmp/pi-stage7-browser-verified.log; verified final browser exit 0. Full suite not run.
- Notes: browser fixture docs originally used an external symlink, intentionally refused by the docs path boundary. It now copies the one existing contribution document into the temporary fixture, matching production's real file layout; no app path-boundary change. Retrospective 0.08 includes this fixture correction. Final theme matrix and real Safari/production acceptance remain pending.

*— Codex · 2026-12-06 UTC*

## Stage 8 - Integrated verification and review handoff

**Original estimate: 0.18**
**Revised stage-work estimate: 0.25**
**Retrospective stage work: 0.25**

- Changes: integrated rendering, generated-page parity, twenty-theme matrix, no-script and blocked-storage flows, draft retention, and visible event fixtures. Screenshot review caught Crew/Music grid placement; metadata now spans the shared row. Moved shared layout rules into existing critical CSS so they are ready before paint. Recovery stays in view on long pages and outranks theme card positioning. Clipboard handling also catches synchronous errors. Music reuses its existing source line, adding a full URL only where a player hides it; a plain-text fallback becomes one usable link. Error Details name the existing application version when available and account for installed Safari display mode without recording identity secrets.
- Verification: ./v3 test --smoke LayerSettingTest GalleryPageTest MusicPageTest MusicMediaEmbedTest CalendarPageTest CalendarIcsTest UsersDirectorySortTest ProfilePublicDetailsTest ProfilePresentationContentTest PresentationProfileMatrixTest FastNavigationLayoutTest completed: 583 run, 579 passed, four failed. All failures match the unchanged baseline reproductions recorded in Stage 1. Log: /tmp/pi-final-tests.log. Full suite was not run.
- Verification: after layout/copy corrections, ./v3 test LayerSettingTest GalleryPageTest MusicPageTest MusicMediaEmbedTest UsersDirectorySortTest FastNavigationLayoutTest passed 32/32. Log: /tmp/pi-final-metadata-tests-fixed.log. Includes generated About/live parity on Rap Club and ZenMemes, full-URL deduplication with plain/inline rendering, multiple approved keys, and flag-off compatibility.
- Verification: Chromium completed 320 page/theme/viewport checks (eight pages, twenty permitted themes, 375px and 1280px), with no page overflow or squeezed names/titles and with distinct π ink/background and 44px targets. That process later exited 143 during its final shared-profile tail; the completed matrix is recorded separately, not as a successful whole-script exit. Repeated the tail and core successfully with 80 additional Music/Calendar renders, including a visible approved event: /tmp/pi-final-content-checks-fixed.log, verified exit 0. Initial 288-render matrix was superseded by these checks. Screenshots under /tmp/pi-<theme>-<width>-<page>.png were visually inspected for Light, Underground, and Underground Dark, including corrected Crew, Music, Gallery, About, and Calendar views.
- Verification: core browser flows cover CSS errors, ten-second timeout, initial error/basic fallback, retry, denied copying, competing tabs, rapid switches, earliest-frame expansion, excluded/nested/inserted details, cookie/storage reconciliation, manual choices, no-script public pages/native disclosure, blocked storage, and ordinary draft retention. Final diagnostics/core browser check passed with exit 0 in /tmp/pi-final-browser-acceptance.log, including version/secret-exclusion assertions.
- Notes: 2026-12-06 stage-work revision 0.18 → 0.25 reflects additional rendered-layout and harness corrections. Captured late after most verification; no earlier revised score is invented. Original estimate retained. External provider playback and real iPhone Safari were not exercised; no provider request is required by the feature. Screenshot review noted the pre-existing pale Play all button in Light; this unrelated control was not restyled.

## Closeout and acceptance

**Retrospective cycle scope assessment: 1.05**

Study: 2026-12-06 UTC; same v1/B baseline/R1/P2, Codex single exposed rater. Latest prospective projection 0.95 preserved; original Step 1/2 projections 0.90 remain intact. The retrospective includes ordinary layout, fixture and recovery corrections, not additional requested scope. Active work measurements and independent ratings are unavailable. Maintainer comfortable-fit/study acceptance remains pending; no accepted outcome is counted.

Local source scope: approved application/templates/styles, affected tests/fixtures, and named project documentation only. No new dependency, package, external asset, schema, migration, navigation destination, todo edit, or production access. Profile identifiers use existing profiles.username_token/profile_slug/retired_at/is_approved; Gallery and Music reuse existing post/image metadata. Final diff review found no equivalent component duplication or extra storage.

Pending release/device acceptance:

1. Maintainer merges and deploys the branch; enable Layered interface on Rap Club if needed. No push, merge, or deployment has been performed here.
2. On a real iPhone Safari visit, start basic, press π, and inspect Gallery, Music, Calendar, Crew, About, plus available Activity/Records. Expected: useful information and designated public details already open. Use Calendar zoom controls if needed for its existing small title presentation.
3. Close a disclosure manually; turn advanced off/on. Manual choices survive deactivation, and activation opens designated details again. Check Calendar's independent title preference and an unsent draft.
4. Reload and revisit with localStorage cleared but the cookie retained; advanced should remain applied and storage should recover. Verify another open tab follows a real switch.
5. After the page is loaded, go offline and press π. The working view and visible recovery panel should remain; reconnect and use Retry. Details should identify the layer stylesheet and contain no secrets; Copy or manual selection should work.

Technical local verification, branch review, deployment, real Safari acceptance, and study acceptance remain separate. Full suite was not run. This record does not claim production recovery or completed release acceptance.

Final integrity: PHP syntax checks passed for all 23 changed PHP files; JavaScript syntax, local planning links, whitespace, and git diff --check passed. Only authorized files are included. All eight local stages have implementation commits; external acceptance remains pending.

*— Codex · 2026-12-06 UTC*

## Main integration — 2026-12-06

Authorization: after confirming that the feature was absent from main, the user asked, "can you please help me do it". This authorizes merging and publishing the existing feature to main; production deployment remains outside this operation.
Integration branch: merge/pi-button-expansion, created from freshly fetched origin/main at 470d3d56130e415dd380b2008c9dbbe12514f12f. Source: plans/pi-button-expansion at 56a44bf25c6432b145064bf73496039e8a48ed26. This continues the existing cycle without a new implementation scope or study observation.
Outcome: the non-squashed merge applied without conflicts and retains all fourteen feature commits. Inspected overlapping files: the newer active-shortcut behavior, Records table source windows/path validation, and flat account-row hover styles are preserved. No new runtime edits, storage, or dependencies were needed for integration.
Verification: smoke plus the same affected selection completed 584 tests: 580 passed, the same four baseline posting/Unicode failures. Browser layer flow passed with exit 0, including manual choices, CSS failure/timeout/retry, tabs, populated Calendar, Crew, About destinations, no-script behavior, blocked storage, and draft retention. Additional overlap checks passed 67/67: WriteApiSmokeTest::testPostPageListsItsRecordsBehindTheFlag, CanonicalRecordParsersTest, PostActionThemeTest. Logs: /tmp/pi-merge-tests.log, /tmp/pi-merge-browser.log, /tmp/pi-merge-overlap-tests.log. Full suite not run.
Final review: staged diff and whitespace checked; no unresolved conflicts. Remote main was checked again before publication and still pointed to 470d3d561. Publication uses a normal fast-forward push of the merge, never force; remote ancestry and the final revision are verified afterward and reported in the handoff. Deployment and real iPhone Safari/study acceptance remain pending. Earlier no-push statements above describe the implementation handoff before this newly authorized integration.

*— Codex · 2026-12-06 UTC*
