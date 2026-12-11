/* Generated from templates/definitions/*.html by ./v3 render-definitions. Edit the definitions, not this file. */
(function (root) {
  "use strict";
  root.forumRender = root.forumRender || {};
  var defs = root.forumRender.definitions = {};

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
})(typeof window !== "undefined" ? window : globalThis);
