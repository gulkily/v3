/* Browser check (/diagnostics/), basic lines: runs before diagnostics.js, for browsers whose
   JavaScript can't run that file, such as Netscape 3 and 4. One syntax error stops a whole
   script, so this is its own file, in the syntax of Pollyanna's jstest1: named functions and ==,
   and no try, in, ===, regular expressions, function expressions or literals. It fills the report box
   through its form, because Netscape can't change other parts of a page. diagnostics.js then
   replaces these lines, drops "full check" and removes the error handler. */
var basicBox = 0;
var basicAgent = navigator.userAgent;

function basicLine(key, value) {
  return "\n" + key + ": " + value;
}

function basicFeatures() {
  var names = "";
  if (document.getElementById) names += ", getElementById";
  if (document.createElement) names += ", createElement";
  if (document.body && document.body.innerHTML) names += ", innerHTML";
  if (window.XMLHttpRequest) names += ", XMLHttpRequest";
  if (document.all) names += ", document.all";
  if (document.layers) names += ", document.layers";
  return names == "" ? "none" : names.substring(2, names.length);
}

/* diagnostics.js didn't parse or stopped: the report gets the error instead of a popup. */
function basicError(message) {
  var line = "full check: failed";
  var start = basicBox ? basicBox.value.lastIndexOf(line) : -1;
  if (start == -1 || start + line.length != basicBox.value.length) return false;
  basicBox.value += " (" + message + ")";
  return true;
}

function basicTimer() {
  if (basicBox && basicBox.value.indexOf("full check: failed") != -1) {
    basicBox.value += basicLine("timer", "works");
  }
}

function basicCheck() {
  var now = new Date();
  var report = basicBox.value;
  var end = report.lastIndexOf("javascript: ");
  if (end == -1) return;
  report = report.substring(0, end) + "javascript: on";
  if (report.indexOf(basicAgent) == -1) report += basicLine("browser seen by script", basicAgent);
  if (navigator.language) {
    report += basicLine("language", navigator.language);
  } else if (navigator.userLanguage) {
    report += basicLine("language", navigator.userLanguage);
  }
  report += basicLine("at", now.toGMTString());
  if (window.screen) report += basicLine("screen", screen.width + "x" + screen.height);
  report += basicLine("basic features", basicFeatures());
  report += basicLine("full check", "failed");
  basicBox.value = report;
  /* As in jstest1: Internet Explorer 3 can't take setTimeout. */
  if (basicAgent.indexOf("MSIE 3.") == -1) window.setTimeout("basicTimer()", 500);
}

window.onerror = basicError;
if (document.check && document.check.report) {
  basicBox = document.check.report;
  basicCheck();
}
