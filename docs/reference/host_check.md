# Host check

What a host lets a request do after its response is out. Later parts of the write path ([checklist](../plans/write_path_checklist.md)) read this result before they rely on work after the response. Cron is the runner the site counts on; this check says what else is possible.

## Run it

- Command: `./v3 host check --url=https://zenmemes.com`. It goes through the web server, so it works from any machine, for any v3 site.
- Page: Tools → System status → Host → Check. The browser sends the same three requests.
- Saved result: `./v3 host status` in the checkout, or `GET /api/host_check`.

## What it reports

| Line | Meaning |
| --- | --- |
| `After-Response: yes` | A request can keep working after the visitor has the answer. |
| `Method` | `fastcgi_finish_request` (php-fpm), `flush` (the answer left when PHP flushed it), or `none`. |
| `Detail` | Why, in words. For `no`: the answer waited for the work, or the host stopped the request. |
| `Response-Ms` | How long the caller waited for the first answer. |
| `Detached-Worker` | `yes` when a command started with `proc_open` outlived the request. |
| `Cron`, `Cron-Last-Run` | The task worker's last run, from the task queue: `fresh`, `stale`, `running`, `failed`, `not_observed`. |
| `Php` | PHP version and how the web server runs it. |

## How it works

1. `GET /api/host_check?run=1` answers at once with a token. After the answer, the same request waits 2 seconds and writes a marker. It also starts one detached command that writes a second marker.
2. The caller measures how long step 1 took, waits, and sends `GET /api/host_check?token=<token>&elapsed=<milliseconds>`.
3. The site compares the markers with that time and saves the result in `state/private/host_check.txt` (`Key: value` lines).

An answer that took less than 1.5 seconds, with the marker written, means the work ran after the response. An answer that took 2 seconds means the host held the response until the work ended.

## Limits

- One run each 30 seconds for the whole site, so the address cannot be used to hold PHP processes.
- The address is public and answers before the read model and the members-only gate, like `/api/version`. The result holds no member data.
- The timing in step 2 comes from the caller. A caller that sends a false time gets a false result saved. Nothing depends on the result for correctness: a wrong `yes` only makes a request slower.
- A pass on the local server says nothing about a hosting company's web server. Run it against the real address.

Code: `src/ForumRewrite/Host/HostCheck.php`, `HostCheckClient.php`, `AfterResponse.php`; route in `Host/FrontController.php`. Tests: `tests/HostCheckTest.php`.
