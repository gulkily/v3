Cycle: `v3/profile_fingerprint_select`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled

Effort study: `railspike-effort` / `v3/profile_fingerprint_select`; host ledger [profile_fingerprint_select.md](../effort_ledger/profile_fingerprint_select.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.05**

Status: implemented; PR #522 open; next permitted action: maintainer review.

Original request (2026-12-02): "whenever i go to a page like this and triple-click the user fingerprint to copy it, it copies with two line breaks at the end of it. how to fix?" with https://www.jetlaghq.com/profiles/openpgp-d1fd4f541c36ea60e41a62512f1daf4932037bdf, then "yes, please make a pr."

Authorization: the maintainer asked for a PR after the fix was proposed in chat (wrap the value in its own element with `user-select: all`). One-shot: a small fix whose boundary is clear. Exclusions: no copy button, no change to the value shown (the `openpgp-` prefix stays), no change to the Forte profile page or to the fingerprint fields on `/account/key/`.

Outcome and work type: application change. On `/profiles/<slug>`, the profile slug under the heading is its own selection unit: a click, double-click or triple-click selects exactly the slug, and copying it gives no trailing line breaks.

Approach and risks: wrap the slug in `<span class="profile-fingerprint">` inside the existing `<p class="meta">`, and give that class `user-select: all` in `public/assets/site.css`. Risk: browsers without `user-select: all` keep today's behaviour (no regression). Risk: themes restyling `.meta` are unaffected since the span adds no visual style.

Reuse decisions: keep the existing `.meta` paragraph in `templates/pages/profile.php`. No existing select-all or copy component exists in the repo (`grep user-select public/assets` finds only `none`/`text`). The existing `.account-key-fingerprint-value` class was considered and not reused: it is a flex row value with `overflow-wrap`/`white-space` rules for other layouts, and changing it would touch `/account/key/` and the username page, which are out of scope.

Completion conditions: opening a profile page and triple-clicking the slug selects only the slug; the copied text equals the slug exactly.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke PrivateMessageComposerTest` (renders `profile.php`); render the profile template to a static page and triple-click the slug in headless Chrome over the DevTools protocol, comparing `getSelection().toString()` before and after the change. Full suite not run (maintainer runs it). The reported condition (Ilya's browser on jetlaghq.com) cannot be replayed here; the headless Chrome check reproduces the same selection behaviour.

Starting revision and branch: `fix/profile-fingerprint-select` from `origin/main` `b938240`.

Planning commit: `8d300f6`.

Related feedback: PF-20261104-F17 (copy fingerprints wherever they appear) and PF-20261104-F77 (triple-click selection of pictured values) are related but broader; this cycle does not complete either, so no `Feedback:` trailer.

Dated execution history:
- 2026-12-02: planned.
- 2026-12-02: reproduced before the change: rendering `profile.php` with the layout and triple-clicking the slug in headless Chrome selected `"openpgp-d1fd...7bdf\n\n"`, matching the report.
- 2026-12-02: `profile.php` wraps the slug in `<span class="profile-fingerprint">`; `site.css` gives that class `user-select: all` (with the `-webkit-` prefix for older Safari). Same check now selects exactly the slug.

Study history:
- 2026-12-02 UTC, intake: **0.05** whole cycle. Exposure: `profile.php` and the related CSS had been read before the estimate. Claude, single exposed rater.
- 2026-12-02 UTC, execution entry: **0.05** reaffirmed.
- 2026-12-02 UTC, closeout: retrospective scope assessment **0.05**. Maintainer judgment pending; measured time unknown.

Outcome: delivered. On `/profiles/<slug>` the slug under the name selects as one unit; a triple-click copies it with no line breaks. Browsers without `user-select: all` behave as before. Limitation: the copied value includes the `openpgp-` prefix, as displayed. Not covered: the Forte profile page's "Profile slug" line and the fingerprint values on `/account/key/` and username pages (PF-20261104-F17 tracks copying everywhere).

Verification:
- `./v3 test --smoke PrivateMessageComposerTest`: 503 run, 503 passed. The full suite was not run.
- Headless Chrome (DevTools protocol, three mouse presses with click counts 1-3 on the slug) against the rendered profile page served with the repo's `public/` assets: before `"openpgp-d1fd4f541c36ea60e41a62512f1daf4932037bdf\n\n"`, after `"openpgp-d1fd4f541c36ea60e41a62512f1daf4932037bdf"`. Ilya's own browser on jetlaghq.com was not replayed; Firefox was not checked.

Final review: diff limited to one template line, one CSS rule, this record, the index and the ledger. No new component beyond the one-class wrapper; no visual change.

Commit/merge/publication status: planning `8d300f6`; completion `30d80a6`; pushed to `fix/profile-fingerprint-select`; PR #522.

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
