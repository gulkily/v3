# Write path checklist

Coordination record for the `write_path` cycle: a write is answered when it is safely on disk; Git, the read model and the pages follow within a minute; a write never starts a full rebuild. Requested by Ilya on 2026-12-30. Approver: Ilya.

This is one Railspike cycle run as an experiment at estimate 3.00 ([Step 1](./write_path/write_path_step1_solution_assessment.md), Option A as revised). The items below are its stages. If the stop rule fires, the remaining stages become their own cycles and this file keeps their order.

## Resume here

Next: PR 1 (Stages 1 and 2) is open as #800 from `feat/write-path-1-host-check`. Waiting for the maintainer to merge it, deploy, and run the host check on zenmemes.com (Tools → System status → Host → Check, or `./v3 host check --url=https://zenmemes.com`). Then PR 2 (Stage 3) starts on a new branch from `main`; read a day of "Full rebuilds, 7 days" first if there is one. On `main`; no feature branch yet. Last session: 2026-12-30 UTC.

## Rules of the experiment

- One PR for each stage; each stage works alone.
- The spool is behind a feature flag, off by default.
- Stop rule: a stage that takes more than twice its estimate stops the cycle; the rest is split into cycles and recorded in the [ledger](./effort_ledger/write_path.md).
- Cron is the runner. After-response work is an extra, used only where the host check passes.

## PRs and stages

- [ ] **PR 1** (0.40; built 2026-12-30, acceptance on zenmemes.com pending): Stage 1 host check; Stage 2 rebuild reasons and counts. The rebuild log (`read_model_rebuilds.txt`) already exists.
- [ ] **PR 2** (0.60): Stage 3 no rebuild inside a write.
- [ ] **PR 3** (0.70): Stage 4 targeted updates for the paths that always rebuild.
- [ ] **PR 4** (0.80): Stage 5 spool for signed likes; Stage 6 pending display and late refusal.
- [ ] **PR 5** (1.30): Stage 7 signed posts; Stage 8 guest posts, browser posts and unsigned likes.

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
