// Board search (search_pending): the Search button reads "Searching…" as soon as the form is sent,
// so a slow results page doesn't look like nothing happened. The form still submits natively; the
// button stays enabled so a changed term can be sent again. A page restored by Back gets its
// button back.
(function () {
  "use strict";
  var form = document.querySelector(".board-search form[role=\"search\"]");
  var button = form && form.querySelector("button[type=\"submit\"]");
  if (!button) return;
  var label = button.textContent;

  form.addEventListener("submit", function (event) {
    if (event.defaultPrevented) return;
    button.textContent = "Searching…";
    button.setAttribute("aria-busy", "true");
  });

  window.addEventListener("pageshow", function (event) {
    if (!event.persisted) return;
    button.textContent = label;
    button.removeAttribute("aria-busy");
  });
})();
