# Nav definition file

Cycle: `v3/nav_definition`; Mode: one-shot with approval; Record/index: this file, [plans index](../README.md). First slice of the stable UI idea (UI definition epic, not yet written down as a checklist).

Debug mode: enabled (project marker `.railspike_debug_on`); debug log at closeout.

Effort study: `railspike-effort`, protocol P2, reference R1; cycle ledger `../effort_ledger/nav_definition.md` (written in the completion commit).

Extended estimates: disabled

**Cycle estimate: 0.30 (intake, written after a short look at `TemplateRenderer::navItems()` / `navigationItems()`)**

Status: plan written, awaiting the maintainer's approval; next permitted action: implement only after an explicit approval.

Storage changes: none

## Original request

2026-12-20, voice call. Stable UI talk: everything the user touches, where they expect it, and how it looks is the interface; moving, replacing or restyling it adds cognitive load. Pinned UI versions don't fit daily development. Liked "one plain file that says where everything goes; the site renders from it; users can keep their own copy". Keyboard keys are few and rarely used, so start with what's on the page and where: the nav (which links, what order, what they say). Agreed: the default nav file in the repo is a one-shot; per-user copies are their own later staged cycle. "Can you do the one shot for now, please?" then "Can you pause for approval before implementing it?"

Feedback items: none match (searched `docs/feedback/items/` for nav order, stable/contract wording).

## Authorization

One-shot, with approval before implementation (the maintainer's "one-shot with approval": plan first, then wait). This record is the plan. Implementation, the PR and closeout wait for an explicit approval. Excluded: per-user nav copies (next cycle), keyboard keys, phone slot rules (`nav_slots.js`), the forum and qdb navigation slots, the members-only nav, icons, any visible change to the nav.

## Outcome and work type

Application change, no visible difference. The app-slot nav (zenmemes and plain profiles) is read from one plain-text file, `resources/nav.txt`, in the project's `Key: value` block format. The file says, for each destination, in order:

```text
Schema: nav-v1

Section: board
Label: Board
Href: /threads/
Place: bar

Section: calendar
Label: Calendar
Href: /calendar
Place: bar
Needs: events

Section: account
Label: Account
Href: /account/key/
Place: menu
```

- Order in the file is the desktop bar order (today's `$barOrder` plus menu items).
- `Place:` is `bar` (main) or `menu` (the You menu).
- `Needs:` names the existing condition that turns a destination on (`events`, `gallery`, `music`, `agents`, `inbox`, `messages`, `app-search`), mapped in code to today's feature-flag and profile checks. Profile `navHidden` and `toolsNav` still apply on top.
- Today's flags on `inbox`, `messages`, `invite` (`key_only`, `member_only`, `invite_action`) stay in code, keyed by section.

A contract test lists the expected sections, labels, hrefs and places. Moving, renaming or removing a nav item then means editing the file and the test together, so the change is deliberate and shows in the diff.

Allowed paths: `resources/nav.txt` (new), a small loader in `src/ForumRewrite/View/` (or `Support/`, next to `ThreeTapsRooms`), `TemplateRenderer.php`, `tests/` (new `NavDefinitionTest`, existing nav tests only if a fixture needs the file), `docs/concepts/navigation_slots.md`, this folder, the plans index, the ledger.

## Approach and risks

- Reuse the `ThreeTapsRooms` pattern: shipped file in `resources/`, `fromFile()` / `parse()`, `Schema:` line, errors that name the file and the bad block.
- `navItems()` keeps its gates, members-only branch and qdb branch. For the app slot, `navigationItems()` replaces `$barOrder`, `$menuSections` and the splices with the file's order and places. The forum slot keeps today's code order (out of scope).
- Risk: a subtle order change (e.g. Inbox before Messages, Users vs. personal Profile link). Mitigation: `AppNavigationPlacementTest` must pass unchanged, plus a before/after comparison of the rendered nav HTML for zenmemes and plain, signed out and as an approved member.
- Risk: a missing or broken file takes the nav down. Mitigation: a broken file fails tests and `./v3` checks; at runtime it shows the error message with Details per `CONTRIBUTING.md`, not a silent fallback.

## Reuse decisions

`ThreeTapsRooms` (file loading pattern); `navItems()` gates (unchanged); `SiteProfileRegistry::navHidden()` and `toolsNav` (unchanged); no new nav component or markup; `app_header.php` untouched.

## Completion conditions

On zenmemes and plain: rendered nav HTML identical before and after for a signed-out visitor and an approved member; changing an item's label or order in `resources/nav.txt` changes the nav with no code edit; `NavDefinitionTest` fails when the file and the contract disagree. Release: PR with the checkout snippet.

Concepts touched: navigation slots (source line points at `resources/nav.txt`). Proposed inventory addition: none (nav definition sits inside navigation slots for now; a "UI definition" concept comes with per-user copies).

## Verification and recovery plan

`./v3 test --smoke NavDefinitionTest AppNavigationPlacementTest NavIconSetsTest BoardListTest PresentationProfileMatrixTest`; rendered-nav diff before/after; browser screenshots of the desktop bar and phone More at 390 and 1280 px in Gloss. Full suite not run. Recovery: revert the PR (no storage or data change).

Starting revision and branch: `origin/main` `38cb3a8`; branch `feat/nav-definition`.

Planning commit: pending.

## Dated execution history

- 2026-12-20: plan written; awaiting approval.

*— Claude · 2026-12-20 UTC · Model: claude-opus-5-5*
