/*
 * Clip, +URL and Rip: start a new thread from the page you're on.
 * KIND "clip" sends the selected text plus the page title and address,
 * "url" the page address, "selection" the selected text only.
 * Source of the bookmarklets on Tools -> Bookmarklets (docs/concepts/bookmarklets.md).
 * Browsers give the host of a Unicode domain in Punycode (башорг.рф is xn--80abh7bk0c.xn--p1ai),
 * so the address is sent with those labels decoded back to the name the site's owner chose.
 */
(function () {
  var ORIGIN = "https://zenmemes.com";
  var MODE = "same-window";
  var KIND = "clip";

  /* RFC 3492 Punycode decoding of one label without its xn-- prefix; throws on bad input. */
  function punycodeDecode(input) {
    var base = 36, tMin = 1, tMax = 26, skew = 38, damp = 700;
    var output = [], n = 128, i = 0, bias = 72;
    var basic = input.lastIndexOf("-");
    if (basic < 0) basic = 0;
    for (var j = 0; j < basic; j++) {
      output.push(input.charCodeAt(j));
    }
    var pos = basic > 0 ? basic + 1 : 0;
    while (pos < input.length) {
      var oldI = i, w = 1, k;
      for (k = base; ; k += base) {
        if (pos >= input.length) throw new Error("punycode");
        var c = input.charCodeAt(pos++);
        var digit = c >= 48 && c <= 57 ? c - 22 : c >= 65 && c <= 90 ? c - 65 : c >= 97 && c <= 122 ? c - 97 : base;
        if (digit >= base) throw new Error("punycode");
        i += digit * w;
        var t = k <= bias ? tMin : k >= bias + tMax ? tMax : k - bias;
        if (digit < t) break;
        w *= base - t;
      }
      var length = output.length + 1;
      var delta = oldI === 0 ? Math.floor((i - oldI) / damp) : Math.floor((i - oldI) / 2);
      delta += Math.floor(delta / length);
      for (k = 0; delta > ((base - tMin) * tMax) / 2; k += base) {
        delta = Math.floor(delta / (base - tMin));
      }
      bias = Math.floor(k + ((base - tMin + 1) * delta) / (delta + skew));
      n += Math.floor(i / length);
      i %= length;
      if (n > 0x10ffff) throw new Error("punycode");
      output.splice(i, 0, n);
      i++;
    }
    var units = [];
    for (j = 0; j < output.length; j++) {
      var cp = output[j];
      if (cp > 0xffff) {
        cp -= 0x10000;
        units.push(0xd800 + (cp >> 10), 0xdc00 + (cp & 0x3ff));
      } else {
        units.push(cp);
      }
    }
    return String.fromCharCode.apply(null, units);
  }

  /* The host with each xn-- label decoded; a label that fails to decode stays as it was. */
  function readableHost(host) {
    var labels = host.split(".");
    for (var j = 0; j < labels.length; j++) {
      if (/^xn--/i.test(labels[j])) {
        try {
          labels[j] = punycodeDecode(labels[j].slice(4));
        } catch (e) {}
      }
    }
    return labels.join(".");
  }

  /* The page address with a Punycode host shown in its Unicode form. */
  function readableUrl(href, host) {
    var marker = "//" + host;
    var at = host ? href.indexOf(marker) : -1;
    if (at < 0) return href;
    var start = at + 2;
    return href.slice(0, start) + readableHost(host) + href.slice(start + host.length);
  }

  function composeUrl(baseOrigin, kind) {
    var selection = "";
    if (window.getSelection) {
      selection = window.getSelection().toString().trim();
    }
    var title = document.title || "";
    var currentUrl = readableUrl(window.location.href || "", window.location.hostname || "");
    var subject = title;
    var body = "";

    if (kind === "url") {
      body = currentUrl;
    } else if (kind === "selection") {
      body = selection;
    } else {
      body = selection;
      if (title) {
        body += (body ? "\n\n" : "") + title;
      }
      if (currentUrl) {
        body += (body ? "\n" : "") + currentUrl;
      }
    }

    return (
      baseOrigin +
      "/compose/thread?board_tags=general&subject=" +
      encodeURIComponent(subject) +
      "&body=" +
      encodeURIComponent(body)
    );
  }

  var u = composeUrl(ORIGIN, KIND);
  if (!u) return;
  if (MODE === "new-window") {
    window.open(u, "_blank", "noopener");
  } else {
    window.location = u;
  }
})();
