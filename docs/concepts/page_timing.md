# Page timing

Purpose: Find where a PHP page spent time before the first byte.

Scenario: Open a page, turn on the dialog’s π where available and compare a first visit with a repeat. The browser shows the source, first byte, server time, time outside PHP and when the document was ready. Steps below 1 ms stay out of the dialog. Inspect the HTML response’s `Server-Timing` header for tenths of a millisecond.

The Page timing flag (`FORUM_PAGE_TIMING_ENABLED`) controls reporting. PHP preserves any existing timing header. Responses with a reported total of at least 1,000 ms also appear in Tools → System status via `state/logs/slow_pages.txt`. Fast responses and direct Apache hits are absent from that list. A browser or service worker can reuse a previous response.

## Reading the durations

Use `total` for elapsed PHP time including startup. Compare steps at the same level. Adding them all counts some work twice.

| Step | What it covers |
| --- | --- |
| `template` | `tpl_page` covers page setup, content and partials. `tpl_layout` covers the surrounding layout. |
| `asset_hashes` | Time hashing files on the first lookup of each path. This overlaps other steps and can include work outside the template. |
| `fastmod_tags` | `fm_config` checks policy and loads configuration and any selected local model. `fm_candidates` reads scores. `fm_validate` checks current visible roots and merges labels. `fm_overlay` prepares temporary labels. Skipped stages are absent. |
| `read_model_check` | Includes database opening through `rm_metadata` on first use. The metadata check does not prepare labels. |
| `ht_render` | Parent time waiting for the [high-traffic renderer](high_traffic_mode.md), including process overhead. `ht_publish` is separate. |
| `hr_total` | Worker time through validation. Includes startup, source capture, input preparation, HTML, asset preparation and final checks. `hr_html` contains the application steps with the same `hr_` prefix. `hr_assets` includes checking, copying and verifying referenced assets. |

The first reader needing [effective tags](effective_tags.md) triggers `fastmod_tags`. If no reader requests them, that step is absent even when tagging is enabled. Cache hits have no new worker steps. A missing or incomplete worker report leaves the parent measurements available. Durations contain no score values, candidate counts or identifiers.

Sources: [request timer](../../src/ForumRewrite/Support/RequestTiming.php), [π display](../../public/assets/page_timing.js), [worker](../../src/ForumRewrite/Host/SharedRenderWorker.php), [Fastmod reader](../../src/ForumRewrite/Scoring/FastmodMetaRead.php).
