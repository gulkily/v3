/* Welcome page (/welcome/): adds the browser check, then Enter for a browser that can run the full
   site. WelcomePage inlines this file at the end of the page, so it runs before first paint. It must
   run in IE6 without an error: no const, arrow functions, trailing commas, forEach, textContent or
   attribute selectors. The check asks what the browser can do, never its name, and leaves storage
   out because private windows can block storage in good browsers. */
(function () {
  if (!document.getElementById || !document.createElement) return;
  var checks = document.getElementById("welcome-checks");
  var links = document.getElementById("welcome-links");
  var full = document.getElementById("welcome-full");
  if (!checks || !links || !full) return;

  function report(words) {
    var line = document.createElement("li");
    line.appendChild(document.createTextNode(words));
    checks.appendChild(line);
  }

  if (!document.querySelector || !window.addEventListener) {
    report("A version for this browser is under construction");
    return;
  }
  report("Browser works");

  var enter = document.createElement("button");
  enter.type = "button";
  enter.style.fontSize = "1.25em";
  enter.style.padding = "0.4em 1.4em";
  enter.appendChild(document.createTextNode("Enter"));
  enter.onclick = function () {
    window.location.href = "/home/";
  };
  var row = document.createElement("p");
  row.appendChild(enter);
  links.parentNode.insertBefore(row, links);
  full.parentNode.removeChild(full);
})();
