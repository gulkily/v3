(function () {
  "use strict";

  function clearSnapshotNode(node) {
    while (node && node.firstChild) node.removeChild(node.firstChild);
  }

  function escapeHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  // Mirrors ImageReference::photoDisplay.
  function photoDisplay(label, value) {
    var taken = label === "Taken" && /^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):\d\d(?:[+-]\d\d:\d\d)?$/.exec(value);
    if (taken) {
      var months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
      var hour = Number(taken[4]), month = months[Number(taken[2]) - 1];
      if (month && hour < 24) return month + " " + Number(taken[3]) + ", " + taken[1] + ", " + ((hour + 11) % 12 + 1) + ":" + taken[5] + " " + (hour < 12 ? "AM" : "PM");
    }
    var place = label === "Location" && /^(-?\d{1,2}\.\d+) (-?\d{1,3}\.\d+)$/.exec(value);
    if (place && Math.abs(place[1]) <= 90 && Math.abs(place[2]) <= 180) {
      var lat = Number(place[1]), lon = Number(place[2]);
      return Math.abs(lat).toFixed(4) + "° " + (lat < 0 ? "S" : "N") + ", " + Math.abs(lon).toFixed(4) + "° " + (lon < 0 ? "W" : "E");
    }
    return value;
  }

  // Offline images (offline_images): the names (sha256) of the image copies saved on this device.
  // The service worker answers /offline/image/<sha256> from its images cache. Read before the first
  // draw, so a page never changes after it is painted. Empty: every image keeps its text line.
  var savedImages = {};
  function setSavedImages(names) {
    savedImages = {};
    (names || []).forEach(function (name) { savedImages[name] = true; });
  }
  function savedImageHtml(sha, width, height, description) {
    var alt = "";
    try { alt = description ? decodeURIComponent(description) : ""; } catch (error) { alt = ""; }
    // Mirrors MediaEmbedRenderer's post image, without the link to the original: that needs a connection.
    return '<span class="post-image" data-image-reference="' + sha + '"><img src="/offline/image/' + sha + '" alt="' + escapeHtml(alt)
      + '" width="' + Number(width) + '" height="' + Number(height) + '" style="max-width:100%;height:auto">'
      + '<span class="meta">' + escapeHtml(alt) + '</span></span>';
  }

  // What the `row_thumbnail` render definition reads, for a saved image; null when it is not on this device.
  function savedThumbnail(sha) {
    return sha && savedImages[sha] ? { src: "/offline/image/" + sha, srcset: null, width: 72, height: 72 } : null;
  }
  function imageOfBody(body) {
    var match = /^Image-v1: ([a-f0-9]{64}) /m.exec(String(body || ""));
    return match ? match[1] : "";
  }

  function nl2br(value) {
    // Mirrors MediaEmbedRenderer: photo details directly after the image line read as "Label: value";
    // two or more fold behind a closed "Photo details" row, inserted after escaping through a marker.
    const folded = [];
    const images = [];
    const text = String(value || "").replace(/^Image-v1: ([a-f0-9]{64}) (?:png|jpg) [0-9]+ ([0-9]+) ([0-9]+)(?: (\S+))?((?:\nPhoto-(?:Camera|Lens|Exposure|Taken|Location): [^\x00-\x1f\x7f]{1,120}(?=\n|$))*)$/gm, function (line, sha, width, height, description, photo) {
      const lines = (photo || "").split("\n").filter(Boolean).map(function (detail) {
        const at = detail.indexOf(": ");
        return detail.slice(6, at) + ": " + photoDisplay(detail.slice(6, at), detail.slice(at + 2));
      });
      let details = lines.map(function (detail) { return "\n" + detail; }).join("");
      if (lines.length > 1) { folded.push(lines); details = "\u0000" + (folded.length - 1) + "\u0000"; }
      if (savedImages[sha]) {
        images.push(savedImageHtml(sha, width, height, description));
        return "\u0001" + (images.length - 1) + "\u0001" + details;
      }
      try { return "Image unavailable offline" + (description ? " — " + decodeURIComponent(description) : "") + details; }
      catch (error) { return "Image unavailable offline (reference preserved in the snapshot)." + details; }
    });
    var reader = document.querySelector && document.querySelector("[data-offline-reader]");
    var tagLinks = !reader || reader.getAttribute("data-tag-links") !== "0";
    return (tagLinks ? linkEscapedHashtags(escapeHtml(text)) : escapeHtml(text)).replace(/(\r\n|\r|\n)/g, "<br>$1")
      .replace(/\u0000(\d+)\u0000/g, function (marker, index) {
        if (!folded[Number(index)]) return "";
        return '<details class="post-photo-details-disclosure"><summary class="meta">Photo details</summary>'
          + folded[Number(index)].map(function (detail) { return escapeHtml(detail); }).join("<br>") + "</details>";
      })
      .replace(/\u0001(\d+)\u0001/g, function (marker, index) { return images[Number(index)] || ""; });
  }

  // Mirrors View/PostHashtags.php; only escaped post text is passed here.
  function linkEscapedHashtags(text) {
    return text.split(/(```[\s\S]*?(?:```|$)|`[^`\r\n]*`|\[[^\]\r\n]*\]\([^\r\n)]*\)|&(?:amp;)?#(?:[0-9]+|x[0-9a-f]+);|(?:[a-z][a-z0-9+.-]*:\/\/|www\.)[^\s<>]+)/i).map(function (part, index) {
      if (index % 2) return part;
      return part.replace(/(^|[^\p{L}\p{N}\p{M}_/#&-])#([a-z0-9]+(?:-[a-z0-9]+)*)(?![\p{L}\p{N}\p{M}_-])/gu, function (match, prefix, tag) {
        return prefix + '<a href="/tags/' + tag + '">#' + tag + '</a>';
      });
    }).join("");
  }

  var snapshotPresentation = {
    metadataValue: function (database, key) {
      var result = database.exec("SELECT value FROM metadata WHERE key = ?", [key])[0];
      return result && result.values && result.values[0] ? String(result.values[0][0] || "") : "";
    },
    readerRevisionFromShell: function (documentFragment) {
      var reader = documentFragment && documentFragment.querySelector ? documentFragment.querySelector("[data-offline-reader]") : null;
      return reader && reader.getAttribute("data-reader-revision") || "unknown";
    },
    compactArchiveIndicator: function (generatedAt) {
      var match = String(generatedAt || "").match(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/);
      return match ? "archive " + match[1] + " " + match[2] + " UTC" : "archive unknown";
    },
    compactReaderIndicator: function (revision) {
      var match = String(revision || "").match(/offline_reader\.([a-f0-9]{12})\.js$/);
      return match ? "reader " + match[1] : "reader unknown";
    },
    queueSignedReaction: function (target, summary, payload) {
      if (!window.forumOutboxIntent || !window.forumOutboxStorage) {
        return Promise.reject(new Error("Outbox storage is unavailable on this device."));
      }
      return window.forumOutboxIntent.createSignedIntent({
        action: "reaction",
        state: "queued",
        target: target,
        summary: summary,
        payload: payload
      }).then(function (item) {
        return window.forumOutboxStorage.save(item).then(function () { return item; });
      });
    },
    normalThreadUrl: function (threadId) {
      return "/threads/" + encodeURIComponent(threadId);
    },
    boardPathFromPathname: function (pathname) {
      return ["/", "/threads", "/threads/"].indexOf(String(pathname || "")) !== -1
        ? String(pathname || "")
        : "";
    },
    normalBoardUrl: function (pathname, state) {
      return pathname + "?view=" + encodeURIComponent(state.view) + "&sort=" + encodeURIComponent(state.sort)
        + (state.tag ? "&tag=" + encodeURIComponent(state.tag) : "");
    },
    threadIdFromPathname: function (pathname) {
      var match = String(pathname || "").match(/^\/threads\/([^/]+)\/?$/);
      return match ? decodeURIComponent(match[1]) : "";
    },
    canonicalTag: function (tag) {
      return tag.replace(/[A-Z]/g, function (letter) { return letter.toLowerCase(); });
    },
    tagFromPathname: function (pathname) {
      var match = String(pathname || "").match(/^\/tags\/([a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*)\/?$/);
      return match ? snapshotPresentation.canonicalTag(match[1]) : "";
    },
    threadTitle: function (subject, preview) {
      var title = String(subject || "").trim();
      if (title) return title;
      return snapshotPresentation.bodyExcerpt(snapshotPresentation.withoutLeadingTagLine(preview), 80) || "Untitled thread";
    },
    // ThreadTitle::withoutLeadingTagLine: a first line of only hashtags is not the title,
    // unless nothing else follows it.
    withoutLeadingTagLine: function (body) {
      var text = String(body || "");
      var lines = text.split(/\r\n|\r|\n/);
      for (var i = 0; i < lines.length; i++) {
        if (lines[i].trim() === "") continue;
        if (!/^\s*#[a-z0-9]+(?:-[a-z0-9]+)*(?:\s+#[a-z0-9]+(?:-[a-z0-9]+)*)*\s*$/.test(lines[i])) return text;
        var rest = lines.slice(i + 1).join("\n");
        return rest.trim() === "" ? text : rest;
      }
      return text;
    },
    bodyExcerpt: function (body, limit) {
      var normalized = String(body || "").replace(/\s+/g, " ").trim();
      if (!normalized) return "";
      var characters = Array.from(normalized);
      var maximum = Math.max(8, Number(limit) || 80);
      if (characters.length <= maximum) return normalized;
      var slice = characters.slice(0, maximum).join("");
      var lastSpace = slice.lastIndexOf(" ");
      if (lastSpace >= 24) slice = slice.slice(0, lastSpace);
      return slice.replace(/[\s.,;:!?]+$/, "") + "...";
    },
    heatLevel: function (timestamp, replyCount) {
      var then = Date.parse(String(timestamp || ""));
      if (Number.isNaN(then)) return 1;
      var ageSeconds = Math.max(0, (Date.now() - then) / 1000);
      var buckets = [[8, 3600], [7, 6 * 3600], [6, 24 * 3600], [5, 3 * 86400], [4, 7 * 86400], [3, 30 * 86400], [2, 90 * 86400]];
      var level = 1;
      for (var index = 0; index < buckets.length; index += 1) {
        if (ageSeconds <= buckets[index][1]) {
          level = buckets[index][0];
          break;
        }
      }
      if (Number(replyCount) >= 10) level += 2;
      else if (Number(replyCount) >= 3) level += 1;
      return Math.min(8, level);
    },
    boardRows: function (database) {
      var result = database.exec(
        "SELECT t.root_post_id, t.subject, t.body_preview, t.reply_count, t.last_activity_at, t.author_label, "
        + "t.root_post_created_at, t.thread_labels_json, t.board_tags_json, t.score_total, p.body "
        + "FROM threads t LEFT JOIN posts p ON p.post_id = t.root_post_id"
      )[0];
      var images = snapshotPresentation.threadImages(database);
      return (result && result.values ? result.values : []).map(function (row) {
        return {
          thumbnail: savedThumbnail(images[String(row[0] || "")]),
          id: String(row[0] || ""),
          subject: String(row[1] || ""),
          preview: String(row[2] || ""),
          replyCount: Number(row[3] || 0),
          lastActivityAt: String(row[4] || ""),
          author: String(row[5] || "guest"),
          createdAt: String(row[6] || ""),
          labels: snapshotPresentation.threadLabels(row[7]),
          boardTags: snapshotPresentation.tagsFromJson(row[8]),
          score: Number(row[9] || 0),
          nextLine: row[2] ? snapshotPresentation.nextBodyLine(row[10]) : "",
          body: String(row[10] || "")
        };
      });
    },
    // The first image of each thread, as ListThumbnails::forThreads: the root post's when it has one,
    // otherwise the earliest reply's. Only threads with a saved image are asked for (offline_images).
    threadImages: function (database) {
      var images = {};
      if (!Object.keys(savedImages).length) return images;
      var result = database.exec("SELECT thread_id, body FROM posts WHERE instr(body, 'Image-v1: ') > 0 ORDER BY thread_id, sequence_number")[0];
      (result && result.values ? result.values : []).forEach(function (row) {
        var thread = String(row[0] || "");
        if (!images[thread]) images[thread] = imageOfBody(row[1]);
      });
      return images;
    },
    // The image of each of these posts, as ListThumbnails::forPosts (Recent rows).
    postImages: function (database, postIds) {
      var images = {};
      if (!Object.keys(savedImages).length || !postIds.length) return images;
      var result = database.exec("SELECT post_id, body FROM posts WHERE instr(body, 'Image-v1: ') > 0 AND post_id IN (" + postIds.map(function () { return "?"; }).join(",") + ")", postIds)[0];
      (result && result.values ? result.values : []).forEach(function (row) { images[String(row[0] || "")] = imageOfBody(row[1]); });
      return images;
    },
    // The body line after the one the read model keeps as body_preview (its first non-empty line).
    // Image references are data, not text, and are skipped as the online thread row does.
    nextBodyLine: function (body) {
      var lines = String(body || "").split(/\r\n|\r|\n/).filter(function (line) {
        return line.trim() !== "";
      });
      for (var index = 1; index < lines.length; index += 1) {
        if (!/^Image-v1: /.test(lines[index])) return lines[index].trim();
      }
      return "";
    },
    threadLabels: function (value) {
      return snapshotPresentation.tagsFromJson(value);
    },
    tagsFromJson: function (value) {
      try {
        var tags = JSON.parse(String(value || "[]"));
        return Array.isArray(tags) ? tags.filter(function (tag) { return typeof tag === "string" && tag !== ""; }) : [];
      } catch (error) {
        return [];
      }
    },
    threadTags: function (thread) {
      return [...new Set([...(thread.boardTags || []), ...(thread.labels || [])].map(snapshotPresentation.canonicalTag))];
    },
    tagGroups: function (database) {
      return snapshotPresentation.groupThreadTags(snapshotPresentation.boardRows(database));
    },
    groupThreadTags: function (threads) {
      var groups = Object.create(null);
      threads.forEach(function (thread) {
        snapshotPresentation.threadTags(thread).forEach(function (tag) {
          if (!groups[tag]) groups[tag] = { tag: tag, threads: [] };
          groups[tag].threads.push(thread);
        });
      });
      return Object.values(groups).map(function (group) {
        group.threads.sort(function (left, right) {
          return right.lastActivityAt.localeCompare(left.lastActivityAt) || right.id.localeCompare(left.id);
        });
        return {
          tag: group.tag,
          count: group.threads.length,
          threads: group.threads,
          previewThreads: group.threads.slice(0, 5),
          hasMore: group.threads.length > 5,
          href: "/tags/" + encodeURIComponent(group.tag)
        };
      }).sort(function (left, right) {
        return (right.count - left.count) || left.tag.localeCompare(right.tag);
      });
    },
    renderTagsIndex: function (options) {
      var groups = snapshotPresentation.tagGroups(options.database);
      clearSnapshotNode(options.content);
      options.content.hidden = false;
      snapshotPresentation.appendBoardControls(options.content, { view: "all", sort: "newest" }, {
        boardPath: "/threads/",
        tagsActive: true
      });

      var card = document.createElement("article");
      card.className = "card tags-section-card";
      if (!groups.length) {
        var empty = document.createElement("p");
        empty.className = "meta";
        empty.textContent = "No tags were included in this saved snapshot. Reconnect to browse live tags.";
        card.appendChild(empty);
      } else {
        var groupList = document.createElement("div");
        groupList.className = "tag-groups";
        groups.forEach(function (group) {
          var section = document.createElement("section");
          section.className = "tag-group";
          var header = document.createElement("div");
          header.className = "tag-group-header";
          var heading = document.createElement("h2");
          var tagLink = document.createElement("a");
          tagLink.href = group.href;
          tagLink.textContent = "#" + group.tag;
          heading.appendChild(tagLink);
          var count = document.createElement("p");
          count.className = "meta";
          count.textContent = group.count + (group.count === 1 ? " thread" : " threads");
          header.appendChild(heading);
          header.appendChild(count);
          section.appendChild(header);
          var threads = document.createElement("ul");
          threads.className = "tag-thread-list";
          group.previewThreads.forEach(function (thread) {
            var item = document.createElement("li");
            var threadLink = document.createElement("a");
            threadLink.href = snapshotPresentation.normalThreadUrl(thread.id);
            threadLink.textContent = snapshotPresentation.threadTitle(thread.subject, thread.preview);
            var author = document.createElement("span");
            author.className = "meta";
            author.textContent = "by " + thread.author;
            item.appendChild(threadLink);
            item.appendChild(author);
            threads.appendChild(item);
          });
          section.appendChild(threads);
          if (group.hasMore) {
            var footer = document.createElement("p");
            footer.className = "meta tag-group-footer";
            footer.textContent = "showing 5 newest of " + group.count;
            section.appendChild(footer);
          }
          groupList.appendChild(section);
        });
        card.appendChild(groupList);
      }
      options.content.appendChild(card);
      return groups;
    },
    // Saved tag pages are numbered like live ones: ?page=2; anything else is page 1.
    savedTagPage: function (group, page) {
      var threads = group ? group.threads : [];
      var number = typeof page === "string" && /^[1-9][0-9]{0,5}$/.test(page) ? Math.min(Number(page), 100000) : 1;
      var offset = (number - 1) * 25;
      var items = threads.slice(offset, offset + 25);
      return {
        number: number,
        items: items,
        previous: number > 1 ? number - 1 : null,
        next: offset + 25 < threads.length ? number + 1 : null,
        past: number > 1 && items.length === 0
      };
    },
    renderTagResult: function (options) {
      var tag = snapshotPresentation.canonicalTag(options.tag);
      var group = snapshotPresentation.tagGroups(options.database).find(function (candidate) {
        return candidate.tag === tag;
      });
      clearSnapshotNode(options.content);
      options.content.hidden = false;
      var header = document.createElement("article");
      header.className = "card";
      var eyebrow = document.createElement("p");
      eyebrow.className = "eyebrow";
      eyebrow.textContent = "Saved tag";
      var heading = document.createElement("h1");
      heading.textContent = "#" + tag;
      var count = document.createElement("p");
      count.className = "meta";
      count.textContent = group ? group.count + (group.count === 1 ? " thread" : " threads") : "Not in saved snapshot";
      var navigation = document.createElement("p");
      navigation.className = "meta";
      var tagsLink = document.createElement("a");
      tagsLink.href = "/tags/";
      tagsLink.textContent = "Back to Tags";
      var boardLink = document.createElement("a");
      boardLink.href = "/threads/";
      boardLink.textContent = "Back to Board";
      navigation.appendChild(tagsLink);
      navigation.appendChild(document.createTextNode(" | "));
      navigation.appendChild(boardLink);
      header.appendChild(eyebrow);
      header.appendChild(heading);
      if (group) header.appendChild(count);
      header.appendChild(navigation);
      options.content.appendChild(header);
      if (!group) {
        var unavailable = document.createElement("p");
        unavailable.className = "meta";
        unavailable.textContent = "This tag is not included in the saved snapshot. Reconnect to browse live results.";
        options.content.appendChild(unavailable);
        return false;
      }
      var parameters = new URLSearchParams(options.search !== undefined ? options.search : (window.location ? window.location.search : ""));
      var requested = parameters.getAll("page");
      var page = snapshotPresentation.savedTagPage(group, requested.length === 1 ? requested[0] : null);
      if (page.past) {
        var recovery = document.createElement("p");
        recovery.className = "meta";
        recovery.textContent = "This page is not in the saved snapshot. Open its first page or reconnect and retry the original link.";
        options.content.appendChild(recovery);
      }
      snapshotPresentation.appendThreadCards(options.content, page.items);
      if (page.previous !== null || page.next !== null || page.past) {
        var pages = document.createElement("nav");
        pages.className = "nav pagination-nav";
        pages.setAttribute("aria-label", "Pagination");
        [["Previous", page.previous, "prev"], ["Next", page.next, "next"], ["First page", page.past ? 1 : null, ""]].forEach(function (item) {
          if (item[1] === null) return;
          var link = document.createElement("a");
          link.className = "nav-link";
          link.textContent = item[0];
          link.href = "/tags/" + encodeURIComponent(tag) + (item[1] > 1 ? "?page=" + item[1] : "");
          if (item[2]) link.setAttribute("rel", item[2]);
          pages.appendChild(link);
        });
        options.content.appendChild(pages);
      }
      return true;
    },
    // Recent from the saved archive (offline_public_navigation). The archive's recent_rows table is
    // the live Recent list, chosen on the server; this only pages through it. Null without the table
    // (an older archive, or the site's flag is off): the caller never guesses a list.
    savedRecentPage: function (database, page) {
      if (!database.exec("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'recent_rows'")[0]) return null;
      var perPage = 50;
      var number = typeof page === "string" && /^[1-9][0-9]{0,5}$/.test(page) ? Math.min(Number(page), 100000) : 1;
      var total = Number(database.exec("SELECT COUNT(*) FROM recent_rows")[0].values[0][0]);
      var result = database.exec(
        "SELECT item_json FROM recent_rows ORDER BY created_at DESC, post_id DESC LIMIT " + perPage + " OFFSET " + (number - 1) * perPage
      )[0];
      var previousThread = null;
      var items = (result ? result.values : []).map(function (row) {
        var item = JSON.parse(row[0]);
        // As RecentPageController::present(): a reply right after a post of the same thread leaves the thread's name out.
        item.continues_thread = Boolean(item.is_reply) && previousThread === item.thread_id;
        previousThread = item.thread_id;
        return item;
      });
      // A row whose post has a saved image gets the thumbnail the online row has (offline_images).
      var images = snapshotPresentation.postImages(database, items.map(function (item) { return String(item.post_id || ""); }));
      items.forEach(function (item) {
        var thumbnail = savedThumbnail(images[String(item.post_id || "")]);
        if (thumbnail) item.thumbnail = thumbnail;
      });
      return {
        items: items,
        number: number,
        previous: number > 1 ? number - 1 : null,
        next: number * perPage < total ? number + 1 : null
      };
    },
    // Draws the page with the `recent_entry` render definition, the same one the server compiles,
    // in the online page's markup. False when the archive has no Recent list.
    renderRecentPage: function (options) {
      var parameters = new URLSearchParams(options.search !== undefined ? options.search : (window.location ? window.location.search : ""));
      var requested = parameters.getAll("page");
      var page = snapshotPresentation.savedRecentPage(options.database, requested.length === 1 ? requested[0] : null);
      if (!page) return false;
      var render = options.render || window.forumRender;
      var helpers = render.helpers({ now: Math.floor(Date.now() / 1000), pendingChipApproval: options.pendingChipApproval === true });
      clearSnapshotNode(options.content);
      options.content.hidden = false;
      var section = document.createElement("section");
      section.className = "card stack";
      if (page.items.length) {
        var rows = document.createElement("div");
        rows.className = "thread-rows";
        rows.innerHTML = page.items.map(function (item) {
          return render.definitions.recent_entry({ item: item }, helpers);
        }).join("");
        section.appendChild(rows);
      } else {
        var empty = document.createElement("div");
        empty.className = "board-empty";
        var heading = document.createElement("h2");
        heading.textContent = page.previous !== null ? "No posts on this page" : "No posts yet";
        empty.appendChild(heading);
        section.appendChild(empty);
      }
      if (page.previous !== null || page.next !== null) {
        var pages = document.createElement("nav");
        pages.className = "nav pagination-nav";
        pages.setAttribute("aria-label", "Pagination");
        [["Previous", page.previous, "prev"], ["Next", page.next, "next"], ["First page", page.items.length ? null : 1, ""]].forEach(function (entry) {
          if (entry[1] === null) return;
          var link = document.createElement("a");
          link.className = "nav-link";
          link.textContent = entry[0];
          link.href = "/recent/" + (entry[1] > 1 ? "?page=" + entry[1] : "");
          if (entry[2]) link.setAttribute("rel", entry[2]);
          pages.appendChild(link);
        });
        section.appendChild(pages);
      }
      options.content.appendChild(section);
      return true;
    },
    isPinned: function (thread) {
      return thread.labels.indexOf("pinned") !== -1;
    },
    compareBoardThreads: function (left, right, sort) {
      var pinned = Number(snapshotPresentation.isPinned(right)) - Number(snapshotPresentation.isPinned(left));
      if (pinned) return pinned;
      if (sort === "oldest") {
        return left.createdAt.localeCompare(right.createdAt) || left.id.localeCompare(right.id);
      }
      if (sort === "top") {
        return (right.score - left.score) || right.createdAt.localeCompare(left.createdAt) || right.id.localeCompare(left.id);
      }
      return right.createdAt.localeCompare(left.createdAt) || right.id.localeCompare(left.id);
    },
    // Mirrors partials/board_toolbar.php. The directory keeps its current-page link.
    appendBoardControls: function (content, state, options) {
      var toolbar = document.createElement("div");
      toolbar.className = "board-toolbar";
      var filter = document.createElement("nav");
      filter.className = "board-filter";
      filter.setAttribute("aria-label", "Show");
      var sort = document.createElement("details");
      sort.className = "board-sort";
      sort.dataset.role = "board-sort";
      var summary = document.createElement("summary");
      summary.className = "nav-link";
      var summaryHint = document.createElement("span");
      summaryHint.className = "visually-hidden";
      summaryHint.textContent = "Sort by ";
      summary.appendChild(summaryHint);
      var menu = document.createElement("div");
      menu.className = "board-sort__menu";
      var boardPath = options.boardPath || "/";
      [
        { key: "all", label: "All", group: "view", parent: filter, current: "page" },
        { key: "liked", label: "Liked", group: "view", parent: filter, current: "page" },
        { key: "newest", label: "Newest", group: "sort", parent: menu, current: "true" },
        { key: "oldest", label: "Oldest", group: "sort", parent: menu, current: "true" },
        { key: "top", label: "Top", group: "sort", parent: menu, current: "true" }
      ].forEach(function (option) {
        var nextState = { ...state };
        nextState[option.group] = option.key;
        var isCurrent = !options.tagsActive && state[option.group] === option.key;
        var link = document.createElement("a");
        link.className = "nav-link" + (isCurrent ? " is-active" : "");
        link.href = snapshotPresentation.normalBoardUrl(boardPath, nextState);
        link.dataset.navKey = option.key;
        if (isCurrent) link.setAttribute("aria-current", option.current);
        link.textContent = option.label;
        if (options.onBoardChange) link.addEventListener("click", function (event) {
          event.preventDefault();
          sort.open = false;
          options.onBoardChange(nextState);
        });
        option.parent.appendChild(link);
        if (option.group === "sort" && state.sort === option.key) summary.appendChild(document.createTextNode(option.label));
      });
      sort.appendChild(summary);
      sort.appendChild(menu);
      toolbar.appendChild(filter);
      toolbar.appendChild(sort);
      if (options.tags) {
        snapshotPresentation.appendTagFilter(filter, state, options);
      } else {
        var tagsLink = document.createElement("a");
        tagsLink.className = "nav-link board-tags-link" + (options.tagsActive ? " is-active" : "");
        tagsLink.href = "/tags/";
        if (options.tagsActive) tagsLink.setAttribute("aria-current", "page");
        tagsLink.textContent = "Tags";
        toolbar.appendChild(tagsLink);
      }
      content.appendChild(toolbar);
    },
    appendTagFilter: function (filter, state, options) {
      var details = document.createElement("details");
      details.className = "board-sort board-tag-filter";
      details.dataset.role = "board-sort";
      var summary = document.createElement("summary");
      summary.className = "nav-link" + (state.tag ? " is-active" : "");
      summary.textContent = state.tag ? "Tags #" + state.tag : "Tags";
      var menu = document.createElement("div");
      menu.className = "board-sort__menu";
      var tags = options.tags.slice();
      if (state.tag && !tags.includes(state.tag)) tags.unshift(state.tag);
      ["", ...tags].forEach(function (tag) {
        var link = document.createElement("a");
        var nextState = { ...state, tag: tag };
        link.href = snapshotPresentation.normalBoardUrl("/threads/", nextState);
        link.className = "nav-link" + (tag === state.tag ? " is-active" : "");
        link.textContent = tag ? "#" + tag : "Any tag";
        if (tag === state.tag) link.setAttribute("aria-current", "true");
        link.addEventListener("click", function (event) {
          event.preventDefault();
          options.onBoardChange(nextState);
        });
        menu.appendChild(link);
      });
      var tagsLink = document.createElement("a");
      tagsLink.className = "nav-link";
      tagsLink.href = "/tags/";
      tagsLink.textContent = "Browse all tags";
      menu.appendChild(tagsLink);
      details.append(summary, menu);
      filter.appendChild(details);
    },
    // The whole post as text lines for a full-text board card; image references are data, not text.
    fullBodyLines: function (body) {
      return String(body || "").replace(/\s+$/, "").split(/\r\n|\r|\n/).filter(function (line) {
        return !/^Image-v1: /.test(line);
      });
    },
    appendThreadCards: function (content, threads, onSelect, fullText) {
      threads.forEach(function (thread) {
        var card = document.createElement("article");
        card.className = "card thread-card";
        card.dataset.heat = String(snapshotPresentation.heatLevel(thread.lastActivityAt, thread.replyCount));
        // A thread with a saved image shows the thumbnail the online row shows, drawn by the same definition.
        var render = window.forumRender;
        if (thread.thumbnail && render && render.definitions && render.definitions.row_thumbnail) {
          card.classList.add("thread-card--thumb");
          card.insertAdjacentHTML("beforeend", render.definitions.row_thumbnail({ thumbnail: thread.thumbnail, href: snapshotPresentation.normalThreadUrl(thread.id) }, render.helpers({ now: Math.floor(Date.now() / 1000) })));
        }
        var heading = document.createElement("h2");
        var link = document.createElement("a");
        link.href = snapshotPresentation.normalThreadUrl(thread.id);
        link.textContent = snapshotPresentation.threadTitle(thread.subject, thread.preview);
        link.addEventListener("click", function (event) {
          // With Beside on and room, the thread opens in the pane (open_beside.js) and this page stays.
          if (window.forumOpenBeside && window.forumOpenBeside.take(event)) return;
          // Ctrl-click, middle-click and the like keep their browser meaning (a new tab).
          if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
          if (onSelect) {
            event.preventDefault();
            onSelect(thread.id);
          }
        });
        heading.appendChild(link);
        if (snapshotPresentation.isPinned(thread)) {
          var marker = document.createElement("span");
          marker.className = "pinned-thread-marker";
          marker.textContent = "Pinned";
          heading.appendChild(document.createTextNode(" "));
          heading.appendChild(marker);
        }
        card.appendChild(heading);
        var meta = document.createElement("p");
        meta.className = "meta";
        meta.textContent = "by " + thread.author + (thread.createdAt ? " on " + thread.createdAt : "");
        card.appendChild(meta);
        // A full-text site (data-board-full-text) shows the whole post, as its online board does.
        var bodyLines = fullText ? snapshotPresentation.fullBodyLines(thread.body) : [];
        if (bodyLines.length) {
          var body = document.createElement("p");
          body.className = "body thread-card__body";
          bodyLines.forEach(function (line, index) {
            if (index) body.appendChild(document.createElement("br"));
            body.appendChild(document.createTextNode(line));
          });
          card.appendChild(body);
        }
        // Offline cards show one more body line than the first (the online list stays one line).
        var previewLines = [];
        if (thread.preview.trim() !== snapshotPresentation.threadTitle(thread.subject, thread.preview).trim()) previewLines.push(thread.preview);
        if (thread.nextLine) previewLines.push(thread.nextLine);
        if (previewLines.length && !bodyLines.length) {
          var preview = document.createElement("p");
          preview.className = "thread-card__preview";
          previewLines.forEach(function (line, index) {
            if (index) preview.appendChild(document.createElement("br"));
            preview.appendChild(document.createTextNode(line));
          });
          card.appendChild(preview);
        }
        if (thread.replyCount > 0) {
          var replies = document.createElement("p");
          replies.className = "meta";
          replies.textContent = thread.replyCount + (thread.replyCount === 1 ? " reply" : " replies");
          card.appendChild(replies);
        }
        content.appendChild(card);
      });
    },
    renderThreadList: function (options) {
      var rows = snapshotPresentation.boardRows(options.database);
      var state = options.boardState || { view: "all", sort: "newest" };
      var commonTags = options.onBoardChange ? snapshotPresentation.groupThreadTags(rows)
        .map(function (group) { return group.tag; })
        .filter(function (tag) { return /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(tag); })
        .slice(0, 5) : [];
      if (state.tag) {
        rows = rows.filter(function (thread) { return snapshotPresentation.threadTags(thread).includes(state.tag); });
      }
      if (state.view === "liked") {
        rows = rows.filter(function (thread) {
          return thread.labels.indexOf("like") !== -1 && thread.score >= 0;
        });
      }
      rows.sort(function (left, right) {
        return snapshotPresentation.compareBoardThreads(left, right, state.sort);
      });
      clearSnapshotNode(options.content);
      options.content.hidden = false;
      if (options.onBoardChange && options.boardControls !== false) {
        snapshotPresentation.appendBoardControls(options.content, state, {
          boardPath: options.boardPath || "/",
          tags: commonTags,
          onBoardChange: options.onBoardChange,
        });
      }
      snapshotPresentation.appendThreadCards(options.content, rows, options.onSelect, options.fullText === true);
      if (!rows.length) {
        var empty = document.createElement("p");
        empty.className = "meta";
        empty.textContent = options.emptyMessage || "No recent public threads were included in this snapshot.";
        options.content.appendChild(empty);
        return false;
      }
      return true;
    },
    renderThreadDetail: function (options) {
      var threadResult = options.database.exec(
        "SELECT last_activity_at, reply_count FROM threads WHERE root_post_id = ?",
        [options.threadId]
      )[0];
      var threadRow = threadResult && threadResult.values && threadResult.values[0] ? threadResult.values[0] : null;
      var postColumns = options.database.exec("PRAGMA table_info(posts)")[0];
      var hasAgentMetadata = postColumns && postColumns.values.some(function (column) { return column[1] === "agent_response_json"; });
      var result = options.database.exec(
        "SELECT post_id, parent_id, subject, body, author_label, created_at, " + (hasAgentMetadata ? "agent_response_json " : "NULL ")
        + "FROM posts WHERE thread_id = ? ORDER BY sequence_number ASC, post_id ASC",
        [options.threadId]
      )[0];
      var rows = result && result.values ? result.values : [];
      if (!rows.length) {
        options.setStatus("This thread is not in the saved snapshot. Reconnect to read it online.", "error");
        if (options.onMissing) options.onMissing();
        return false;
      }
      clearSnapshotNode(options.content);
      options.content.hidden = false;
      if (options.onBack) {
        var back = document.createElement("button");
        back.type = "button";
        back.className = "nav-link";
        back.textContent = options.backLabel || "Back to saved threads";
        back.addEventListener("click", options.onBack);
        options.content.appendChild(back);
      }
      var expansions = {};
      rows = rows.filter(function (row) {
        var meta = null;
        try { meta = JSON.parse(row[6] || "null"); } catch (_) {}
        if (row[4] === "reply-agent" && meta && meta.type === "scripture_expansion") {
          // Snapshot publication has already checked both source versions and visibility.
          if (meta.expansion_of === row[1]) expansions[row[1]] = row;
          return false;
        }
        return true;
      });
      rows.forEach(function (row) {
        var isRoot = String(row[0]) === String(options.threadId);
        var post = document.createElement("article");
        post.className = isRoot ? "card post-card thread-root-card" : "card post-card";
        post.id = "post-" + String(row[0] || "");
        post.dataset.postId = String(row[0] || "");
        post.dataset.author = String(row[4] || "guest");
        if (isRoot) {
          var heading = document.createElement("h1");
          heading.textContent = snapshotPresentation.threadTitle(row[2], row[3]);
          post.appendChild(heading);
          post.dataset.heat = String(snapshotPresentation.heatLevel(
            threadRow ? threadRow[0] : row[5],
            threadRow ? threadRow[1] : 0
          ));
        } else {
          post.dataset.heat = String(snapshotPresentation.heatLevel(row[5], 0));
        }
        var body = document.createElement("div");
        body.className = "body";
        var postBody = String(row[3] || "");
        if (isRoot) {
          var firstLineBreak = /\r\n|\r|\n/.exec(postBody);
          var firstLine = firstLineBreak ? postBody.slice(0, firstLineBreak.index) : postBody;
          var remainder = firstLineBreak ? postBody.slice(firstLineBreak.index + firstLineBreak[0].length) : "";
          if (firstLine.trim() === snapshotPresentation.threadTitle(row[2], row[3])) {
            postBody = remainder.replace(/^(?:\r\n|\r|\n)+/, "");
          }
        }
        var meta = document.createElement("p");
        meta.className = "meta";
        meta.textContent = "by " + String(row[4] || "guest") + (row[5] ? " on " + String(row[5]) : "");
        body.innerHTML = nl2br(postBody);
        if (isRoot) {
          post.appendChild(body);
          post.appendChild(meta);
        } else {
          post.appendChild(meta);
          post.appendChild(body);
        }
        if (expansions[row[0]]) {
          var details = document.createElement("details");
          details.className = "scripture-expansion";
          var summary = document.createElement("summary");
          summary.textContent = "Further scripture reflection";
          details.appendChild(summary);
          var expansionBody = document.createElement("div");
          expansionBody.className = "body";
          expansionBody.innerHTML = nl2br(String(expansions[row[0]][3] || ""));
          details.appendChild(expansionBody);
          post.appendChild(details);
        }
        var permalink = document.createElement("a");
        permalink.className = "post-card-permalink";
        permalink.href = "/posts/" + encodeURIComponent(String(row[0] || ""));
        permalink.title = "Post " + String(row[0] || "");
        permalink.setAttribute("aria-label", permalink.title);
        permalink.textContent = "#";
        post.appendChild(permalink);
        if (options.onQueueReaction) {
          var actions = document.createElement("div");
          actions.className = "button-row button-row-natural post-card-actions" + (isRoot ? " thread-root-actions" : "");
          var reply = document.createElement("a");
          reply.href = "/compose/reply?thread_id=" + encodeURIComponent(String(options.threadId)) + "&parent_id=" + encodeURIComponent(String(row[0] || ""));
          reply.textContent = "Reply";
          if (isRoot) reply.setAttribute("data-inline-reply-link", "");
          actions.appendChild(reply);
          var queueLike = document.createElement("button");
          queueLike.type = "button";
          queueLike.className = "thread-reaction-button";
          queueLike.setAttribute("data-action", "queue-offline-like");
          queueLike.setAttribute("data-tag", "like");
          queueLike.setAttribute("data-applied-label", "Liked");
          queueLike.setAttribute("aria-pressed", "false");
          queueLike.textContent = "Like";
          queueLike.addEventListener("click", (function (postId, isRoot, title, button) {
            return function () {
              button.disabled = true;
              options.onQueueReaction({ kind: isRoot ? "thread" : "post", id: postId }, "Like " + title, isRoot
                ? { kind: "thread_tag", threadId: postId, tag: "like" }
                : { kind: "post_tag", postId: postId, tag: "like" }
              ).then(function () {
                button.textContent = "Liked";
                button.setAttribute("aria-pressed", "true");
              }).catch(function () {
                button.disabled = false;
              });
            };
          })(String(row[0] || ""), isRoot, isRoot ? snapshotPresentation.threadTitle(row[2], row[3]) : "comment", queueLike));
          actions.appendChild(queueLike);
          post.appendChild(actions);
        }
        options.content.appendChild(post);
      });
      return true;
    }
  };
  snapshotPresentation.applyUpdate = function (database, update) {
    database.run("BEGIN");
    try {
      var columns = database.exec("PRAGMA table_info(posts)")[0];
      var updateColumns = update.exec("PRAGMA table_info(posts)")[0];
      var hasMetadata = function (result) { return result && result.values.some(function (column) { return column[1] === "agent_response_json"; }); };
      if (!hasMetadata(columns) && hasMetadata(updateColumns)) database.run("ALTER TABLE posts ADD COLUMN agent_response_json TEXT NULL");
      if (hasMetadata(updateColumns)) {
        database.run("CREATE TABLE IF NOT EXISTS unavailable_expansions (post_id TEXT PRIMARY KEY)");
        database.run("INSERT OR REPLACE INTO metadata (key, value) VALUES ('snapshot_version', '4')");
      }
      // Updates contain complete visible threads; retire old copies, including removed expansions.
      var threads = update.exec("SELECT root_post_id FROM threads")[0];
      if (threads) threads.values.forEach(function (row) { database.run("DELETE FROM posts WHERE thread_id = ?", [row[0]]); });
      ["threads", "posts", "public_keys"].forEach(function (table) {
        var result = update.exec("SELECT * FROM " + table)[0];
        if (!result) return;
        var names = result.columns.map(function (name) { return '"' + name.replace(/"/g, '""') + '"'; }).join(",");
        result.values.forEach(function (row) {
          database.run("INSERT OR REPLACE INTO " + table + " (" + names + ") VALUES (" + row.map(function () { return "?"; }).join(",") + ")", row);
        });
      });
      var unavailableTable = update.exec("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'unavailable_expansions'")[0];
      if (unavailableTable) {
        var unavailable = update.exec("SELECT post_id FROM unavailable_expansions")[0];
        if (unavailable) unavailable.values.forEach(function (row) { database.run("DELETE FROM posts WHERE post_id = ?", [row[0]]); });
      }
      var excludedTable = update.exec("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'excluded_posts'")[0];
      if (excludedTable) {
        var excluded = update.exec("SELECT post_id FROM excluded_posts")[0];
        if (excluded) excluded.values.forEach(function (row) {
          var affected = database.exec("SELECT thread_id FROM posts WHERE post_id = ?", [row[0]])[0];
          database.run("DELETE FROM posts WHERE post_id = ?", [row[0]]);
          database.run("UPDATE threads SET subject = NULL, body_preview = '', author_label = '', author_profile_slug = NULL, thread_labels_json = '[]', score_total = 0 WHERE root_post_id = ?", [row[0]]);
          if (affected) affected.values.forEach(function (thread) {
            database.run("UPDATE threads SET reply_count = (SELECT COUNT(*) FROM posts WHERE thread_id = ? AND post_id <> ?), last_post_id = COALESCE((SELECT post_id FROM posts WHERE thread_id = ? ORDER BY sequence_number DESC, post_id DESC LIMIT 1), ''), last_activity_at = COALESCE((SELECT created_at FROM posts WHERE thread_id = ? ORDER BY sequence_number DESC, post_id DESC LIMIT 1), root_post_created_at) WHERE root_post_id = ?", [thread[0], thread[0], thread[0], thread[0], thread[0]]);
          });
        });
        database.run("INSERT OR REPLACE INTO metadata (key, value) VALUES ('snapshot_version', '5')");
      }
      // Recent's list (offline_public_navigation). An update holds the rows of its own threads, so
      // those threads' rows are replaced. A base without the list never gets a partial one, and an
      // update without it (the flag went off) retires the base's list.
      var hasRecent = function (source) { return Boolean(source.exec("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'recent_rows'")[0]); };
      if (hasRecent(database) && !hasRecent(update)) {
        database.run("DROP TABLE recent_rows");
      } else if (hasRecent(database)) {
        if (threads) threads.values.forEach(function (row) { database.run("DELETE FROM recent_rows WHERE thread_id = ?", [row[0]]); });
        var recent = update.exec("SELECT post_id, thread_id, created_at, item_json FROM recent_rows")[0];
        if (recent) recent.values.forEach(function (row) {
          database.run("INSERT OR REPLACE INTO recent_rows (post_id, thread_id, created_at, item_json) VALUES (?, ?, ?, ?)", row);
        });
        database.run("DELETE FROM recent_rows WHERE post_id NOT IN (SELECT post_id FROM posts)");
        database.run("INSERT OR REPLACE INTO metadata (key, value) VALUES ('snapshot_version', '6')");
      }
      database.run("COMMIT");
    } catch (error) { database.run("ROLLBACK"); throw error; }
  };
  snapshotPresentation.setSavedImages = setSavedImages;
  window.forumOfflineSnapshot = snapshotPresentation;

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-offline-reader]");
    if (!root) {
      return;
    }

    var status = root.querySelector('[data-role="offline-reader-status"]');
    var modeBar = root.querySelector('[data-role="offline-mode-bar"]');
    var archiveIndicator = root.querySelector('[data-role="offline-archive-indicator"]');
    var readerIndicator = root.querySelector('[data-role="offline-reader-indicator"]');
    var content = root.querySelector('[data-role="offline-reader-content"]');
    var snapshotUrl = root.getAttribute("data-snapshot-url") || "/offline/snapshot.sqlite3";
    var updateUrl = root.getAttribute("data-update-url") || "/offline/update.sqlite3";
    var runtimeUrl = root.getAttribute("data-runtime-url") || "/assets/sql-wasm.wasm";

    function setStatus(message, state) {
      if (!status) {
        return;
      }
      status.textContent = message;
      status.hidden = !message || (state !== "error" && state !== "outcome");
      if (state) {
        status.dataset.state = state;
      } else {
        delete status.dataset.state;
      }
    }

    // The bar says Offline, so it shows only while the phone is offline; online, the reader is
    // the installed app's instant preview of a page it hasn't kept yet (reader_online_preview).
    var offlineModeWanted = false;
    function syncOfflineMode() {
      if (modeBar) modeBar.hidden = !(offlineModeWanted && navigator.onLine === false);
    }
    function showOfflineMode() {
      offlineModeWanted = true;
      syncOfflineMode();
    }
    window.addEventListener("online", syncOfflineMode);
    window.addEventListener("offline", syncOfflineMode);

    function setReaderDetails(generatedAt) {
      var revision = root.getAttribute("data-reader-revision") || "unknown";
      if (archiveIndicator) {
        archiveIndicator.textContent = snapshotPresentation.compactArchiveIndicator(generatedAt);
        archiveIndicator.title = generatedAt || "unknown";
      }
      if (readerIndicator) {
        readerIndicator.textContent = snapshotPresentation.compactReaderIndicator(revision);
        readerIndicator.title = revision;
      }
      if (modeBar) {
        modeBar.title = "archive " + (generatedAt || "unknown") + " · reader " + revision;
      }
    }

    function metadataValue(database, key) {
      return snapshotPresentation.metadataValue(database, key);
    }

    function clearNode(node) {
      while (node && node.firstChild) {
        node.removeChild(node.firstChild);
      }
    }

    function threadTitle(subject, preview) {
      return snapshotPresentation.threadTitle(subject, preview);
    }

    // The shell is served for every offline address under one generic title, so name the page from what is drawn,
    // matching the online titles, and mark it so a saved copy is not mistaken for the live page.
    function setPageTitle(label) {
      document.title = label + " (offline)";
    }

    function savedThreadTitle(database, threadId) {
      var result = database.exec("SELECT subject, body FROM posts WHERE post_id = ?", [threadId])[0];
      var row = result && result.values && result.values[0];
      return row ? threadTitle(row[0], row[1]) : "";
    }

    function renderThreadList(database) {
      if (!content) return;
      setPageTitle("Saved threads");
      snapshotPresentation.renderThreadList({
        content: content,
        database: database,
        onSelect: function (threadId) { selectThread(database, threadId); }
      });
    }

    function threadIdFromHash() {
      var match = String(window.location.hash || "").match(/^#thread=(.+)$/);
      return match ? decodeURIComponent(match[1]) : "";
    }

    function renderThreadDetail(database, threadId) {
      if (!content) return;
      setPageTitle(savedThreadTitle(database, threadId) || "Saved threads");
      snapshotPresentation.renderThreadDetail({
        content: content,
        database: database,
        onBack: function () {
          window.location.hash = "";
          renderThreadList(database);
        },
        onMissing: function () { renderThreadList(database); },
        setStatus: setStatus,
        threadId: threadId
      });
    }

    function selectThread(database, threadId) {
      if (window.location.hash !== "#thread=" + encodeURIComponent(threadId)) {
        window.location.hash = "thread=" + encodeURIComponent(threadId);
      }
      renderThreadDetail(database, threadId);
    }

    // Offline, the board and thread carry the same composers as online, from the page's own templates.
    function mountComposer(kind, threadId) {
      var template = document.querySelector('template[data-offline-composer="' + kind + '"]');
      if (!template || !content) return null;
      var composer = template.content.firstElementChild.cloneNode(true);
      if (kind === "reply") {
        composer.querySelector('[name="thread_id"]').value = threadId;
        composer.querySelector('[name="parent_id"]').value = threadId;
        content.appendChild(composer);
      } else if (root.dataset.composerPosition === "bottom") {
        // After the list, as online; a pending thread goes above the first thread.
        composer.setAttribute("data-pending-thread-position", "top");
        content.appendChild(composer);
      } else {
        var toolbar = content.querySelector(".board-toolbar");
        content.insertBefore(composer, toolbar ? toolbar.nextSibling : content.firstChild);
      }
      if (window.ForumInlineComposer) window.ForumInlineComposer.bind(composer);
      if (window.ForumBrowserSigning && typeof window.ForumBrowserSigning.init === "function") window.ForumBrowserSigning.init(composer);
      if (window.forumOutboxCompose) {
        if (typeof window.forumOutboxCompose.bind === "function") window.forumOutboxCompose.bind();
        if (typeof window.forumOutboxCompose.showUnsentReplies === "function") window.forumOutboxCompose.showUnsentReplies();
      }
      return composer;
    }

    function renderOfflineBoard(database) {
      root.dataset.offlineNavigation = "board";
      setPageTitle("Board");
      showOfflineMode();
      setStatus("", "ok");
      var boardPath = snapshotPresentation.boardPathFromPathname(window.location.pathname);
      var parameters = new URLSearchParams(window.location.search);
      var rawTag = parameters.get("tag") || "";
      var tag = /^\/threads\/?$/.test(boardPath) && /^[a-z0-9]+(?:-[a-z0-9]+)*$/i.test(rawTag)
        ? snapshotPresentation.canonicalTag(rawTag) : "";
      var boardState = {
        tag: tag,
        view: parameters.get("view") === "liked" ? "liked" : "all",
        sort: ["newest", "oldest", "top"].indexOf(parameters.get("sort")) !== -1
          ? parameters.get("sort")
          : "newest"
      };
      snapshotPresentation.renderThreadList({
        content: content,
        database: database,
        boardState: boardState,
        boardPath: boardPath,
        // A site without board controls (data-board-controls="0") shows none offline either.
        boardControls: root.dataset.boardControls !== "0",
        fullText: root.dataset.boardFullText === "1",
        emptyMessage: boardState.tag ? "No saved threads match #" + boardState.tag + "."
          : boardState.view === "liked" ? "No liked public threads were included in this snapshot."
          : "No recent public threads were included in this snapshot.",
        onBoardChange: function (nextState) {
          var nextUrl = snapshotPresentation.normalBoardUrl(nextState.tag ? "/threads/" : boardPath, nextState);
          window.history.pushState({}, "", nextUrl);
          renderOfflineBoard(database);
        },
        onSelect: function (threadId) {
          window.location.assign(snapshotPresentation.normalThreadUrl(threadId));
        }
      });
      mountComposer("thread");
    }

    function renderOfflineTagsIndex(database) {
      root.dataset.offlineNavigation = "tags";
      setPageTitle("Tags");
      showOfflineMode();
      setStatus("", "ok");
      snapshotPresentation.renderTagsIndex({
        content: content,
        database: database,
      });
    }

    function renderOfflineTag(database, tag) {
      root.dataset.offlineNavigation = "tag";
      setPageTitle("#" + tag + " - Tag");
      showOfflineMode();
      setStatus("", "ok");
      snapshotPresentation.renderTagResult({ content: content, database: database, tag: tag });
    }

    function renderOfflineThread(database, threadId) {
      root.dataset.offlineNavigation = "thread";
      setPageTitle(savedThreadTitle(database, threadId) || "Thread not saved");
      showOfflineMode();
      setStatus("", "ok");
      snapshotPresentation.renderThreadDetail({
        content: content,
        database: database,
        onMissing: function () {
          clearNode(content);
          content.hidden = false;

        },
        setStatus: setStatus,
        onQueueReaction: function (target, summary, payload) {
          // No status line on success: the button turning to "Liked" says it, and a status line
          // moved the page (reader_like_quiet). The Outbox still lists the queued Like.
          return snapshotPresentation.queueSignedReaction(target, summary, payload).catch(function (error) {
            setStatus(error && error.message ? error.message : "Unable to queue Like.", "error");
            throw error;
          });
        },
        threadId: threadId
      }) && mountComposer("reply", threadId);
      // The thread is drawn after load, so the browser's own jump to #post-<id> (a notification tap) found nothing.
      var postMatch = String(window.location.hash || "").match(/^#(post-.+)$/);
      var target = null;
      try { target = postMatch ? document.getElementById(decodeURIComponent(postMatch[1])) : null; } catch (error) { target = null; }
      if (target) target.scrollIntoView({ block: "start" });
    }

    window.addEventListener("online", function () {
      if (!window.forumOutboxSender || typeof window.forumOutboxSender.processQueuedOutbox !== "function") return;
      window.forumOutboxSender.processQueuedOutbox().then(function (items) {
        if (items.length) setStatus("Queued Outbox work was processed after reconnecting.", "outcome");
      });
    });

    // The names of the saved image copies, from the worker's images cache (offline_images).
    async function readSavedImages() {
      if (root.getAttribute("data-offline-images") !== "1" || !window.caches) return [];
      try {
        var runtime = window.forumBrowserRuntime || {};
        var cache = await window.caches.open((runtime.offlineCachePrefix || "zenmemes-offline-reader-") + "images");
        return (await cache.keys()).map(function (request) { return new URL(request.url).pathname; })
          .filter(function (path) { return path.indexOf("/offline/image/") === 0; })
          .map(function (path) { return path.slice("/offline/image/".length); });
      } catch (error) {
        // The text is still readable; every image keeps its text line.
        return [];
      }
    }

    async function loadSnapshot() {
      setStatus("Loading the local reading snapshot...", "loading");
      try {
        setSavedImages(await readSavedImages());
        if (typeof window.initSqlJs !== "function") {
          throw new Error("The browser SQLite runtime is unavailable.");
        }
        var response = await window.fetch(snapshotUrl, { credentials: "omit" });
        if (!response.ok) {
          throw new Error("No offline reading snapshot is available yet. Open the site while online and try again.");
        }
        var bytes = new Uint8Array(await response.arrayBuffer());
        var SQL = await window.initSqlJs({
          locateFile: function (fileName) {
            return fileName === "sql-wasm.wasm" ? runtimeUrl : "/assets/" + fileName;
          }
        });
        var database = new SQL.Database(bytes);
        try {
          var updateResponse = await window.fetch(updateUrl, { credentials: "omit" });
          if (updateResponse.ok) {
            var update = new SQL.Database(new Uint8Array(await updateResponse.arrayBuffer()));
            snapshotPresentation.applyUpdate(database, update);
            var generated = metadataValue(update, "generated_at");
            if (generated) database.run("INSERT OR REPLACE INTO metadata (key, value) VALUES (?, ?)", ["last_update_at", generated]);
            update.close();
            var runtime = window.forumBrowserRuntime || {};
            if (window.caches && runtime.offlineCacheName) {
              var cache = await window.caches.open(runtime.offlineCacheName);
              await cache.put(new URL(snapshotUrl, window.location.origin).href, new Response(database.export()));
            }
          }
        } catch (error) {
          // A missing or invalid update must not prevent reading the saved base.
        }
        var generatedAt = metadataValue(database, "generated_at");
        setStatus("", "ok");
        root.dispatchEvent(new CustomEvent("forum-offline-reader-ready", {
          detail: { database: database, generatedAt: generatedAt }
        }));
      } catch (error) {
        setStatus(window.ForumFailureDetails.message(error, "The offline reading snapshot could not be loaded."), "error");
        window.ForumFailureDetails.networkDetails(status, error, { step: "load offline snapshot" });
      }
    }

    // Recent with no list in the archive (an older archive): the kept not-on-device page, in
    // place of this reader, as the worker would have answered. No list is ever guessed.
    function showNotOnDevice() {
      var address = new URL("/offline/missing/", window.location.origin).href;
      return (window.caches ? window.caches.match(address) : Promise.resolve(null)).then(function (page) {
        if (!page) throw new Error("no kept not-on-device page");
        return page.text();
      }).then(function (html) {
        document.open();
        document.write(html);
        document.close();
      }).catch(function () {
        setStatus("Not on this device", "error");
      });
    }

    function renderOfflineRecent(database) {
      var drawn = root.getAttribute("data-offline-recent") === "1" && snapshotPresentation.renderRecentPage({
        content: content,
        database: database,
        pendingChipApproval: root.getAttribute("data-pending-chip-approval") === "1"
      });
      if (!drawn) return showNotOnDevice();
      root.dataset.offlineNavigation = "recent";
      setPageTitle("Recent");
      showOfflineMode();
      setStatus("", "ok");
    }

    root.addEventListener("forum-offline-reader-ready", function (event) {
      var database = event.detail.database;
      setReaderDetails(event.detail.generatedAt);
      if (window.location.pathname === "/recent" || window.location.pathname === "/recent/") {
        renderOfflineRecent(database);
        return;
      }
      if (snapshotPresentation.boardPathFromPathname(window.location.pathname)) {
        renderOfflineBoard(database);
        window.addEventListener("popstate", function () {
          renderOfflineBoard(database);
        });
        return;
      }
      if (window.location.pathname === "/tags" || window.location.pathname === "/tags/") {
        renderOfflineTagsIndex(database);
        return;
      }
      var tag = snapshotPresentation.tagFromPathname(window.location.pathname);
      if (tag) {
        renderOfflineTag(database, tag);
        window.addEventListener("popstate", function () { renderOfflineTag(database, tag); });
        return;
      }
      var pathThreadId = snapshotPresentation.threadIdFromPathname(window.location.pathname);
      if (pathThreadId) {
        renderOfflineThread(database, pathThreadId);
        return;
      }
      var threadId = threadIdFromHash();
      if (threadId) {
        renderThreadDetail(database, threadId);
      } else {
        renderThreadList(database);
      }
      window.addEventListener("hashchange", function () {
        var selectedThreadId = threadIdFromHash();
        if (selectedThreadId) {
          renderThreadDetail(database, selectedThreadId);
        } else {
          renderThreadList(database);
        }
      });
    });

    loadSnapshot();
  });
})();
