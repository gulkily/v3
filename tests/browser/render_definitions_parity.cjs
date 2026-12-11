// Renders render-definition cases in node for RenderDefinitionsParityTest (render_definitions cycle).
// Input (stdin, JSON): { cases: [{ definition?: name, source?: compiled function, data, context }] }.
// Output (stdout, JSON): the HTML of each case, in order, or { error } for a case that threw.
"use strict";

const fs = require("fs");
const path = require("path");
const vm = require("vm");

const assets = path.join(__dirname, "..", "..", "public", "assets", "render");
vm.runInThisContext(fs.readFileSync(path.join(assets, "helpers.js"), "utf8"), { filename: "helpers.js" });
vm.runInThisContext(fs.readFileSync(path.join(assets, "definitions.js"), "utf8"), { filename: "definitions.js" });

const input = JSON.parse(fs.readFileSync(0, "utf8"));
const render = globalThis.forumRender;
const results = input.cases.map((testCase) => {
  try {
    const helpers = render.helpers(testCase.context);
    const definition = testCase.source
      ? new Function("root", "defs", "return " + testCase.source)(globalThis, render.definitions)
      : render.definitions[testCase.definition];
    if (typeof definition !== "function") return { error: "no definition " + testCase.definition };
    return definition(testCase.data, helpers);
  } catch (error) {
    return { error: String(error && error.stack || error) };
  }
});
process.stdout.write(JSON.stringify(results));
