/* Generated from templates/definitions/*.html by ./v3 render-definitions. Edit the definitions, not this file. */
(function (root) {
  "use strict";
  root.forumRender = root.forumRender || {};
  var defs = root.forumRender.definitions = {};

  defs.event_block = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    var l_eventDate = rd.get(v, "eventDate");
    var l_eventEndDate = rd.get(v, "eventEndDate");
    var l_eventTime = rd.get(v, "eventTime");
    var l_eventLocation = rd.get(v, "eventLocation");
    var l_eventLink = rd.get(v, "eventLink");
    var l_eventWhen = rd.get(v, "eventWhen");
    l_eventDate = rd.s(rd.get(v, "thread", "event_date"));
    l_eventEndDate = rd.s(rd.get(v, "thread", "event_end_date"));
    l_eventTime = h.eventTime(rd.get(v, "thread"), rd.get(v, "showEventTimeRange"));
    l_eventLocation = rd.s(rd.get(v, "thread", "event_location"));
    l_eventLink = rd.s(rd.get(v, "thread", "event_link"));
    l_eventWhen = "";
    if (rd.truthy(rd.get(v, "eventWhenEnabled"))) {
      l_eventWhen = rd.s(rd.get(v, "thread", "event_when"));
    }
    if ((rd.truthy(rd.get(v, "eventSupportEnabled")) && (l_eventDate !== ""))) {
      out += "<p class=\"event-block\" data-event-block>\n  <span class=\"event-block__date\">📅 ";
      out += rd.e(l_eventDate);
      if ((l_eventEndDate !== "")) {
        out += " – ";
        out += rd.e(l_eventEndDate);
      }
      if ((l_eventTime !== "")) {
        out += " at ";
        out += rd.e(l_eventTime);
      }
      out += "</span>\n";
      if ((l_eventWhen !== "")) {
        out += "  <span class=\"event-block__when\"> · “";
        out += rd.e(l_eventWhen);
        out += "”</span>\n";
      }
      if ((l_eventLocation !== "")) {
        out += "  <span class=\"event-block__location\"> · ";
        out += rd.e(l_eventLocation);
        out += "</span>\n";
      }
      if (rd.truthy(h.isHttp(l_eventLink))) {
        out += "  <span class=\"event-block__link\"> · <a href=\"";
        out += rd.e(l_eventLink);
        out += "\">";
        out += rd.e(l_eventLink);
        out += "</a></span>\n";
      } else if ((l_eventLink !== "")) {
        out += "  <span class=\"event-block__link\"> · ";
        out += rd.e(l_eventLink);
        out += "</span>\n";
      }
      out += "</p>\n";
    }
    return out;
  };

  defs.row_thumbnail = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    out += "<a class=\"thread-row__thumb\" href=\"";
    out += rd.e(rd.get(v, "href"));
    out += "\" tabindex=\"-1\" aria-hidden=\"true\"><img src=\"";
    out += rd.e(rd.get(v, "thumbnail", "src"));
    out += "\"";
    if ((rd.get(v, "thumbnail", "srcset") !== null)) {
      out += " srcset=\"";
      out += rd.e(rd.get(v, "thumbnail", "srcset"));
      out += "\"";
    }
    out += " alt=\"\" width=\"";
    out += rd.s(rd.int(rd.get(v, "thumbnail", "width")));
    out += "\" height=\"";
    out += rd.s(rd.int(rd.get(v, "thumbnail", "height")));
    out += "\" loading=\"lazy\" decoding=\"async\"></a>\n";
    return out;
  };

  defs.thread_more_line = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    var l_tags = rd.get(v, "tags");
    var l_tag = rd.get(v, "tag");
    if (rd.truthy(h.layerActive())) {
      l_tags = h.moreTags(rd.get(v, "thread"));
      out += "  <p class=\"meta thread-row__more layer-advanced\">";
      var list1 = rd.list(l_tags);
      for (var i1 = 0; i1 < list1.length; i1++) {
        l_tag = list1[i1];
        out += "<a href=\"/tags/";
        out += rd.e(rd.rawurlencode(l_tag));
        out += "\">#";
        out += rd.e(l_tag);
        out += "</a> ";
      }
      if (rd.truthy(l_tags)) {
        out += "· ";
      }
      out += "last active ";
      out += rd.s(h.shortDate(rd.s(rd.coalesce(rd.get(v, "thread", "last_activity_at"), rd.get(v, "thread", "root_post_created_at")))));
      out += " · score ";
      out += rd.s(rd.int(rd.get(v, "thread", "score_total")));
      out += "</p>\n";
    }
    return out;
  };
})(typeof window !== "undefined" ? window : globalThis);
