// Catch broken local links and accidental dependencies in the offline edition.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const root = path.resolve(__dirname, "..");
const read = file => fs.readFileSync(path.join(root, file), "utf8");

function checkFile(file, url) {
	const local = decodeURIComponent(url.split(/[?#]/)[0]);
	if (!local) return;
	const target = path.resolve(root, path.dirname(file), local);
	assert(target.startsWith(root + path.sep) && fs.statSync(target).isFile(), file + ": " + local);
}

for (const file of ["README.md", "CONTRIBUTING.md", "SECURITY.md", "docs/demo/README.md",
	"docs/editor.md", "docs/integrations.md", "docs/photography.md", "docs/reference.md"]) {
	for (const [,url] of read(file).matchAll(/(?:\]\(|(?:href|src)=")([^"\s)]+)/g)) {
		if (!url.startsWith("https://")) checkFile(file, url);
	}
}
const file = "docs/demo/index.html";
const html = read(file);
assert(!/(?:https?:|file:|data:|localhost|wp-content|<iframe|<base\b|\bon\w+=)/i.test(html));
assert.deepEqual([...html.matchAll(/<script\b[^>]*>[\s\S]*?<\/script>/gi)].map(m => m[0]),
	['<script src="../../assets/js/cinema.js"></script>']);
for (const [,url] of html.matchAll(/(?:href|src)="([^"]+)"/g)) {
	if (url.startsWith("#")) assert(html.includes('id="' + url.slice(1) + '"'));
	else checkFile(file, url);
}
for (const [,url] of read("assets/css/edition.css").matchAll(/url\(["']?([^"')]+)/g)) {
	checkFile("assets/css/edition.css", url);
}
assert(html.includes("The Last <em>Light</em>") && html.includes("Mara, lighthouse keeper"));
assert(html.includes("rse-interview") && html.includes("rse-dissolve"));
console.log("Documentation links and offline reader checks passed.");
