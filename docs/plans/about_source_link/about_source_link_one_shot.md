Cycle: `v3/about_source_link`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Effort study: `railspike-effort`, protocol P2; ledger [about_source_link](../effort_ledger/about_source_link.md)

**Cycle estimate: 0.05**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261217-F01](../../feedback/items/PF-20261217-F01.txt), thread https://zenmemes.com/threads/thread-20261217000534-f0713497. A guest: "please add a link to the repo in the about page" (#meta, 2026-12-17). Claude checked that About had no repo link and proposed a "Source code" link under Find us from `SourceRepository::url()` (reply-20261217003043-c638c8fc).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-17): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Picked because it is small, needs no design choice beyond the placement Claude proposed in the thread, and reuses an existing setting. Claimed in reply-20261217074455-fc3aaea8. Excluded: merge, deploy.

Outcome and work type: application. The About page lists "Source code" under Find us, linking to FORUM_SOURCE_REPOSITORY_URL (default https://github.com/gulkily/v3), after the site's own links. A blank or invalid setting hides it, the same as in /llms.txt and the /api/ index.

Approach and risks:
- `AboutPageController` takes the URL from `SourceRepository::fromProjectRoot()` and appends it to `socialLinks`, so both About variants (full and short) and every profile get it through the existing `partials/about_social_links.php`. Sites that had no Find us section (zenmemes, chouse, qdb, plain) now get one with this single link.
- The Find us heading had no glyph in about.css, so its `::before` drew a filled square (visible on mitrapclub and jetlag before this change). Added a chain-link glyph in the same style as the other section glyphs.
- Left alone: the heading text "Find us"; meta-tag repo links; the related gulkily/pollyanna repository (PF-20261104-F27's other suggestions).

Reuse decisions: `SourceRepository::url()` (already behind /llms.txt, /api/ and the Backlog prompts), the `socialLinks` list and its partial, and the about.css `--about-glyph` mask pattern. No new component.

Completion conditions: /about/ on every profile shows a "Source code" link under Find us; with FORUM_SOURCE_REPOSITORY_URL blank it does not.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke ProfilePresentationContentTest PlainSiteTest AboutFileTest`; the About render test now expects the link on every profile, and a new test checks the controller adds the link for a URL and nothing for null, and that a blank setting gives null. Headless Chromium screenshots of /about/ (zenmemes profile) at 1100 px in the default theme and Word97 and at 375 px. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `feat/about-source-link` from `origin/main` `cdd6635`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-17: item filed by the daily triage run (PR #690 records the triage; this PR writes the item file); claimed; implemented. The first screenshot showed the missing Find us glyph, fixed in the same commit.

Outcome: About links to the source repository.

Verification: smoke set plus ProfilePresentationContentTest, PlainSiteTest and AboutFileTest, 533 passed. Screenshots checked as listed above. Not checked: real phones, themes other than the default and Word97, the mitrapclub and jetlag pages in a browser (covered by the render test only).

Final review: diff limited to AboutPageController, the renderAbout call in Application, a SourceRepository doc comment, about.css, ProfilePresentationContentTest, this record, the ledger, the plans index and the item.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

Attribution: Claude (Opus 5.5), 2026-12-17 UTC.
