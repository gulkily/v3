/*
 * The browser's half of the render definitions (render_definitions cycle): the runtime `rd` that
 * compiled definitions (definitions.js) call, and the helper twins of TemplateRenderer and
 * ForumRewrite\View\RenderDefinitions\Runtime. Each twin must give the same HTML as its PHP original;
 * RenderDefinitionsParityTest checks them. Change both together.
 *
 * Usage: var h = forumRender.helpers({ now: unixSeconds, layerActive: bool, pendingChipApproval: bool });
 *        var html = forumRender.definitions.thread_row({ thread: row, pieces: {...} }, h);
 *
 * Plain ES5, like the compiled definitions.
 */
(function (root) {
  "use strict";
  root.forumRender = root.forumRender || {};

  var MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

  function isObject(value) {
    return value !== null && typeof value === "object";
  }

  var rd = {
    /** PHP's (bool): null, false, 0, "", "0" and empty arrays are false. */
    truthy: function (value) {
      if (value === null || value === undefined || value === false || value === 0 || value === "" || value === "0") return false;
      if (Array.isArray(value)) return value.length > 0;
      if (isObject(value)) return Object.keys(value).length > 0;
      return true;
    },
    /** PHP's string cast for output: null and false are "", true is "1". */
    s: function (value) {
      if (value === null || value === undefined || value === false) return "";
      if (value === true) return "1";
      if (isObject(value)) return "";
      return String(value);
    },
    /** htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') */
    e: function (value) {
      return rd.s(value)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
    },
    /** PHP's (int). */
    int: function (value) {
      if (value === true) return 1;
      if (typeof value === "number") return isFinite(value) ? Math.trunc(value) : 0;
      if (typeof value === "string") {
        var match = /^[ \t\n\r\v\f]*([+-]?\d+)/.exec(value);
        return match ? parseInt(match[1], 10) : 0;
      }
      return 0;
    },
    /** PHP's trim() with its default characters. */
    trim: function (value) {
      return rd.s(value).replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, "");
    },
    isArray: function (value) {
      return Array.isArray(value) || (isObject(value) && !(value instanceof Date));
    },
    /** in_array($value, $list, true) */
    contains: function (list, value) {
      return rd.list(list).indexOf(value) !== -1;
    },
    /** rawurlencode(): like encodeURIComponent, but also encodes ! ' ( ) *. */
    rawurlencode: function (value) {
      return encodeURIComponent(rd.s(value)).replace(/[!'()*]/g, function (character) {
        return "%" + character.charCodeAt(0).toString(16).toUpperCase();
      });
    },
    /** $value['a']['b'] ?? null */
    get: function (value) {
      for (var i = 1; i < arguments.length; i++) {
        if (!isObject(value) || !Object.prototype.hasOwnProperty.call(value, arguments[i])) return null;
        value = value[arguments[i]];
      }
      return value === undefined ? null : value;
    },
    /** (array) $value, as a list of its values. */
    list: function (value) {
      if (value === null || value === undefined) return [];
      if (Array.isArray(value)) return value;
      if (isObject(value)) return Object.keys(value).map(function (key) { return value[key]; });
      return [value];
    },
    /** array_merge($data, $partialData) for an include. */
    merge: function (data, extra) {
      var merged = {};
      Object.keys(data || {}).forEach(function (key) { merged[key] = data[key]; });
      Object.keys(extra || {}).forEach(function (key) { merged[key] = extra[key]; });
      return merged;
    },
    /** server('key', ...): the value the server computed for this row. */
    piece: function (data, key) {
      var pieces = data && data.pieces;
      return isObject(pieces) && Object.prototype.hasOwnProperty.call(pieces, key) ? pieces[key] : null;
    },
    /** $a ?? $b */
    coalesce: function (first, second) {
      return first === null || first === undefined ? (second === undefined ? null : second) : first;
    },
    /** strtolower(): ASCII letters only, as PHP 8 does. */
    lower: function (value) {
      return rd.s(value).replace(/[A-Z]/g, function (letter) { return letter.toLowerCase(); });
    }
  };

  /** new DateTimeImmutable($value) for the ISO 8601 times the read model stores; null when unreadable. */
  function parseTime(value) {
    if (!/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)?(?:Z|[+-]\d{2}:?\d{2})?$/.test(value)) return null;
    var normalized = value.replace(" ", "T").replace(/([+-]\d{2})(\d{2})$/, "$1:$2");
    if (/^\d{4}-\d{2}-\d{2}$/.test(normalized)) normalized += "T00:00:00Z";
    else if (!/(?:Z|[+-]\d{2}:\d{2})$/.test(normalized)) normalized += "Z";
    var time = Date.parse(normalized);
    return isNaN(time) ? null : new Date(time);
  }

  function pad(number) {
    return (number < 10 ? "0" : "") + number;
  }

  /** TemplateRenderer::formatFriendlyTimestamp: "Mar 3, 2024 at 12:00 UTC". */
  function friendlyTimestamp(value) {
    value = rd.trim(value);
    if (value === "") return "";
    var date = parseTime(value);
    if (!date) return value;
    return MONTHS[date.getUTCMonth()] + " " + date.getUTCDate() + ", " + date.getUTCFullYear()
      + " at " + pad(date.getUTCHours()) + ":" + pad(date.getUTCMinutes()) + " UTC";
  }

  var PORTED_SITES = [
    [/^https:\/\/news\.ycombinator\.com\/item\?id=[1-9][0-9]{0,11}$/, "Hacker News"],
    [/^https:\/\/lobste\.rs\/[sc]\/[a-z0-9]{1,12}$/, "Lobsters"]
  ];

  /** PortedSource::siteLabel */
  function portedSiteLabel(from) {
    for (var i = 0; i < PORTED_SITES.length; i++) {
      if (PORTED_SITES[i][0].test(from)) return PORTED_SITES[i][1];
    }
    return null;
  }

  root.forumRender.rd = rd;

  /**
   * The helper twins, bound to a context: now (Unix seconds; the server's time()), layerActive
   * (LayerSetting::active()) and pendingChipApproval (FORUM_PENDING_CHIP_APPROVAL_ENABLED).
   */
  root.forumRender.helpers = function (context) {
    context = context || {};
    var now = typeof context.now === "number" ? context.now : Math.floor(Date.now() / 1000);
    var currentYear = new Date(now * 1000).getUTCFullYear();

    function authorIsPending(record) {
      return rd.int(record.attribution_counted === undefined || record.attribution_counted === null ? 1 : record.attribution_counted) !== 0
        && rd.s(record.ported_from) === ""
        && rd.trim(record.author_profile_slug) !== ""
        && !(rd.int(record.author_is_approved) === 1 && rd.trim(record.author_username_token) !== "");
    }

    function pendingChip(record) {
      var chip = '<span class="chip chip--pending">Pending</span>';
      if (!context.pendingChipApproval) return chip;
      var slug = rd.trim(record.author_profile_slug);
      var label = rd.trim(record.author_label);
      return '<a class="pending-chip" href="/profiles/' + rd.e(slug) + '" data-pending-profile="' + rd.e(slug)
        + '" data-pending-username="' + rd.e(label) + '">' + chip + "</a>";
    }

    /** TemplateRenderer::renderAuthorHtml */
    function author(record, forteTarget, withPendingChip) {
      if (withPendingChip === undefined) withPendingChip = true;
      var label = rd.trim(record.author_label);
      if (label === "") label = "guest";
      var portedFrom = rd.s(record.ported_from);
      var site = portedFrom !== "" ? portedSiteLabel(portedFrom) : null;
      var suffix = " on " + site;
      if (site !== null && label.length >= suffix.length && label.slice(-suffix.length) === suffix) {
        return '<span class="ported-author">' + rd.e(label.slice(0, -suffix.length)) + ' on <a href="' + rd.e(portedFrom)
          + '" rel="nofollow noopener">' + rd.e(site) + "</a></span>";
      }
      if (rd.int(record.attribution_counted === undefined || record.attribution_counted === null ? 1 : record.attribution_counted) === 0) {
        return rd.e(label) + ' <span class="meta">(unsigned)</span>';
      }
      var slug = rd.trim(record.author_profile_slug);
      var token = rd.trim(record.author_username_token);
      var approved = rd.int(record.author_is_approved) === 1;
      if (slug === "") return rd.e(label);
      var profilesBase = forteTarget ? "/forte/profiles/" : "/profiles/";
      var userBase = forteTarget ? "/forte/user/" : "/user/";
      var summaryAttrs = forteTarget ? ' data-forte-author-link data-profile-slug="' + rd.e(slug) + '"' : "";
      if (approved && token !== "") {
        return '<a href="' + userBase + rd.e(token) + '"' + summaryAttrs + ">" + rd.e(label) + "</a>";
      }
      var link = '<a href="' + profilesBase + rd.e(slug) + '"' + summaryAttrs + ">" + rd.e(label) + "</a>";
      return withPendingChip ? link + " " + pendingChip(record) : link;
    }

    function portedTime(record) {
      var at = rd.s(record.ported_created_at);
      return at !== "" && rd.s(record.ported_from) !== "" ? at : null;
    }

    function recordTime(record, field) {
      var ported = portedTime(record);
      if (ported !== null) return ported;
      var value = record[field];
      return value === undefined || value === null ? "" : rd.s(value);
    }

    /** TemplateRenderer::renderShortDateHtml */
    function shortDate(timestamp) {
      var value = rd.trim(timestamp);
      if (value === "") return "";
      var date = parseTime(value);
      if (!date) return rd.e(value);
      var short = MONTHS[date.getUTCMonth()] + " " + date.getUTCDate() + (date.getUTCFullYear() === currentYear ? "" : ", " + date.getUTCFullYear());
      return '<time datetime="' + rd.e(value) + '" title="' + rd.e(friendlyTimestamp(value)) + '">' + rd.e(short) + "</time>";
    }

    /** TemplateRenderer::renderTimestampHtml */
    function timestamp(value) {
      value = rd.trim(value);
      if (value === "") return "";
      return '<time datetime="' + rd.e(value) + '">' + rd.e(friendlyTimestamp(value)) + "</time>";
    }

    return {
      /** TemplateRenderer::heatLevel */
      heat: function (value, replyCount) {
        value = rd.trim(value);
        if (value === "") return 1;
        var date = parseTime(value);
        if (!date) return 1;
        var age = Math.max(0, now - Math.floor(date.getTime() / 1000));
        var buckets = [[8, 3600], [7, 6 * 3600], [6, 24 * 3600], [5, 3 * 86400], [4, 7 * 86400], [3, 30 * 86400], [2, 90 * 86400]];
        var level = 1;
        for (var i = 0; i < buckets.length; i++) {
          if (age <= buckets[i][1]) {
            level = buckets[i][0];
            break;
          }
        }
        replyCount = rd.int(replyCount);
        if (replyCount >= 10) level += 2;
        else if (replyCount >= 3) level += 1;
        return Math.min(8, level);
      },
      shortDate: shortDate,
      /** TemplateRenderer::renderRelativeTimestampHtml: "3 hours ago", or the date past a week, with the full time as its title. */
      relativeTimestamp: function (timestamp) {
        var value = rd.trim(timestamp);
        if (value === "") return "";
        var date = parseTime(value);
        var text = value;
        if (date) {
          var age = Math.max(0, now - Math.floor(date.getTime() / 1000));
          var units = [[7 * 86400, 0, ""], [86400, 86400, "day"], [3600, 3600, "hour"], [60, 60, "minute"]];
          text = "just now";
          if (age >= units[0][0]) {
            text = MONTHS[date.getUTCMonth()] + " " + date.getUTCDate() + ", " + date.getUTCFullYear();
          } else {
            for (var i = 1; i < units.length; i++) {
              if (age >= units[i][0]) {
                var count = Math.floor(age / units[i][1]);
                text = count + " " + units[i][2] + (count === 1 ? "" : "s") + " ago";
                break;
              }
            }
          }
        }
        return '<time datetime="' + rd.e(value) + '" title="' + rd.e(friendlyTimestamp(value)) + '">' + rd.e(text) + "</time>";
      },
      /** TemplateRenderer's $authorWithoutChip: the author, linked, with no pending chip (Recent rows). */
      authorPlain: function (record) {
        return author(record || {}, false, false);
      },
      /** TemplateRenderer::renderRowMeta */
      rowMeta: function (record, field, withAuthor) {
        if (field === undefined) field = "created_at";
        if (withAuthor === undefined) withAuthor = true;
        var parts = withAuthor ? [author(record, false, false)] : [];
        var date = shortDate(recordTime(record, field));
        if (date !== "") parts.push(date);
        return parts.join(" · ") + (authorIsPending(record) ? " " + pendingChip(record) : "");
      },
      /** TemplateRenderer::renderContentMeta */
      contentMeta: function (record, field, label) {
        if (field === undefined) field = "created_at";
        if (label === undefined) label = "Posted";
        var prefix = rd.trim(label);
        var lead = (prefix !== "" ? prefix + " " : "") + "by " + author(record, false, true);
        var time = timestamp(recordTime(record, field));
        return time !== "" ? lead + " on " + time : lead;
      },
      /** PostHashtags::renderLabels */
      renderLabels: function (labels) {
        return rd.list(labels).map(function (label) {
          return '<a href="/tags/' + rd.rawurlencode(rd.lower(label)) + '">' + rd.e(label) + "</a>";
        }).join(", ");
      },
      /** Runtime::eventTime: EventTimes::display (start–end) on the thread page, else the start time. */
      eventTime: function (thread, range) {
        thread = thread || {};
        var start = rd.s(rd.get(thread, "event_time"));
        if (!rd.truthy(range)) return start;
        var end = rd.s(rd.get(thread, "event_end_time"));
        return start !== "" && end !== "" ? start + "–" + end : start;
      },
      /** Runtime::isHttp */
      isHttp: function (link) {
        return /^https?:\/\//i.test(rd.s(link));
      },
      /** Runtime::moreTags */
      moreTags: function (thread) {
        var seen = [];
        rd.list(rd.get(thread, "board_tags")).concat(rd.list(rd.get(thread, "thread_labels"))).forEach(function (tag) {
          if (typeof tag === "string" && tag !== "" && tag !== "general" && tag !== "identity" && seen.indexOf(tag) === -1) seen.push(tag);
        });
        return seen;
      },
      /** Runtime::pledgeStatusLabel */
      pledgeStatusLabel: function (status) {
        status = rd.s(status);
        return status === "complete" ? "Complete" : status === "goal_reached" ? "Goal reached" : "";
      },
      /** LayerSetting::active() */
      layerActive: function () {
        return context.layerActive === true;
      }
    };
  };
})(typeof window !== "undefined" ? window : globalThis);
