> **Feature plan:** [Step 1](./time_format_step1_solution_assessment.md) · [Step 2](./time_format_step2_feature_description.md) · [Step 3](./time_format_step3_development_plan.md) · [Step 4](./time_format_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: railspike-effort / `v3/time_format` ([ledger](../effort_ledger/time_format.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.50**
Status: Step 2 written 2027-01-02; awaiting approval. Step 1 approved 2027-01-02 (Option B assumed), commit `8e9360c`.
Feedback item: none found in `docs/feedback/items/`.

# Step 2: Feature Description — Time format (12-hour or 24-hour)

Storage changes: none. The site default is in the site profile; the personal choice is in the browser.

## Problem

The site shows 12-hour and 24-hour times on different pages, and a reader cannot choose one.

## User stories

- As a reader, I want to choose 12-hour or 24-hour once, so that every time on the site has the form I read fastest.
- As an operator, I want to set the default for my site, so that new readers see the form my community uses.
- As an operator, I want a flag, so that I can turn the feature off if it has a fault.

## Core requirements

1. **Site default.** A site profile or site pack sets `browser`, `12` or `24`. A site that sets nothing gets `browser`. zenmemes.com is `24`.
2. **Personal choice.** Preferences has a "Time format" row: Browser default, 12-hour, 24-hour. Until the reader chooses, it shows the site default. A choice wins over the site default, in that browser only.
3. **Every time in the table below follows the result.**
4. **Final on first paint.** No time changes form after the page is drawn. The server sends the same HTML to every reader.
5. **One time is read.** A screen reader, a copy and a page search get only the form that is shown.

Also required: with `FORUM_TIME_FORMAT_ENABLED` off, every time and Preferences are as today.

## Which times follow the setting

| Time | Today | In Step 1 |
| --- | --- | --- |
| Messages: conversation, list | Browser's form | Yes |
| Events: board, thread, calendar day | 24-hour | Yes |
| Post time on hover | 24-hour | Yes |
| Photo taken time, on a post and in the composer | 12-hour; browser's form | On a post only |
| **Post bylines: "Oct 6, 2026 at 12:00 UTC"** | 24-hour | **No: found in Step 2** |
| Visit history; the paned reader's preview | Browser's form | No: found in Step 2 |

Post bylines are the largest addition. They come from one shared helper, and they are the time readers see most.

**These stay 24-hour:** tooltips with the exact UTC time of a post, access history, logs and other Tools records, `.txt` and API output, feeds, calendar exports, stored records. The composer's event time field is the browser's own control and follows the browser.

## Delivery scope

Work type: application change, in v3 only. Not included: changing the time zone of any time, date formats, a setting shared between devices.

## Completion boundary

- **Normal entry:** Tools, then Preferences.
- **End-to-end outcome:** on zenmemes.com a new reader sees 24-hour times. They choose 12-hour, and an event, a byline, a message and a photo all show 12-hour times.
- **Recovery:** if the browser cannot save the choice, the site default applies. If the browser cannot say which form it uses, or JavaScript is off, `browser` gives 24-hour.
- **Release condition:** merged and deployed, with that flow checked on zenmemes.com.

## Risks

1. **Both forms are in the HTML.** An agent that reads raw HTML sees "19:00" and "7:00 PM" together. Check first in Step 3: what the agent guides tell agents to read. Mitigation: the exact time stays in `datetime` where there is one, and `.txt` is unchanged.
2. **Pre-built pages keep an old default.** A change of flag or site default must reach them. Check first: how `FrontController` refreshes a page when a flag changes.
3. **Shared row helpers have a PHP and a browser version.** They must agree. The render definitions parity test covers this.
4. **Browsers differ.** `browser` must give the right form in Chrome, Firefox and Safari. Safari needs the maintainer's iPhone.

## Shared component inventory

- **Site default:** extend [`SiteProfileRegistry`](../../../src/ForumRewrite/SiteProfileRegistry.php) and [`SitePack`](../../../src/ForumRewrite/SitePack.php), as `calendarWeekStart` does.
- **Saved choice and pre-paint value:** extend [`BrowserRuntimeProfile`](../../../src/ForumRewrite/BrowserRuntimeProfile.php) and [`layout.php`](../../../templates/layout.php), as Message times does.
- **Preferences row:** reuse the select row in [`preferences.php`](../../../templates/pages/preferences.php) and [`preferences.js`](../../../public/assets/preferences.js).
- **Bylines:** extend `renderTimestampHtml` in [`TemplateRenderer`](../../../src/ForumRewrite/View/TemplateRenderer.php) and its twin in [`helpers.js`](../../../public/assets/render/helpers.js).
- **Events:** extend `eventTime` in [`Runtime.php`](../../../src/ForumRewrite/View/RenderDefinitions/Runtime.php), its twin, and [`calendar_day.php`](../../../templates/pages/calendar_day.php). `EventTimes::display` stays the source of the value.
- **Hover:** `data-time` in [`post_card.php`](../../../templates/partials/post_card.php) and [`thread_root_card.php`](../../../templates/partials/thread_root_card.php), drawn by [`content-interactions.css`](../../../public/assets/content-interactions.css).
- **Photos:** [`ImageReference`](../../../src/ForumRewrite/Images/ImageReference.php), [`image_prepare.js`](../../../public/assets/image_prepare.js).
- **Browser-drawn times:** [`message_time.js`](../../../public/assets/message_time.js), [`history.php`](../../../templates/pages/history.php), [`paned_activity_reader.js`](../../../public/assets/paned_activity_reader.js).
- **New:** one PHP function that writes both forms of a time, and one browser function that gives the chosen form. Six places format times separately today.

## Concepts touched

Extended: [site profile](../../concepts/site_profile.md), [message times setting](../../concepts/message_times_setting.md), [feature flags](../../concepts/feature_flags.md), [render definitions](../../concepts/render_definitions.md). New: time format setting.

## User flow

1. A reader opens zenmemes.com. An event says "at 19:00".
2. They open Preferences. Time format says 24-hour.
3. They choose 12-hour.
4. The event says "at 7:00 PM". Bylines, messages and photos match.

## Success criteria

- With nothing chosen, zenmemes.com shows 24-hour times in a browser set to US English.
- After 12-hour is chosen, no 24-hour time from the table is visible on the board, a thread, a calendar day, a conversation or Visit history. The same holds the other way.
- Midnight is "12:00 AM" and "00:00"; noon is "12:00 PM" and "12:00". An event range shows both ends in one form.
- Copied text and the accessibility tree hold each time once.
- No time changes after first paint on a reload, on a pre-built page too.
- With JavaScript off, zenmemes.com shows 24-hour times.
- With the flag off, the pages have today's times and no Preferences row.
- No page scrolls sideways at 390 px in any permitted theme.

## Questions

1. "Post bylines follow the setting too, and keep UTC: 'Oct 6, 2026 at 12:00 PM UTC'." Is this correct? Recommended: yes.
2. "Tooltips, logs and Tools records stay 24-hour." Is this acceptable? Recommended: yes; they are exact records.

## Study checkpoint

Step 2 handoff, 2027-01-02 UTC, single exposed Claude rater. Scope v1 from `8e9360c`; R1/P2. Projected total 0.40 → **0.50** (new understanding: bylines, Visit history, the paned reader and the composer's photo time were missing from the Step 1 table).

## Enhancement Requests

None since Step 1 approval.

*— Claude · 2027-01-02 UTC · Model: claude-opus-5-6*
