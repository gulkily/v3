# Page serving checklist

Coordination record for re-architecting how v3 serves pages, after the page_timing measurements on zenmemes.com (2026-12-20/21). It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Direction approved in [page_serving Step 1](./page_serving/page_serving_step1_solution_assessment.md) (Options B + C, 2026-12-21). Approver: Ilya.

## Resume here

Next: page_serving Step 4 (items 1–2), not started; Step 3 approved 2026-12-21 on branch `plans/page-serving`. Items 3 and 4 become their own cycles starting at Step 3 under page_serving's approved Steps 1–2.

## Items

- [ ] **1. Renderer and template timing** — split `ht_render` and `template` into named steps so the rest is planned from numbers.
- [ ] **2. Fastmod tags when scores change** — merge derived tags once, not on every read-model connection (0.6–1.6 s per page today).
- [ ] **3. Never render while a visitor waits** — a miss gets the last copy or the live page; the fresh copy is made in the background (18 s high-traffic misses today).
- [ ] **4. Write-time publishing** — after each write the worker re-renders the public pages it affects; Apache serves them always; high-traffic mode and static publication become one path.
- [ ] **5. Device-first** — continues in the [device-first checklist](./device_first_checklist.md) (items 2b–4); taps after the first visit render on the device.

## Decisions so far

- 2026-12-21: Options B + C approved; slice order 1–5 as above.
- 2026-12-21 (Step 3 draft): page_serving builds items 1–2; items 3–4 split into their own cycles (Step 3's stage limit, and they depend on item 1's numbers). Approved with Step 3.
- Pending request (not yet approved): an item for the roughly 47 render-blocking scripts per page.
