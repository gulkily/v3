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
      out += "<p class=\"event-block\" data-event-block>\n  <span class=\"event-block__date\">";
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

  defs.forte_row = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    out += "<a class=\"paned-list-row";
    if (rd.truthy(rd.get(v, "selected"))) {
      out += " paned-list-row--selected";
    }
    out += "\" href=\"";
    out += rd.e(rd.get(v, "href"));
    out += "\" data-paned-thread-id=\"";
    out += rd.e(rd.get(v, "row", "id"));
    out += "\" data-paned-thread-tags=\"";
    out += rd.e(rd.get(v, "tagList"));
    out += "\" role=\"option\" aria-selected=\"";
    if (rd.truthy(rd.get(v, "selected"))) {
      out += "true";
    } else {
      out += "false";
    }
    out += "\" tabindex=\"";
    if (rd.truthy(rd.get(v, "tabStop"))) {
      out += "0";
    } else {
      out += "-1";
    }
    out += "\"";
    if (rd.truthy(rd.get(v, "setSize"))) {
      out += " aria-posinset=\"";
      out += rd.s(rd.int(rd.get(v, "position")));
      out += "\" aria-setsize=\"";
      out += rd.s(rd.int(rd.get(v, "setSize")));
      out += "\"";
    }
    out += "><span class=\"paned-list-subject\">";
    out += rd.e(rd.get(v, "row", "title"));
    out += "</span><span class=\"paned-list-from\">";
    out += rd.e(rd.get(v, "row", "author"));
    out += "</span><span class=\"paned-list-date\">";
    out += rd.s(h.relativeTimestamp(rd.get(v, "row", "date")));
    out += "</span><span class=\"paned-list-replies\">";
    out += rd.s(rd.int(rd.get(v, "row", "replies")));
    out += "</span><span class=\"paned-list-score\">";
    out += rd.s(rd.int(rd.get(v, "row", "score")));
    out += "</span></a>\n";
    return out;
  };

  defs.recent_entry = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    var l_isReply = rd.get(v, "isReply");
    var l_continues = rd.get(v, "continues");
    var l_threadHref = rd.get(v, "threadHref");
    var l_thumbnail = rd.get(v, "thumbnail");
    var l_showExcerpt = rd.get(v, "showExcerpt");
    l_isReply = rd.get(v, "item", "is_reply");
    l_continues = rd.get(v, "item", "continues_thread");
    l_threadHref = rd.get(v, "item", "thread_href");
    l_thumbnail = rd.get(v, "item", "thumbnail");
    l_showExcerpt = ((!rd.truthy(l_isReply) && (rd.get(v, "item", "excerpt") !== "")) && (rd.get(v, "item", "excerpt") !== rd.get(v, "item", "context_title")));
    out += "<article id=\"post-";
    out += rd.e(rd.get(v, "item", "post_id"));
    out += "\" class=\"thread-row recent-entry";
    if ((l_thumbnail !== null)) {
      out += " thread-row--thumb";
    }
    out += "\" data-post-id=\"";
    out += rd.e(rd.get(v, "item", "post_id"));
    out += "\" data-heat=\"";
    out += rd.s(h.heat(rd.get(v, "item", "created_at")));
    out += "\" data-kind=\"";
    if (rd.truthy(l_isReply)) {
      out += "reply";
    } else {
      out += "thread";
    }
    out += "\"";
    if (rd.truthy(l_continues)) {
      out += " data-continues";
    }
    out += ">\n";
    if ((l_thumbnail !== null)) {
      out += "  ";
      out += defs.row_thumbnail(rd.merge(v, {"thumbnail": l_thumbnail, "href": rd.get(v, "item", "href")}), h);
    }
    if (rd.truthy(l_isReply)) {
      out += "  <p class=\"meta thread-row__meta recent-entry__context\">";
      out += rd.s(h.authorPlain(rd.get(v, "item")));
      out += " replied";
      if ((l_threadHref === null)) {
        out += " in ";
        out += rd.e(rd.get(v, "item", "context_title"));
      } else if (!rd.truthy(l_continues)) {
        out += " in <a class=\"recent-entry__thread\" href=\"";
        out += rd.e(l_threadHref);
        out += "\">";
        out += rd.e(rd.get(v, "item", "context_title"));
        out += "</a>";
      }
      out += " · ";
      out += rd.s(h.rowMeta(rd.get(v, "item"), "created_at", false));
      out += "</p>\n  <p class=\"recent-entry__text\"><a href=\"";
      out += rd.e(rd.get(v, "item", "href"));
      out += "\">";
      if ((rd.s(rd.get(v, "item", "excerpt")) !== "")) {
        out += rd.e(rd.get(v, "item", "excerpt"));
      } else {
        out += "Post";
      }
      out += "</a></p>\n";
    } else {
      out += "  <p class=\"meta thread-row__meta recent-entry__context\">";
      out += rd.s(h.authorPlain(rd.get(v, "item")));
      out += " started a thread · ";
      out += rd.s(h.rowMeta(rd.get(v, "item"), "created_at", false));
      out += "</p>\n  <h3 class=\"thread-row__title\"><a href=\"";
      out += rd.e(rd.get(v, "item", "href"));
      out += "\">";
      out += rd.e(rd.get(v, "item", "context_title"));
      out += "</a></h3>\n";
      if (rd.truthy(l_showExcerpt)) {
        out += "  <p class=\"thread-row__excerpt\">";
        out += rd.e(rd.get(v, "item", "excerpt"));
        out += "</p>\n";
      }
    }
    out += "</article>\n";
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

  defs.thread_card = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    var l_subject = rd.get(v, "subject");
    var l_showFullText = rd.get(v, "showFullText");
    var l_isPinned = rd.get(v, "isPinned");
    var l_previewHasEmbed = rd.get(v, "previewHasEmbed");
    var l_previewDuplicatesTitle = rd.get(v, "previewDuplicatesTitle");
    l_subject = rd.piece(v, "title");
    l_showFullText = (rd.truthy(rd.get(v, "fullText")) && (rd.get(v, "thread", "root_post_body") !== null));
    l_isPinned = (rd.truthy(rd.get(v, "showPinnedMarker")) && rd.truthy(rd.contains(rd.get(v, "thread", "thread_labels"), "pinned")));
    l_previewHasEmbed = rd.piece(v, "preview_has_embed");
    l_previewDuplicatesTitle = ((rd.trim(rd.get(v, "thread", "body_preview")) === rd.trim(l_subject)) && !rd.truthy(l_previewHasEmbed));
    out += "<article id=\"post-";
    out += rd.e(rd.get(v, "thread", "root_post_id"));
    out += "\" class=\"card thread-card\" data-heat=\"";
    out += rd.s(h.heat(rd.get(v, "thread", "last_activity_at"), rd.int(rd.get(v, "thread", "reply_count"))));
    out += "\">\n  <h2><a href=\"/threads/";
    out += rd.e(rd.get(v, "thread", "root_post_id"));
    out += "\">";
    out += rd.e(l_subject);
    out += "</a>";
    if (rd.truthy(l_isPinned)) {
      out += " <span class=\"pinned-thread-marker\">Pinned</span>";
    }
    out += "</h2>\n";
    out += rd.s(rd.piece(v, "warm_beacon"));
    out += "  <p class=\"meta\">";
    out += rd.s(h.contentMeta(rd.get(v, "thread"), "root_post_created_at", ""));
    out += "</p>\n";
    out += defs.event_block(rd.merge(v, {}), h);
    if ((rd.truthy(rd.get(v, "showLabels")) && rd.truthy(rd.get(v, "thread", "thread_labels")))) {
      out += "  <p class=\"meta\">Labels: ";
      out += rd.s(h.renderLabels(rd.get(v, "thread", "thread_labels")));
      out += "</p>\n";
    }
    if ((rd.truthy(l_showFullText) && (rd.get(v, "thread", "retracted_at") === null))) {
      out += "  <div class=\"body thread-card__body";
      if (rd.truthy(rd.piece(v, "full_text_markdown"))) {
        out += " post-markdown";
      }
      out += "\">";
      out += rd.s(rd.piece(v, "full_text"));
      out += "</div>\n";
    } else if ((!rd.truthy(l_previewDuplicatesTitle) && (rd.get(v, "thread", "retracted_at") === null))) {
      if (rd.truthy(l_previewHasEmbed)) {
        out += "  <div class=\"thread-card__preview\">";
        out += rd.s(rd.piece(v, "preview"));
        out += "</div>\n";
      } else {
        out += "  <p class=\"thread-card__preview\">";
        out += rd.s(rd.piece(v, "preview"));
        out += "</p>\n";
      }
    }
    if ((rd.int(rd.get(v, "thread", "reply_count")) > 0)) {
      out += "  <p class=\"meta\">";
      out += rd.s(rd.int(rd.get(v, "thread", "reply_count")));
      out += " ";
      if ((rd.int(rd.get(v, "thread", "reply_count")) === 1)) {
        out += "reply";
      } else {
        out += "replies";
      }
      out += "</p>\n";
    }
    if (rd.truthy(rd.get(v, "rowMoreLine"))) {
      out += defs.thread_more_line(rd.merge(v, {"thread": rd.get(v, "thread")}), h);
    }
    out += "</article>\n";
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

  defs.thread_row = function (v, h) {
    var rd = root.forumRender.rd;
    var out = "";
    var l_subject = rd.get(v, "subject");
    var l_replyCount = rd.get(v, "replyCount");
    var l_excerpt = rd.get(v, "excerpt");
    var l_showExcerpt = rd.get(v, "showExcerpt");
    var l_thumbnail = rd.get(v, "thumbnail");
    var l_pledgeCampaign = rd.get(v, "pledgeCampaign");
    var l_statusLabel = rd.get(v, "statusLabel");
    l_subject = rd.piece(v, "title");
    l_replyCount = rd.int(rd.get(v, "thread", "reply_count"));
    l_excerpt = rd.piece(v, "excerpt");
    l_showExcerpt = (((l_excerpt !== "") && (l_excerpt !== rd.trim(l_subject))) && (rd.get(v, "thread", "retracted_at") === null));
    l_thumbnail = rd.get(v, "thread", "thumbnail");
    out += "<article id=\"post-";
    out += rd.e(rd.get(v, "thread", "root_post_id"));
    out += "\" class=\"thread-row";
    if ((l_thumbnail !== null)) {
      out += " thread-row--thumb";
    }
    out += "\" data-heat=\"";
    out += rd.s(h.heat(rd.get(v, "thread", "last_activity_at"), l_replyCount));
    out += "\">\n";
    if ((l_thumbnail !== null)) {
      out += "  ";
      out += defs.row_thumbnail(rd.merge(v, {"thumbnail": l_thumbnail, "href": (rd.s("/threads/") + rd.s(rd.get(v, "thread", "root_post_id")))}), h);
    }
    out += "  <h3 class=\"thread-row__title\"><a href=\"/threads/";
    out += rd.e(rd.get(v, "thread", "root_post_id"));
    out += "\">";
    out += rd.e(l_subject);
    out += "</a></h3>\n";
    l_pledgeCampaign = rd.get(v, "thread", "pledge_campaign");
    if (rd.truthy(rd.isArray(l_pledgeCampaign))) {
      l_statusLabel = h.pledgeStatusLabel(rd.get(l_pledgeCampaign, "status"));
      out += "  <p class=\"meta thread-row__pledge\" data-pledge-row data-pledge-status=\"";
      out += rd.e(rd.s(rd.get(l_pledgeCampaign, "status")));
      out += "\"><strong>";
      out += rd.e(rd.get(l_pledgeCampaign, "pledged"));
      out += "</strong> / ";
      out += rd.e(rd.get(l_pledgeCampaign, "goal"));
      if ((rd.get(l_pledgeCampaign, "unit") !== "")) {
        out += " ";
        out += rd.e(rd.get(l_pledgeCampaign, "unit"));
      }
      if ((l_statusLabel !== "")) {
        out += " <span class=\"pledge-status\">";
        out += rd.e(l_statusLabel);
        out += "</span>";
      }
      out += "</p>\n";
    }
    if (!rd.truthy(rd.get(v, "rowBare"))) {
      out += "  <p class=\"thread-row__count\">";
      if ((l_replyCount > 0)) {
        out += "<span class=\"thread-row__count-number\">";
        out += rd.s(l_replyCount);
        out += "</span> <span class=\"thread-row__count-label\">";
        if ((l_replyCount === 1)) {
          out += "reply";
        } else {
          out += "replies";
        }
        out += "</span>";
      }
      out += "</p>\n";
    }
    if (rd.truthy(l_showExcerpt)) {
      out += "  <p class=\"thread-row__excerpt\">";
      out += rd.e(l_excerpt);
      out += "</p>\n";
    }
    out += "  <p class=\"meta thread-row__meta\">";
    out += rd.s(h.rowMeta(rd.get(v, "thread"), "root_post_created_at", !rd.truthy(rd.get(v, "rowBare"))));
    out += "</p>\n";
    if (rd.truthy(rd.get(v, "rowMoreLine"))) {
      out += defs.thread_more_line(rd.merge(v, {"thread": rd.get(v, "thread")}), h);
    }
    if ((rd.get(v, "rowAdvancedSource") !== null)) {
      out += "  <p class=\"meta music-source layer-advanced\">";
      out += rd.e(rd.s(rd.get(v, "thread", "author_label")));
      if ((rd.get(v, "rowAdvancedSource") !== "")) {
        out += " · <a href=\"";
        out += rd.e(rd.get(v, "rowAdvancedSource"));
        out += "\" rel=\"noopener noreferrer\">";
        out += rd.e(rd.get(v, "rowAdvancedSource"));
        out += "</a>";
      }
      out += "</p>\n";
    }
    if ((rd.s(rd.get(v, "rowPlayer")) !== "")) {
      out += "  <div class=\"thread-row__player\">";
      out += rd.s(rd.get(v, "rowPlayer"));
      out += rd.s(rd.piece(v, "warm_beacon"));
      out += "</div>\n";
    }
    if ((rd.s(rd.get(v, "rowAction")) !== "")) {
      out += "  <div class=\"thread-row__action\">";
      out += rd.s(rd.get(v, "rowAction"));
      out += "</div>\n";
    }
    out += defs.event_block(rd.merge(v, {}), h);
    out += "</article>\n";
    return out;
  };
})(typeof window !== "undefined" ? window : globalThis);
