(function () {
  "use strict";

  var databaseName = "forum-offline-outbox-v1";
  var storeName = "items";

  function storageError(error) {
    var name = error && error.name ? error.name : "";
    if (name === "QuotaExceededError") return "Outbox storage is full. Export or discard local work before adding more.";
    if (name === "SecurityError") return "This browser does not allow local Outbox storage.";
    return "Outbox storage is unavailable on this device.";
  }

  function openDatabase() {
    if (!window.indexedDB) return Promise.reject(new Error(storageError()));
    return new Promise(function (resolve, reject) {
      var request = window.indexedDB.open(databaseName, 1);
      request.onupgradeneeded = function () {
        var database = request.result;
        if (!database.objectStoreNames.contains(storeName)) database.createObjectStore(storeName, { keyPath: "id" });
      };
      request.onerror = function () { reject(new Error(storageError(request.error))); };
      request.onsuccess = function () { resolve(request.result); };
    });
  }

  function useStore(mode, action) {
    return openDatabase().then(function (database) {
      return new Promise(function (resolve, reject) {
        var transaction = database.transaction(storeName, mode);
        var result;
        transaction.oncomplete = function () {
          database.close();
          resolve(result);
        };
        transaction.onerror = transaction.onabort = function () {
          database.close();
          reject(new Error(storageError(transaction.error)));
        };
        try {
          var request = action(transaction.objectStore(storeName));
          request.onerror = function () { reject(new Error(storageError(request.error))); };
          request.onsuccess = function () { result = request.result; };
        } catch (error) {
          database.close();
          reject(error);
        }
      });
    });
  }

  function validate(item) {
    if (!window.forumOutbox || typeof window.forumOutbox.createItem !== "function") {
      throw new Error("Outbox state is unavailable.");
    }
    return window.forumOutbox.createItem(item);
  }

  function list() {
    return useStore("readonly", function (store) { return store.getAll(); }).then(function (items) {
      return (items || []).sort(function (left, right) { return right.createdAt.localeCompare(left.createdAt); });
    });
  }

  // Clear all: one transaction deletes every item canDiscard allows and resolves with the count.
  // Deciding here, not from the rendered list, keeps an item a background send has just moved
  // to "sending". A record too damaged to read is discarded too. Stops after timeoutMs, because
  // opening the database can wait on another tab.
  function discardAll(timeoutMs) {
    var step = "outbox clear all";
    function failed(message, cause) {
      var error = new Error(message);
      error.details = { step: step, error: cause };
      return error;
    }
    if (!window.forumOutbox || typeof window.forumOutbox.canDiscard !== "function") {
      return Promise.reject(failed("Outbox state is unavailable. Reload this page and try again.", "forumOutbox.canDiscard is missing"));
    }
    var work = openDatabase().then(function (database) {
      return new Promise(function (resolve, reject) {
        var removed = 0;
        var transaction = database.transaction(storeName, "readwrite");
        transaction.oncomplete = function () {
          database.close();
          resolve(removed);
        };
        transaction.onerror = transaction.onabort = function () {
          database.close();
          var cause = transaction.error;
          reject(failed(storageError(cause), cause ? (cause.name || "Error") + ": " + cause.message : "transaction aborted"));
        };
        var request = transaction.objectStore(storeName).openCursor();
        request.onsuccess = function () {
          var cursor = request.result;
          if (!cursor) return;
          var keep = false;
          try {
            keep = !window.forumOutbox.canDiscard(cursor.value);
          } catch (error) {
            keep = !!(cursor.value && cursor.value.state === "sending");
          }
          if (!keep) {
            cursor.delete();
            removed += 1;
          }
          cursor.continue();
        };
      });
    });
    var limit = timeoutMs || 10000;
    return new Promise(function (resolve, reject) {
      var timer = setTimeout(function () {
        reject(failed("Clearing the Outbox did not finish. Close other tabs of this site and try again.", "timed out after " + limit + " ms"));
      }, limit);
      work.then(function (count) {
        clearTimeout(timer);
        resolve(count);
      }, function (error) {
        clearTimeout(timer);
        if (!error.details) error.details = { step: step, error: (error.name || "Error") + ": " + error.message };
        reject(error);
      });
    });
  }

  window.forumOutboxStorage = {
    list: list,
    load: function (id) { return useStore("readonly", function (store) { return store.get(id); }); },
    save: function (item) { return useStore("readwrite", function (store) { return store.put(validate(item)); }); },
    remove: function (id) { return useStore("readwrite", function (store) { return store.delete(id); }); },
    discardAll: discardAll,
    clear: function () { return useStore("readwrite", function (store) { return store.clear(); }); },
    errorMessage: storageError
  };
})();
