(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-sqlite-viewer]");
    if (!root) {
      return;
    }

    var loadButton = root.querySelector('[data-action="load-sqlite"]');
    var sourceDetails = root.querySelector('[data-role="sqlite-source-details"]');
    var status = root.querySelector('[data-role="sqlite-status"]');
    var explorer = root.querySelector('[data-role="sqlite-explorer"]');
    var tableSelect = root.querySelector('[data-role="sqlite-table-select"]');
    var tableDetails = root.querySelector('[data-role="sqlite-table-details"]');
    var tablePreview = root.querySelector('[data-role="sqlite-table-preview"]');
    var tableTabs = root.querySelectorAll("[data-sqlite-tab]");
    var queryPanel = root.querySelector('[data-role="sqlite-query-panel"]');
    var querySelect = root.querySelector('[data-role="sqlite-query-select"]');
    var queryInput = root.querySelector('[data-role="sqlite-query-input"]');
    var queryButton = root.querySelector('[data-action="run-sqlite-query"]');
    var queryStatus = root.querySelector('[data-role="sqlite-query-status"]');
    var effectiveQuery = root.querySelector('[data-role="sqlite-effective-query"]');
    var effectiveCount = root.querySelector('[data-role="sqlite-effective-count"]');
    var effectiveData = root.querySelector('[data-role="sqlite-effective-data"]');
    var queryResults = root.querySelector('[data-role="sqlite-query-results"]');
    var queryPagination = root.querySelector('[data-role="sqlite-query-pagination"]');
    var databaseUrl = "/downloads/read_model.sqlite3";
    var runtimeUrl = root.getAttribute("data-runtime-url") || "/assets/sql-wasm.wasm";
    var database = null;
    var loadPromise = null;
    var needsRefresh = false;
    var runtimePromise = null;
    var savedCacheName = "forum-query-read-model-v1";
    var maxPreviewRows = 25;
    var maxQueryRows = 25;
    var tablePage = 0;
    var tableSortColumn = null;
    var tableSortDirection = null;
    var queryPage = 0;
    var querySortColumn = null;
    var querySortDirection = null;
    var querySelectorPopulated = false;
    // BEGIN GENERATED SQLITE QUERY CATALOG
    var presetQueries = [
    {
        "id": "board-liked-newest",
        "label": "Board: Liked + Newest",
        "description": "Reproduce the default board view with its joins, filters, fields, and ordering.",
        "category": "board",
        "sql": "SELECT threads.subject,\n       threads.body_preview,\n       posts.author_label,\n       threads.root_post_created_at,\n       threads.last_activity_at,\n       threads.reply_count,\n       threads.score_total,\n       posts.post_score_total AS root_post_score_total,\n       threads.root_post_id,\n       posts.author_profile_slug,\n       threads.board_tags_json,\n       threads.thread_labels_json,\n       profiles.username_token AS author_username_token,\n       COALESCE(profiles.is_approved, 0) AS author_is_approved\nFROM threads\nJOIN posts ON posts.post_id = threads.root_post_id\nLEFT JOIN profiles ON profiles.identity_id = posts.author_identity_id\nWHERE NOT EXISTS (\n  SELECT 1\n  FROM json_each(threads.board_tags_json)\n  WHERE json_each.value = 'identity'\n)\nAND EXISTS (\n  SELECT 1\n  FROM json_each(threads.thread_labels_json)\n  WHERE json_each.value = 'like'\n)\nAND posts.post_score_total >= 0\nORDER BY CASE WHEN EXISTS (\n  SELECT 1\n  FROM json_each(threads.thread_labels_json)\n  WHERE json_each.value = 'pinned'\n) THEN 0 ELSE 1 END,\n         threads.root_post_created_at DESC,\n         threads.root_post_id DESC"
    },
    {
        "id": "recent-posts",
        "label": "Recent posts",
        "description": "Show the ten newest indexed posts.",
        "category": "content",
        "sql": "SELECT subject, author_label, created_at, post_id\nFROM posts\nORDER BY created_at DESC\nLIMIT 10"
    },
    {
        "id": "threads-by-reply-count",
        "label": "Threads by reply count",
        "description": "Show the most active indexed threads.",
        "category": "content",
        "sql": "SELECT subject, reply_count, last_activity_at, root_post_id\nFROM threads\nORDER BY reply_count DESC\nLIMIT 10"
    },
    {
        "id": "approved-profiles",
        "label": "Approved profiles",
        "description": "Show approved profiles in the read model.",
        "category": "people",
        "sql": "SELECT username, profile_slug, post_count, thread_count\nFROM profiles\nWHERE is_approved = 1\nORDER BY username\nLIMIT 20"
    },
    {
        "id": "recent-activity",
        "label": "Recent activity",
        "description": "Show the ten newest activity records.",
        "category": "activity",
        "sql": "SELECT label, author_label, kind, created_at\nFROM activity\nORDER BY created_at DESC, id DESC\nLIMIT 10"
    },
    {
        "id": "board-all-newest",
        "label": "Board: All + Newest",
        "description": "Reproduce the all-threads board view with pinned-first newest ordering.",
        "category": "board",
        "sql": "SELECT threads.subject,\n       threads.body_preview,\n       posts.author_label,\n       threads.root_post_created_at,\n       threads.last_activity_at,\n       threads.reply_count,\n       threads.score_total,\n       posts.post_score_total AS root_post_score_total,\n       threads.root_post_id,\n       posts.author_profile_slug,\n       threads.board_tags_json,\n       threads.thread_labels_json,\n       profiles.username_token AS author_username_token,\n       COALESCE(profiles.is_approved, 0) AS author_is_approved\nFROM threads\nJOIN posts ON posts.post_id = threads.root_post_id\nLEFT JOIN profiles ON profiles.identity_id = posts.author_identity_id\nWHERE NOT EXISTS (\n  SELECT 1\n  FROM json_each(threads.board_tags_json)\n  WHERE json_each.value = 'identity'\n)\nORDER BY CASE WHEN EXISTS (\n  SELECT 1\n  FROM json_each(threads.thread_labels_json)\n  WHERE json_each.value = 'pinned'\n) THEN 0 ELSE 1 END,\n         threads.root_post_created_at DESC,\n         threads.root_post_id DESC\nLIMIT 100"
    },
    {
        "id": "board-liked-oldest",
        "label": "Board: Liked + Oldest",
        "description": "Reproduce liked threads with pinned-first oldest ordering.",
        "category": "board",
        "sql": "SELECT threads.subject, threads.body_preview, posts.author_label,\n       threads.root_post_created_at, threads.last_activity_at,\n       threads.reply_count, threads.score_total,\n       posts.post_score_total AS root_post_score_total, threads.root_post_id,\n       posts.author_profile_slug, threads.board_tags_json, threads.thread_labels_json,\n       profiles.username_token AS author_username_token,\n       COALESCE(profiles.is_approved, 0) AS author_is_approved\nFROM threads\nJOIN posts ON posts.post_id = threads.root_post_id\nLEFT JOIN profiles ON profiles.identity_id = posts.author_identity_id\nWHERE NOT EXISTS (SELECT 1 FROM json_each(threads.board_tags_json) WHERE json_each.value = 'identity')\n  AND EXISTS (SELECT 1 FROM json_each(threads.thread_labels_json) WHERE json_each.value = 'like')\n  AND posts.post_score_total >= 0\nORDER BY CASE WHEN EXISTS (SELECT 1 FROM json_each(threads.thread_labels_json) WHERE json_each.value = 'pinned') THEN 0 ELSE 1 END,\n         threads.root_post_created_at ASC, threads.root_post_id ASC\nLIMIT 100"
    },
    {
        "id": "activity-all",
        "label": "Activity: All",
        "description": "Reproduce the activity page's newest-first activity records.",
        "category": "activity",
        "sql": "SELECT activity.label, activity.author_label, activity.kind, activity.created_at,\n       activity.record_family, activity.action_key, activity.post_id, activity.thread_id,\n       activity.author_profile_slug, activity.board_tags_json,\n       activity.author_identity_id, activity.source_path, activity.source_commit_sha,\n       activity.id, activity.author_username_token, activity.author_is_approved\nFROM activity\nLEFT JOIN posts ON posts.post_id = activity.post_id\nORDER BY activity.created_at DESC, activity.post_id DESC, activity.id DESC\nLIMIT 100"
    },
    {
        "id": "activity-content",
        "label": "Activity: Content",
        "description": "Reproduce the activity page's visible content-only view.",
        "category": "activity",
        "sql": "SELECT activity.label, activity.author_label, activity.kind, activity.created_at,\n       activity.record_family, activity.action_key, activity.post_id, activity.thread_id,\n       activity.author_profile_slug, activity.board_tags_json,\n       activity.author_identity_id, activity.source_path, activity.source_commit_sha,\n       activity.id, activity.author_username_token, activity.author_is_approved\nFROM activity\nLEFT JOIN posts ON posts.post_id = activity.post_id\nWHERE activity.board_tags_json NOT LIKE '%\"identity\"%'\n  AND (activity.post_id IS NULL OR COALESCE(posts.is_hidden, 0) = 0)\nORDER BY activity.created_at DESC, activity.post_id DESC, activity.id DESC\nLIMIT 100"
    },
    {
        "id": "activity-counts-by-kind",
        "label": "Activity counts by kind",
        "description": "Summarize activity volume by kind with the newest event time.",
        "category": "statistics",
        "sql": "SELECT kind, COUNT(*) AS activity_count, MAX(created_at) AS newest_activity_at\nFROM activity\nGROUP BY kind\nORDER BY activity_count DESC, kind\nLIMIT 50"
    },
    {
        "id": "content-totals",
        "label": "Content totals",
        "description": "Summarize row counts for the primary content and profile tables.",
        "category": "statistics",
        "sql": "SELECT 'posts' AS table_name, COUNT(*) AS row_count FROM posts\nUNION ALL\nSELECT 'threads', COUNT(*) FROM threads\nUNION ALL\nSELECT 'profiles', COUNT(*) FROM profiles\nUNION ALL\nSELECT 'username_routes', COUNT(*) FROM username_routes\nORDER BY row_count DESC, table_name\nLIMIT 20"
    }
];
    // END GENERATED SQLITE QUERY CATALOG

    function setStatus(message, state) {
      if (status) {
        status.textContent = message;
        status.hidden = !message || (!!root.closest('[data-query-dialog]') && state !== "error");
        if (state) {
          status.dataset.state = state;
        } else {
          delete status.dataset.state;
        }
      }
    }

    function setQueryStatus(message, state) {
      if (queryStatus) {
        queryStatus.textContent = message;
        queryStatus.hidden = !message;
        if (state) {
          queryStatus.dataset.state = state;
        } else {
          delete queryStatus.dataset.state;
        }
      }
    }

    // The dialog hides the viewer-level loading line, so while a query waits on the
    // first database download its own status carries the progress instead.
    function setLoadProgress(message) {
      setStatus(message, "loading");
      if (queryStatus && queryStatus.dataset.state === "loading") {
        setQueryStatus(message, "loading");
      }
    }

    function formatMegabytes(bytes) {
      return (bytes / 1048576).toFixed(1);
    }

    async function readWithProgress(response) {
      var total = Number(response.headers.get("Content-Length")) || 0;
      if (!response.body || typeof response.body.getReader !== "function") {
        return new Uint8Array(await response.arrayBuffer());
      }
      var reader = response.body.getReader();
      var chunks = [];
      var received = 0;
      var reported = -1;
      for (;;) {
        var step = await reader.read();
        if (step.done) { break; }
        chunks.push(step.value);
        received += step.value.length;
        var tenth = Math.floor(received / 104857.6);
        if (tenth !== reported) {
          reported = tenth;
          setLoadProgress("Downloading the database (first time only)... " + formatMegabytes(received)
            + (total > 0 ? " of " + formatMegabytes(total) : "") + " MB");
        }
      }
      var bytes = new Uint8Array(received);
      var offset = 0;
      chunks.forEach(function (chunk) { bytes.set(chunk, offset); offset += chunk.length; });
      return bytes;
    }

    function renderEffectiveQuery(countSql, dataSql) {
      if (effectiveCount) {
        effectiveCount.textContent = countSql;
      }
      if (effectiveData) {
        effectiveData.textContent = dataSql;
      }
      if (effectiveQuery) {
        effectiveQuery.removeAttribute("hidden");
      }
    }

    function clearEffectiveQuery() {
      if (effectiveCount) {
        effectiveCount.textContent = "";
      }
      if (effectiveData) {
        effectiveData.textContent = "";
      }
      if (effectiveQuery) {
        effectiveQuery.setAttribute("hidden", "hidden");
      }
    }

    function setLoading(isLoading) {
      if (loadButton) {
        loadButton.disabled = isLoading;
        loadButton.textContent = isLoading ? "Loading..." : "Load Database";
      }
    }

    function clearNode(node) {
      if (node) {
        while (node.firstChild) {
          node.removeChild(node.firstChild);
        }
      }
    }

    function activateTableTab(tabName) {
      tableTabs.forEach(function (tab) {
        var active = tab.dataset.sqliteTab === tabName;
        tab.classList.toggle("is-active", active);
        tab.setAttribute("aria-selected", active ? "true" : "false");
      });
      if (tablePreview) {
        tablePreview.hidden = tabName !== "data";
      }
      if (tableDetails) {
        tableDetails.hidden = tabName !== "columns";
      }
    }

    function renderPagination(node, pagination) {
      if (!node || !pagination) {
        return;
      }
      var target = pagination.container || node;
      if (pagination.container) {
        clearNode(target);
      }
      var navigation = document.createElement("nav");
      navigation.className = "sqlite-pagination";
      navigation.setAttribute("aria-label", "Result pages");

      var previous = document.createElement("button");
      previous.type = "button";
      previous.textContent = "Previous";
      previous.disabled = !pagination.hasPrevious;
      previous.addEventListener("click", pagination.onPrevious);

      var position = document.createElement("span");
      position.className = "meta";
      position.setAttribute("aria-live", "polite");
      var recordRange = pagination.totalRows === 0
        ? "0 records"
        : (pagination.page * pagination.pageSize + 1) + "-" + Math.min((pagination.page + 1) * pagination.pageSize, pagination.totalRows) + " of " + pagination.totalRows + " records";
      position.textContent = "Page " + (pagination.page + 1) + " of " + pagination.totalPages + " · " + recordRange;

      var next = document.createElement("button");
      next.type = "button";
      next.textContent = "Next";
      next.disabled = !pagination.hasNext;
      next.addEventListener("click", pagination.onNext);

      navigation.appendChild(previous);
      navigation.appendChild(position);
      navigation.appendChild(next);
      target.appendChild(navigation);
    }

    function preserveScroll(callback) {
      var scrollX = window.scrollX;
      var scrollY = window.scrollY;
      callback();
      var restore = function () {
        window.scrollTo(scrollX, scrollY);
      };
      if (window.requestAnimationFrame) {
        window.requestAnimationFrame(restore);
      } else {
        window.setTimeout(restore, 0);
      }
    }

    function renderRows(node, result, emptyMessage, maxRows, sortable, pagination) {
      clearNode(node);
      if (!node) {
        return;
      }
      if (!result || result.columns.length === 0 || result.values.length === 0) {
        var empty = document.createElement("p");
        empty.className = "meta";
        empty.textContent = emptyMessage;
        node.appendChild(empty);
        renderPagination(node, pagination);
        return;
      }

      var visibleRows = maxRows ? result.values.slice(0, maxRows) : result.values;
      var table = document.createElement("table");
      var head = document.createElement("thead");
      var headRow = document.createElement("tr");
      var body = document.createElement("tbody");
      var sortDirections = {};

      function compareValues(left, right) {
        if (left === right) {
          return 0;
        }
        if (left === null) {
          return 1;
        }
        if (right === null) {
          return -1;
        }
        var leftNumber = Number(left);
        var rightNumber = Number(right);
        if (String(left).trim() !== "" && String(right).trim() !== "" && !Number.isNaN(leftNumber) && !Number.isNaN(rightNumber)) {
          return leftNumber - rightNumber;
        }
        return String(left).localeCompare(String(right), undefined, { numeric: true, sensitivity: "base" });
      }

      function renderBody(rows) {
        clearNode(body);
        rows.forEach(function (row) {
          var rowNode = document.createElement("tr");
          row.forEach(function (value) {
            var cell = document.createElement("td");
            var cellText = value === null ? "NULL" : String(value);
            if (cellText.length > 120) {
              var cellToggle = document.createElement("button");
              var collapsedText = cellText.slice(0, 120) + "…";
              cellToggle.type = "button";
              cellToggle.className = "sqlite-cell-toggle";
              cellToggle.setAttribute("aria-expanded", "false");
              cellToggle.title = "Click to expand this value";
              cellToggle.textContent = collapsedText;
              cellToggle.addEventListener("click", function () {
                var expanded = cellToggle.getAttribute("aria-expanded") === "true";
                cellToggle.setAttribute("aria-expanded", expanded ? "false" : "true");
                cellToggle.classList.toggle("is-expanded", !expanded);
                cellToggle.textContent = expanded ? collapsedText : cellText;
              });
              cell.appendChild(cellToggle);
            } else {
              cell.textContent = cellText;
            }
            rowNode.appendChild(cell);
          });
          body.appendChild(rowNode);
        });
      }

      result.columns.forEach(function (column, columnIndex) {
        var heading = document.createElement("th");
        heading.scope = "col";
        heading.setAttribute("aria-sort", "none");
        if (pagination && pagination.sortColumn === columnIndex) {
          heading.setAttribute("aria-sort", pagination.sortDirection);
        }
        if (sortable) {
          var sortButton = document.createElement("button");
          sortButton.type = "button";
          sortButton.className = "sqlite-sort-button";
          sortButton.textContent = column;
          sortButton.addEventListener("click", function () {
            var currentDirection = pagination && pagination.sortColumn === columnIndex
              ? pagination.sortDirection
              : sortDirections[columnIndex];
            var direction = currentDirection === "ascending" ? "descending" : "ascending";
            if (pagination && pagination.onSort) {
              pagination.onSort(columnIndex, direction);
              return;
            }
            sortDirections = {};
            sortDirections[columnIndex] = direction;
            var sortedRows = visibleRows.slice().sort(function (left, right) {
              return compareValues(left[columnIndex], right[columnIndex]) * (direction === "ascending" ? 1 : -1);
            });
            headRow.querySelectorAll("th").forEach(function (header) {
              header.setAttribute("aria-sort", "none");
            });
            heading.setAttribute("aria-sort", direction);
            renderBody(sortedRows);
          });
          heading.appendChild(sortButton);
        } else {
          heading.textContent = column;
        }
        headRow.appendChild(heading);
      });
      head.appendChild(headRow);
      table.appendChild(head);

      renderBody(visibleRows);
      table.appendChild(body);
      node.appendChild(table);
      renderPagination(node, pagination);
    }

    function quoteIdentifier(identifier) {
      return '"' + identifier.replace(/"/g, '""') + '"';
    }

    function renderTable(tableName, page) {
      if (!database || !tableName) {
        return;
      }
      tablePage = page || 0;
      try {
        var quotedName = quoteIdentifier(tableName);
        var columns = database.exec("PRAGMA table_info(" + quotedName + ")")[0];
        var totalRowsResult = database.exec("SELECT COUNT(*) AS total_rows FROM " + quotedName)[0];
        var totalRows = totalRowsResult && totalRowsResult.values.length > 0 ? Number(totalRowsResult.values[0][0]) : 0;
        var totalPages = Math.max(1, Math.ceil(totalRows / maxPreviewRows));
        var orderBy = "";
        if (tableSortColumn !== null && columns && columns.values[tableSortColumn]) {
          orderBy = " ORDER BY " + quoteIdentifier(String(columns.values[tableSortColumn][1])) + " " + tableSortDirection;
        }
        var rows = database.exec("SELECT * FROM " + quotedName + orderBy + " LIMIT " + (maxPreviewRows + 1) + " OFFSET " + (tablePage * maxPreviewRows))[0];
        renderRows(tableDetails, columns, "No column information is available.");
        renderRows(tablePreview, rows, "This table has no rows.", maxPreviewRows, true, {
          page: tablePage,
          pageSize: maxPreviewRows,
          sortColumn: tableSortColumn,
          sortDirection: tableSortDirection === "DESC" ? "descending" : "ascending",
          hasPrevious: tablePage > 0,
          totalPages: totalPages,
          totalRows: totalRows,
          hasNext: tablePage + 1 < totalPages,
          onPrevious: function () {
            preserveScroll(function () {
              renderTable(tableName, tablePage - 1);
            });
          },
          onNext: function () {
            preserveScroll(function () {
              renderTable(tableName, tablePage + 1);
            });
          },
          onSort: function (columnIndex, direction) {
            tableSortColumn = columnIndex;
            tableSortDirection = direction === "descending" ? "DESC" : "ASC";
            preserveScroll(function () {
              renderTable(tableName, 0);
            });
          }
        });
      } catch (error) {
        clearNode(tableDetails);
        clearNode(tablePreview);
        var message = document.createElement("p");
        message.className = "meta";
        message.textContent = error && error.message ? error.message : "The table could not be inspected.";
        tablePreview.appendChild(message);
      }
    }

    function populateExplorer() {
      if (!database || !tableSelect) {
        return;
      }
      var result = database.exec("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")[0];
      clearNode(tableSelect);
      if (!result || result.values.length === 0) {
        tableSelect.disabled = true;
        setStatus("Database loaded, but it contains no user tables.", "ok");
        return;
      }
      result.values.forEach(function (row) {
        var option = document.createElement("option");
        option.value = row[0];
        option.textContent = row[0];
        tableSelect.appendChild(option);
      });
      tableSelect.onchange = function () {
        tableSortColumn = null;
        tableSortDirection = null;
        renderTable(tableSelect.value, 0);
      };
      if (explorer) {
        explorer.removeAttribute("hidden");
      }
      renderTable(tableSelect.value, 0);
    }

    function populateQuerySelector() {
      if (!querySelect || querySelectorPopulated) {
        return;
      }
      querySelectorPopulated = true;
      presetQueries.forEach(function (preset, index) {
        var option = document.createElement("option");
        option.value = String(index);
        option.textContent = preset.label;
        querySelect.appendChild(option);
      });
      querySelect.addEventListener("change", function () {
        var preset = presetQueries[Number(querySelect.value)];
        if (preset && queryInput) {
          queryInput.value = preset.sql;
          runQuery();
        }
      });
      querySelect.value = queryInput && queryInput.value ? "" : "0";
      if (queryInput && !queryInput.value) {
        queryInput.value = presetQueries[0].sql;
      }
    }

    function isSingleSelectQuery(query) {
      var normalized = query.trim().replace(/;+$/, "").trim();
      return normalized !== "" && /^SELECT\b/i.test(normalized) && normalized.indexOf(";") === -1;
    }

    function runQuery(page, sortColumn, sortDirection) {
      if (!database || !queryInput) {
        setQueryStatus("Load the database before running a query.", "error");
        return;
      }
      if (arguments.length < 2) {
        querySortColumn = null;
        querySortDirection = null;
      } else {
        querySortColumn = typeof sortColumn === "number" ? sortColumn : null;
        querySortDirection = sortDirection === "ASC" || sortDirection === "DESC" ? sortDirection : null;
      }
      queryPage = typeof page === "number" && Number.isFinite(page) && page >= 0 ? page : 0;
      saveDraft();
      var query = queryInput.value;
      if (!isSingleSelectQuery(query)) {
        clearNode(queryResults);
        clearEffectiveQuery();
        setQueryStatus("Only one read-only SELECT statement is allowed.", "error");
        return;
      }
      try {
        var normalized = query.trim().replace(/;+$/, "").trim();
        var countSql = "SELECT COUNT(*) AS total_rows FROM (" + normalized + ")";
        var resultSql = "SELECT * FROM (" + normalized + ")";
        var resultShape = database.exec(resultSql + " LIMIT 1")[0];
        var hasSort = resultShape && querySortColumn !== null && querySortColumn >= 0 && querySortColumn < resultShape.columns.length && querySortDirection;
        var orderBy = hasSort ? " ORDER BY " + (querySortColumn + 1) + " " + querySortDirection : "";
        var dataSql = resultSql + orderBy + " LIMIT " + (maxQueryRows + 1) + " OFFSET " + (queryPage * maxQueryRows);
        renderEffectiveQuery(countSql, dataSql);
        var totalRowsResult = database.exec(countSql)[0];
        var totalRows = totalRowsResult && totalRowsResult.values.length > 0 ? Number(totalRowsResult.values[0][0]) : 0;
        var totalPages = Math.max(1, Math.ceil(totalRows / maxQueryRows));
        var result = database.exec(dataSql)[0];
        renderRows(queryResults, result, "The query returned no rows.", maxQueryRows, true, {
          container: queryPagination,
          page: queryPage,
          pageSize: maxQueryRows,
          sortColumn: querySortColumn,
          sortDirection: querySortDirection === "DESC" ? "descending" : "ascending",
          totalPages: totalPages,
          totalRows: totalRows,
          hasPrevious: queryPage > 0,
          hasNext: queryPage + 1 < totalPages,
          onPrevious: function () {
            preserveScroll(function () {
              runQuery(queryPage - 1, querySortColumn, querySortDirection);
            });
          },
          onNext: function () {
            preserveScroll(function () {
              runQuery(queryPage + 1, querySortColumn, querySortDirection);
            });
          },
          onSort: function (columnIndex, direction) {
            preserveScroll(function () {
              runQuery(0, columnIndex, direction === "descending" ? "DESC" : "ASC");
            });
          }
        });
        setQueryStatus("", "ok");
      } catch (error) {
        clearNode(queryResults);
        setQueryStatus("Query failed: " + (error && error.message ? error.message : "The query could not be run."), "error");
      }
    }

    function loadDatabase(refresh) {
      if (loadPromise) { return loadPromise; }
      if (database && !refresh) { return Promise.resolve(true); }
      loadPromise = performLoad(!!refresh).finally(function () { loadPromise = null; });
      return loadPromise;
    }

    async function performLoad(refresh) {
      setLoading(true);
      setStatus("Loading the published read-model database...", "loading");

      try {
        if (typeof window.initSqlJs !== "function") {
          throw new Error("The browser SQLite runtime is unavailable.");
        }

        var cache = null;
        var response = null;
        var saved = false;
        try {
          cache = await window.caches.open(savedCacheName);
          if (!refresh) { response = await cache.match(databaseUrl); saved = !!response; }
        } catch (error) { /* Storage is optional; keep the in-memory viewer usable. */ }
        if (!response) {
          setLoadProgress("Downloading the database (first time only)...");
          response = await window.fetch(databaseUrl, { credentials: "same-origin", cache: "no-store" });
        }
        if (!response.ok) { throw new Error("The published database could not be downloaded. Retry when connected."); }
        var bytes = saved ? new Uint8Array(await response.arrayBuffer()) : await readWithProgress(response);
        setLoadProgress("Opening the database...");
        if (!runtimePromise) {
          runtimePromise = window.initSqlJs({ locateFile: function (fileName) {
            return fileName === "sql-wasm.wasm" ? runtimeUrl : "/assets/" + fileName;
          }}).catch(function (error) { runtimePromise = null; throw error; });
        }
        var SQL = await runtimePromise;
        var candidate = null;
        try {
          candidate = new SQL.Database(bytes);
          if (candidate.exec("PRAGMA quick_check")[0].values[0][0] !== "ok") { throw new Error("Invalid database"); }
          ["metadata", "threads", "posts", "profiles"].forEach(function (table) {
            candidate.exec("SELECT * FROM " + table + " LIMIT 0");
          });
          candidate.exec("SELECT key, value FROM metadata LIMIT 0");
        } catch (error) {
          if (candidate) { candidate.close(); }
          needsRefresh = true;
          throw new Error("Saved database is incompatible or damaged. Choose Refresh saved database to fetch a fresh copy.");
        }
        var revision = candidate.exec("SELECT key, value FROM metadata WHERE key IN ('repository_head', 'rebuilt_at')")[0];
        var provenance = revision ? revision.values.map(function (row) { return row[0] + ": " + row[1]; }).join("; ") : "Revision unavailable";
        if (cache && !saved) {
          try { await cache.put(databaseUrl, new Response(bytes, { headers: { "Content-Type": "application/x-sqlite3" } })); }
          catch (error) { provenance += "; browser storage unavailable (in-memory only)"; }
        } else if (!cache) { provenance += "; browser storage unavailable (in-memory only)"; }
        needsRefresh = false;
        if (sourceDetails) {
          sourceDetails.textContent = provenance + ". Saved data may differ from the live page.";
          sourceDetails.hidden = false;
        }
        var previous = database;
        database = candidate;
        if (previous) { previous.close(); }
        populateExplorer();
        populateQuerySelector();
        if (explorer) {
          explorer.removeAttribute("hidden");
        }
        if (queryPanel) {
          queryPanel.removeAttribute("hidden");
        }
        setStatus("", "ok");
        if (loadButton) {
          loadButton.textContent = "Refresh saved database";
        }
        return true;
      } catch (error) {
        if (queryStatus && queryStatus.dataset.state === "loading") { setQueryStatus("", "ok"); }
        setStatus(window.ForumFailureDetails.message(error, "The database could not be loaded."), "error");
        window.ForumFailureDetails.networkDetails(status, error, { step: "load database" });
      } finally {
        if (loadButton) {
          loadButton.disabled = false;
          loadButton.textContent = database || needsRefresh ? "Refresh saved database" : "Load Database";
        }
      }
    }

    var activeContext = null;
    var contextVersion = 0;
    var drafts = Object.create(null);
    function draftKey(key) { return "sqlite-query-draft:" + databaseUrl + ":" + key; }
    function saveDraft() {
      if (activeContext === null) { return; }
      var draft = { sql: queryInput.value, page: queryPage, column: querySortColumn, direction: querySortDirection };
      drafts[activeContext] = draft;
      try { window.sessionStorage.setItem(draftKey(activeContext), JSON.stringify(draft)); }
      catch (error) { /* In-memory drafts remain available when persistence is denied. */ }
    }
    function readDraft(key) {
      if (drafts[key]) { return drafts[key]; }
      try {
        var draft = JSON.parse(window.sessionStorage.getItem(draftKey(key)));
        if (draft && typeof draft.sql === "string") { return draft; }
      } catch (error) { /* Missing, damaged, or denied storage starts a fresh context. */ }
      return null;
    }
    queryInput.addEventListener("input", saveDraft);
    if (querySelect) { querySelect.addEventListener("change", saveDraft); }
    window.addEventListener("pagehide", saveDraft);
    root.sqliteViewer = {
      open: async function (context) {
        saveDraft();
        if (activeContext === context.key && database) { return; }
        if (activeContext !== context.key) {
          activeContext = context.key;
          var draft = readDraft(context.key);
          queryInput.value = draft ? draft.sql : context.sql;
          if (querySelect) { querySelect.value = ""; }
          queryPage = draft ? draft.page : 0;
          querySortColumn = draft ? draft.column : null;
          querySortDirection = draft ? draft.direction : null;
          clearNode(queryResults);
          clearEffectiveQuery();
          setQueryStatus("Preparing this query...", "loading");
        }
        var version = ++contextVersion;
        queryPanel.hidden = false;
        var loaded = database || await loadDatabase();
        if (!loaded || version !== contextVersion) { return; }
        runQuery(queryPage, querySortColumn, querySortDirection);
      }
    };
    if (loadButton) {
      loadButton.addEventListener("click", async function () {
        if (await loadDatabase(!!database || needsRefresh) && activeContext !== null) { runQuery(); }
      });
    }
    if (queryButton) {
      queryButton.addEventListener("click", function () {
        runQuery();
      });
    }
    tableTabs.forEach(function (tab) {
      tab.addEventListener("click", function () {
        activateTableTab(tab.dataset.sqliteTab || "data");
      });
    });
    activateTableTab("data");
  });
})();
