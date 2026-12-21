import { execFileSync } from "node:child_process";
import { existsSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { parseArgs } from "node:util";
import {
	checkSsh,
	loadSshConfig,
	deployArchive,
} from "./shared-hosting/ssh.mjs";

const root = fileURLToPath(new URL("../", import.meta.url));
const configFile = join(root, "scripts", ".env.ssh");
const outputRoot = join(root, "_bundles");
const requiredFiles = [
	"public_html/index.html",
	"public_html/backend/index.php",
	"KiberOneYii2/backend/web/index.php",
	"KiberOneYii2/common/config/env.php",
	"KiberOneYii2/console/schema/kiberone_baseline.sql",
	"KiberOneYii2/yii",
	"KiberOneYii2/composer.json",
	"KiberOneYii2/vendor/autoload.php",
];

const protectedUpdatePaths = [
	/^KiberOneYii2\/(?:backend|common|console)\/config\/(?:.*-local|test|__autocomplete)\.php$/i,
	/^KiberOneYii2\/(?:backend|console)\/runtime(?:\/|$)/i,
	/^KiberOneYii2\/backend\/web\/uploads(?:\/|$)/i,
	/^public_html\/backend\/uploads(?:\/|$)/i,
	/^KiberOneYii2\/backups(?:\/|$)/i,
	/(?:^|\/)private-media(?:\/|$)/i,
];

function help() {
	console.log(`KiberOne — сборка и SSH

npm run host -- [flags]

  без флагов      Собрать, отправить архив, распаковать и обновить БД
  -l, --latest    Развернуть последнюю готовую сборку
  -b, --build     Только локальная сборка
  -t, --test      Проверить SSH и каталог сайта
  -h, --help      Справка

Настройки: scripts/.env.ssh.
`);
}
function latestBundle() {
	const prefix = "kiberone-update-";
	const archiveName = "KiberOne-shared-hosting-update.tar.gz";
	if (!existsSync(outputRoot))
		throw new Error("No hosting packages found. Build without -l first.");
	const packages = readdirSync(outputRoot, { withFileTypes: true })
		.filter((entry) => entry.isDirectory() && entry.name.startsWith(prefix))
		.map((entry) => {
			const output = join(outputRoot, entry.name);
			return {
				output,
				archive: join(output, archiveName),
			};
		})
		.filter((bundle) => existsSync(bundle.archive))
		.sort(
			(a, b) => statSync(b.archive).mtimeMs - statSync(a.archive).mtimeMs,
		);
	if (!packages.length)
		throw new Error(
			"No completed hosting package found. Build without -l first.",
		);
	return packages[0];
}

function archiveEntries(archive) {
	return execFileSync("tar", ["-tzf", archive], {
		encoding: "utf8",
		maxBuffer: 32 * 1024 * 1024,
	})
		.split(/\r?\n/)
		.filter(Boolean);
}

function validateEntries(entries) {
	for (const entry of entries) {
		if (
			entry.startsWith("/") ||
			entry.includes("\\") ||
			entry.split("/").includes("..") ||
			/[\x00-\x1f\x7f]/.test(entry)
		)
			throw new Error(`Unsafe archive path: ${entry}`);
		if (!/^(?:KiberOneYii2\/|public_html\/)/.test(entry)) {
			throw new Error(`Unexpected archive path: ${entry}`);
		}
		if (protectedUpdatePaths.some((pattern) => pattern.test(entry))) {
			throw new Error(`Protected update path: ${entry}`);
		}
		if (
			/(?:^|\/)\.env(?:\.|$)/i.test(entry) ||
			/^public_html\/.*\.sql$/i.test(entry)
		) {
			throw new Error(`Private file in package: ${entry}`);
		}
	}
	for (const path of requiredFiles) {
		if (!entries.includes(path))
			throw new Error(`Package is missing ${path}`);
	}
}

async function main() {
	const { values: flags } = parseArgs({
		options: {
			latest: { type: "boolean", short: "l" },
			build: { type: "boolean", short: "b" },
			test: { type: "boolean", short: "t" },
			help: { type: "boolean", short: "h" },
		},
	});
	if (flags.help) return help();
	if (flags.test) return checkSsh(loadSshConfig(configFile));
	const config = flags.build ? null : loadSshConfig(configFile);
	if (config) checkSsh(config);
	const bundle = flags.latest
		? latestBundle()
		: await import("./update-shared-hosting.mjs");
	const entries = archiveEntries(bundle.archive);
	validateEntries(entries);
	console.log(`Пакет: ${bundle.output}`);
	if (flags.build) return;
	deployArchive(config, bundle.archive);
}
main().catch((error) => {
	console.error(error.message);
	process.exitCode = 1;
});
