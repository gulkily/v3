# Write path checklist

Coordination record for the `write_path` cycle: a write is answered when it is safely on disk; Git, the read model and the pages follow within a minute; a write never starts a full rebuild. Requested by Ilya on 2026-12-30. Approver: Ilya.

This is one Railspike cycle run as an experiment at estimate 3.00 ([Step 1](./write_path/write_path_step1_solution_assessment.md), Option A as revised). The items below are its stages. If the stop rule fires, the remaining stages become their own cycles and this file keeps their order.

## Resume here

Next: the maintainer merges PR 3 (#809, branch `feat/write-path-3-targeted`) and tries it on zenmemes.com. PR 3 is the first part of Stage 4: approvals, approval and invitation recovery, key retirement and retractions no longer build inside the write. Then the maintainer chooses: the rest of Stage 4 (a replayed signed post and compose attempt, reaction and expansion recovery, a removed like or label in catch-up, a private access confirmation, a public key update; about 0.30; none has occurred on zenmemes.com since counting began), or straight to PR 4 (Stage 5, spool for signed likes). Do not open the next PR before PR 3 is accepted. Last session: 2026-12-31 UTC.

## Rules of the experiment

- One PR for each stage; each stage works alone.
- The spool is behind a feature flag, off by default.
- Stop rule: a stage that takes more than twice its estimate stops the cycle; the rest is split into cycles and recorded in the [ledger](./effort_ledger/write_path.md).
- Cron is the runner. After-response work is an extra, used only where the host check passes.

## PRs and stages

- [x] **PR 1** (0.40; #800, merged and accepted on zenmemes.com 2026-12-31 UTC): Stage 1 host check; Stage 2 rebuild reasons and counts. The rebuild log (`read_model_rebuilds.txt`) already exists.
- [x] **PR 2** (0.60; #801, merged and accepted on zenmemes.com 2026-12-31 UTC): Stage 3 no rebuild inside a write. Judged after the fact: 0.85; the stop rule (1.20) did not fire.
- [ ] **PR 3** (0.70; #809, open 2026-12-31 UTC, not yet merged or tried): Stage 4, first part: the writes that still built inside the request. Judged after the fact: 0.55; about 0.30 of Stage 4 remains.
- [ ] **PR 4** (0.80): Stage 5 spool for signed likes; Stage 6 pending display and late refusal.
- [ ] **PR 5** (1.30): Stage 7 signed posts; Stage 8 guest posts, browser posts and unsigned likes.

## Host check on zenmemes.com (2026-12-31T00:04:41Z)

- Work after the response: **no**. The response waited for the work (2104 ms). PHP 8.4.29 `cgi-fcgi`.
- Detached worker: **yes**.
- Cron: **fresh** (last run 2026-12-31T00:04:02+00:00).
- Meaning for Stages 5 to 8: no drain inside the accepting request on this host. Cron is the base. For less than a minute, accept may start a detached drain worker, the way push notices already do without php-fpm.

## Pinned

- The late-refusal text ("Not posted: [reason]. Copy saved.") needs refining before Stage 6. Pinned by Ilya, 2026-12-30.

- Posts with an image or audio stay on today's path in this cycle (agreed by Ilya, 2026-12-30). Moving them to the spool is for later; not started.

## Separate cycle

- [ ] `updater_catch_narrow` — when the incremental updater throws, retry the one record and mark only that record stale. Requested as its own Railspike by the maintainer, 2026-12-30. Not started.

## Decisions so far (Ilya, 2026-12-30)

- Up to a minute before others see a write is fine for now.
- Commits must not be delayed long; batching is only what is already waiting.
- The "OK" must allow a later refusal: "your post couldn't be posted as is because of xyz, but we saved a copy".
- Side effects (push notices, Fastmod, agent replies, high-traffic refresh) move to the drain.
- Guest posts use the same text-file format as signed posts.
- Approvals, key retirement and invitations stay synchronous.
- Count on cron; add a host test that can be called anytime on DreamHost and future hosts.
