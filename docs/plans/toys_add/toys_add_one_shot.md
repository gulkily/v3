# Add a toy pack with one command

Cycle: `v3/toys_add`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toys_add.md)

Extended estimates: disabled

**Cycle estimate: 0.25**

Status: built and verified on `feat/toys-add` 2026-12-26; next: the maintainer merges, deploys and runs the command on the server.

Storage changes: none. Installed packs are Git checkouts in `state/toys/`, which Git ignores.

## Original request

2026-12-25, after `./v3 toys check` printed only its usage text on the server, and the answer was a four-step setup (clone, check, edit the private config, turn on the flag and deploy):

> all of this should be one command ideally

Feedback items: none matches (searched `docs/feedback/items/` for toys).

## Authorization

The request above, read as asking for the command, built as a one-shot with an open PR. Merge and deploy stay with the maintainer. The approach was settled in [toy packs Step 1](../toy_packs/toy_packs_step1_solution_assessment.md): `toy_install` adds a managed folder in `ActiveToyPacks::sources()`, and `./v3 toys add <url>` installs into it.

Not included: installing from Tools in the browser, and a review of what an update changes. Both stay in `toy_install`.

## Outcome

```
./v3 toys add https://github.com/gulkily/v3-toy-trains
```

fetches the pack, checks it, installs it and shows it on the site. No config edit, no flag, no deploy.

- Running it again updates the pack. The new copy is checked before it replaces the old one, so a broken update leaves the working toy in place.
- `./v3 toys remove v3-toy-trains` takes it away.
- `./v3 toys check` with no packs says so and how to add one.
- `FORUM_TOY_PACKS` keeps working as before.

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/ToyInstaller.php` (new) | `add(address)` and `remove(name)`: shallow clone beside the target, check with `ToyPack`, swap by rename |
| `src/ForumRewrite/ActiveToyPacks.php` | `sources()` also returns the folders in `state/toys/` |
| `scripts/toys_install.php` (new), `scripts/toys_check.php`, `v3` | The commands |
| `src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php` | Toys **on** by default |
| `scripts/status.php` | Show installed packs when `FORUM_TOY_PACKS` is unset |

Why the flag's default changes: a flag set on the site is a signed operator record, which a shell command can't sign. Toys already shows nothing without a pack, so adding a pack is the choice to show it. A site that turned Toys off stays off, and the command says so.

Saved static pages lack the Toys link, so the command clears them with the existing `StaticArtifactInvalidator`, as an import does. They are rendered again as they are visited.

The Git runner follows `AppUpdate::run()` (no prompts, a time limit, cleared `GIT_*` variables). That one is private and tied to the app checkout, so it isn't shared.

## Risks

- **The server fetches from an address.** Only someone with a shell can run this. Only `https`, `ssh` and local folders are accepted; submodules are not fetched; nothing in a pack runs on the server, and toys stay in the sandboxed frame.
- **An interrupted swap.** The old copy is moved aside and put back if the new one can't take its place.
- **Two packs with one toy name.** Refused before installing, naming the other pack.

## Verification plan

New `ToyInstallerTest` against local Git repositories: add, update, broken update, name clash, same folder name from another address, bad address, remove, the command itself. Existing toy, flag, status and script index tests. The real train set through the ordinary command, then `/toys/` and the nav link served over HTTP. Pending: the maintainer's DreamHost server.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed).

## Execution history

Planning commit: `249f198fb`.

## Verification

- `./v3 test --smoke` with the toy, status, flag, navigation and script index tests: 560 run, 560 passed. The full suite was not run.
- The real train set from GitHub, on a local server with the ZenMemes profile: before, no Toys link and `/toys/` is Not Found; after `toys add`, the link shows and `/toys/`, `/toys/trains/` and the toy's file answer 200; after `toys remove`, as before. A second `toys add` says it is up to date.
- Not checked: DreamHost, and playing the toy in a browser (its page and frame are unchanged).

## Outcome

Delivered as planned. Limitation: when the shell user and the web user differ, `public/assets/toys/` belongs to the shell user, and the command can't tell whether the web server can write there.

## Study history

2026-12-25: intake and plan handoff **0.25**, scope v1, starting revision `073ded9`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-26: closeout **0.25**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
