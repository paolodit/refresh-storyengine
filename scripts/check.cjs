// No npm installation, WordPress, network or credentials needed.
const { readdirSync, readFileSync } = require("node:fs");
const { spawnSync } = require("node:child_process");
const path = require("node:path");
const assert = require("node:assert/strict");

const root = path.resolve(__dirname, "..");
const php = process.env.RSE_PHP || "php";
function files(dir) {
	return readdirSync(path.join(root, dir), { withFileTypes:true })
		.flatMap(item => item.isDirectory() ? files(dir + "/" + item.name) : [dir + "/" + item.name])
		.sort();
}
function run(tool, args, quiet = false) {
	const out = spawnSync(tool, args, {cwd:root, encoding:"utf8"});
	if (out.error) throw out.error;
	if (!quiet || out.status) process.stdout.write(out.stdout);
	if (out.stderr) process.stderr.write(out.stderr);
	if (out.status !== 0) throw Error("Failed: " + args.join(" "));
}
const tests = files("tests");
const scripts = [...files("assets/js"), ...files("scripts"), ...tests];
const includes = ["refresh-storyengine.php", ...files("includes"), ...scripts];
const main = readFileSync(path.join(root,"refresh-storyengine.php"),"utf8");
const version = main.match(/Version: (\d+\.\d+\.\d+)/)[1];
assert(main.includes("define( 'RSE_VERSION', '" + version + "' )"));
assert(readFileSync(path.join(root,"README.md"),"utf8").includes("Version: `" + version + "`"));
assert(readFileSync(path.join(root,"CHANGELOG.md"),"utf8").split(/\r?\n/).includes("## " + version));
for(const file of includes) {
	if(file.endsWith(".php")) run(php,["-l",file],true);
	if(/\.c?js$/.test(file)) run(process.execPath,["--check",file],true);
}
const smoke = tests.filter(f=>/-smoke\.(php|js)$/.test(f));
for(const file of smoke) run(file.endsWith(".php") ? php : process.execPath,[file]);
console.log("StoryEngine "+version+": syntax, release metadata and "+smoke.length+" tests passed.");
