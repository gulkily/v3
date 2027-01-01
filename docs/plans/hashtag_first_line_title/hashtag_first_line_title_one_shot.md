# A hashtag-only first line is not the title

Cycle: v3/hashtag_first_line_title; Mode: one-shot; Index: [plans README](../README.md)
Debug mode: enabled by the checkout marker
Effort study: railspike-effort, R1, P2. [Ledger](../effort_ledger/hashtag_first_line_title.md)
Extended estimates: enabled (no separate stages or options in this cycle)
**Cycle estimate at intake: 0.04** (single exposed Claude rater; `ThreadTitle.php`, `ThreadLabels.php` and the three JavaScript title twins were read before this estimate).
Storage changes: none
Status: implemented; PR open, awaiting the maintainer's review, merge and deploy

## Request and authorization

Original request (PF-20261104-F76, https://zenmemes.com/threads/thread-20261104135046-e0e15307, the maintainer, 2026-11-04): "if the first line of a post is just hash tags, it should be ignored for title generation (grab the next line only if it's available)".

Authorization: the maintainer's scheduled daily task (stored prompt, run 2027-01-01): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." It authorizes this bounded outcome, pushing the branch and opening the PR; not merging or deploying. Claimed in https://zenmemes.com/threads/thread-20270101074544-f57d4796 (zenmemes.com keeps no claims thread, so the claim is its own thread, as in earlier runs).

## Outcome

When a post has no subject and its first non-blank line holds only hashtags, its display title comes from the rest of the body. A post whose text is only that line keeps it as the title ("only if it's available"). Titles with a subject, and bodies whose hashtags sit anywhere else, are unchanged.

## Approach and risks

- One rule in `ThreadTitle::displayTitle()` (PHP, the canonical title): after the image, location and audio lines are taken out, drop the first non-blank line when it is hashtag-only and other text follows. Only the first line, as asked.
- "Hashtag-only" reuses `ThreadLabels`' own line test (`lineTokens()` + `isHashtagLine()`, the hashtag_self_tags definition), exposed as `ThreadLabels::isHashtagOnlyLine()`, so titles and self-tags agree on what a tag line is.
- The three browser copies of the title rule (`browser_signing.js` pending cards, `offline_reader.js` and `offline_reply_context.js` offline pages) get the same first-line step, so a pending card and an offline page show the title the server will. They use a plain hashtag-line pattern matching the server's hashtag syntax; `hashtag_tags.js` is loaded only behind its flag, so it can't be shared.
- Titles are computed at render time (the thread's `Subject` stays empty), so no read-model change or rebuild is needed.
- Risk: other callers of `displayTitle()` (Recent excerpts, the text catalog opening, calendar titles, Forte, profiles) see the same rule. That is the point of one rule; a reply excerpt only changes when its own first line is hashtags with text after it.
- No feature flag: this is a display rule for an ordinary case, not a feature an instance would turn off.

## Reuse decisions

`ThreadTitle::displayTitle()` and `ThreadLabels`' existing hashtag-line test, extended with one public method. No new markup, CSS, payloads or components.

## Completion conditions

A thread posted with a first line like `#meta #issue` and text below it shows that text as its title on the board, the thread page and Recent. Verified by unit tests on `displayTitle()`; the browser twins by reading the diff (no browser run is planned).

Concepts touched: thread titles (used, rule extended). No inventory change proposed.

## Verification and recovery plan

- `ThreadTitleTest`: tag line then text; tag line alone; tags mid-text or at the end; a subject; an image after the tag line.
- `./v3 test --smoke ThreadTitleTest HashtagTagsTest`. Full suite not run.
- Recovery: revert the commit; nothing is stored.

Starting revision and branch: bca482a on fix/hashtag-first-line-title.
Planning commit: a3c257d (confirmed with Git before implementation).

*— Claude · 2027-01-01 UTC · Model: claude-opus-5-5*

## Verification and outcome (2027-01-01)

- Changed: `ThreadTitle::withoutLeadingTagLine()` runs after the image, location and audio lines are removed; `ThreadLabels::isHashtagOnlyLine()` exposes the self-tags line test; the same step in `browser_signing.js` (pending cards), `offline_reader.js` and `offline_reply_context.js`; `ThreadTitleTest::testHashtagOnlyFirstLineGivesWayToTheNextLine`.
- Discovery (correction, not an addition): `LocalAppSmokeTest::testApplicationRendersCoreRoutes` failed on main too. Its fixture posts are dated 2026 and short dates add the year once the current year differs (`TemplateRenderer`, `'M j'` vs `'M j, Y'`), so the test broke at the new year. The three expected strings now follow the same rule. Other tests outside the smoke set may have the same year dependence; the full suite was not run.
- Passed: `./v3 test --smoke ThreadTitleTest HashtagTagsTest LocalAppSmokeTest`, 565 run, 565 passed. The full suite was not run.
- Passed: `node --check` on the three scripts; the offline reply-context helper run under Node against four cases (tag line then text, tag line alone, closing tag line, a line with words).
- Not done: no browser run. Pending cards and offline pages were checked by reading the diff and the Node case run. After deploy, a new thread whose first line is only hashtags should show its second line as the title on the board.
- Execution entry estimate reaffirmed at 0.04. Closeout retrospective: **0.05** (the year-rollover test fix added a little). No scope change to the item; the test fix is a correction the daily task asks for.

Commit/merge/publication status: completion commit on fix/hashtag-first-line-title (hash in the PR); not merged or deployed.

*— Claude · 2027-01-01 UTC · Model: claude-opus-5-5*

## Merge of main (2027-01-01)

#811 merged first and #810 brought its own fix for the same year-rollover failure (`self::shortApril10()` in `LocalAppSmokeTest`). In the merge I kept main's version of that test and dropped this branch's copy, so the PR no longer touches `LocalAppSmokeTest`. `docs/feedback/README.md` was regenerated. Reran `./v3 test --smoke ThreadTitleTest HashtagTagsTest`.
