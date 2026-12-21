import { execFileSync } from "node:child_process";
import {
	copyFileSync,
	existsSync,
	mkdirSync,
	mkdtempSync,
	readdirSync,
	statSync,
} from "node:fs";
import { createRequire } from "node:module";
import { dirname, join } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import { installProductionDependencies } from "./shared-hosting/composer.mjs";

const root = fileURLToPath(new URL("..", import.meta.url));
const frontend = join(root, "KiberOne");
const backend = join(root, "KiberOneYii2");
const templates = join(root, "scripts", "shared-hosting");
const outputRoot = join(root, "_bundles");

const requireFrontend = createRequire(join(frontend, "package.json"));
const viteModule = requireFrontend.resolve("vite");

mkdirSync(outputRoot, { recursive: true });
const output = mkdtempSync(join(outputRoot, "kiberone-update-"));
const webRoot = join(output, "public_html");
const yiiRoot = join(output, "KiberOneYii2");

for (const key of Object.keys(process.env)) {
	if (key.startsWith("VITE_")) delete process.env[key];
}
process.env.VITE_SHARED_HOSTING = "true";
process.env.ENV_GUARD_SKIP_ENV_FILES = "true";
process.env.NODE_ENV = "production";

execFileSync(process.execPath, ["scripts/validate-production-env.mjs"], {
	cwd: frontend,
	stdio: "inherit",
});

const { build } = await import(pathToFileURL(viteModule).href);
await build({
	root: frontend,
	mode: "production",
	envDir: false,
	base: "/",
	build: { outDir: webRoot, sourcemap: false },
});

function copyFile(source, target) {
	if (!statSync(source).isFile())
		throw new Error(`Not a regular file: ${source}`);
	mkdirSync(dirname(target), { recursive: true });
	copyFileSync(source, target);
}

function copyRecursive(source, target) {
	if (statSync(source).isDirectory()) {
		mkdirSync(target, { recursive: true });
		for (const entry of readdirSync(source)) {
			copyRecursive(join(source, entry), join(target, entry));
		}
	} else {
		copyFile(source, target);
	}
}

const skippedDirectories = new Set([
	"runtime",
	"tests",
	"vendor",
	"web",
	"node_modules",
]);
const projectFiles = [];
function walkFiles(dir, prefix = "") {
	for (const entry of readdirSync(dir, { withFileTypes: true })) {
		const full = join(dir, entry.name);
		const relative = prefix ? prefix + "/" + entry.name : entry.name;
		if (entry.isDirectory()) {
			if (skippedDirectories.has(entry.name)) continue;
			walkFiles(full, relative);
		} else {
			projectFiles.push(relative);
		}
	}
}
for (const app of ["backend", "common", "console"]) {
	walkFiles(join(backend, app), app);
}

const localConfigPattern =
	/^(?:backend|common|console)\/config\/(?:.*-local|test|test-local|codeception-local|__autocomplete)\.php$/;
for (const file of projectFiles) {
	const source = join(backend, file);
	if (!existsSync(source)) continue;
	if (localConfigPattern.test(file)) continue;
	if (
		/^(?:backend|common|console)\/.*\.php$/.test(file) ||
		/^backend\/.*\.(?:css|js|json)$/.test(file)
	) {
		copyFile(source, join(yiiRoot, file));
	}
}

for (const asset of ["backend/web/css", "backend/web/js"]) {
	const dir = join(backend, asset);
	if (existsSync(dir))
		copyRecursive(
			dir,
			join(webRoot, asset.replace("backend/web/", "backend/")),
		);
}
copyFile(
	join(backend, "backend/web/index.php"),
	join(yiiRoot, "backend/web/index.php"),
);
if (existsSync(join(backend, "backend/web/assets/fancybox"))) {
	copyRecursive(
		join(backend, "backend/web/assets/fancybox"),
		join(webRoot, "backend/assets/fancybox"),
	);
}
for (const file of ["favicon.ico", "robots.txt", "openapi.yaml"]) {
	const source = join(backend, "backend/web", file);
	if (existsSync(source)) copyFile(source, join(webRoot, "backend", file));
}
for (const file of ["composer.json", "composer.lock"]) {
	copyFile(join(backend, file), join(yiiRoot, file));
}
if (existsSync(join(backend, ".htaccess"))) {
	copyFile(join(backend, ".htaccess"), join(yiiRoot, ".htaccess"));
}

const baseline = "console/schema/kiberone_baseline.sql";
copyFile(join(backend, baseline), join(yiiRoot, baseline));
copyFile(join(backend, "yii"), join(yiiRoot, "yii"));
copyFile(join(templates, ".htaccess"), join(webRoot, ".htaccess"));
copyFile(
	join(templates, "backend-index.php"),
	join(webRoot, "backend", "index.php"),
);
copyFile(join(templates, "backup.sh"), join(yiiRoot, "scripts", "backup.sh"));

const frontendFonts = join(frontend, "src", "assets", "fonts");
if (existsSync(frontendFonts)) {
	for (const file of readdirSync(frontendFonts)) {
		if (/^Poppins-.*\.ttf$/.test(file)) {
			copyFile(
				join(frontendFonts, file),
				join(webRoot, "backend", "assets", "fonts", file),
			);
		}
	}
}

installProductionDependencies(yiiRoot);

const archive = join(output, "KiberOne-shared-hosting-update.tar.gz");
execFileSync(
	"tar",
	[
		"-czf",
		archive,
		"--exclude=.env",
		"--exclude=.git",
		"-C",
		output,
		"KiberOneYii2",
		"public_html",
	],
	{
		stdio: "inherit",
	},
);

console.log(`Архив обновления: ${archive}`);

export { output, archive };
