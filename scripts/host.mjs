import { execFileSync } from "node:child_process";
import { existsSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { parseArgs } from "node:util";
import { checkSsh, loadSshConfig, deployArchive } from "./shared-hosting/ssh.mjs";

const root = fileURLToPath(new URL("../", import.meta.url));
const configFile = join(root, "scripts", ".env.ssh");
const outputRoot = join(root, "_bundles");
const requiredFiles = [
	"public_html/index.html",
	"public_html/backend/index.php",
	"KiberOneYii2/backend/web/index.php",
	"KiberOneYii2/composer.json",
];

const protectedUpdatePaths = [
	/^KiberOneYii2\/(?:backend|common|console)\/config\/(?:main-local|params-local|test|test-local|codeception-local|__autocomplete)\.php$/i,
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
  -n, --dry-run   Проверить сборку без отправки
  -t, --test      Проверить SSH и каталог сайта
  -i, --install   Локальный пакет для новой установки
  -d, --db        Добавить SQL в локальную сборку
  -h, --help      Справка

Настройки: scripts/.env.ssh.
`)
}
function latestBundle(install) {
	const prefix = install ? "kiberone-shared-" : "kiberone-update-";
	const archiveName = install
		? "KiberOne-shared-hosting.tar.gz"
		: "KiberOne-shared-hosting-update.tar.gz";
	const databaseName = install ? "database.sql" : "database-update.sql";
	if (!existsSync(outputRoot))
		throw new Error("No hosting packages found. Build without -l first.");
	const packages = readdirSync(outputRoot, { withFileTypes: true })
		.filter((entry) => entry.isDirectory() && entry.name.startsWith(prefix))
		.map((entry) => {
			const output = join(outputRoot, entry.name);
			return {
				output,
				archive: join(output, archiveName),
				database: join(output, databaseName),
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

function validateEntries(entries, install) {
	for (const entry of entries) {
		if (
			entry.startsWith("/") ||
			entry.includes("\\") ||
			entry.split("/").includes("..") ||
			/[\x00-\x1f\x7f]/.test(entry)
		)
			throw new Error(`Unsafe archive path: ${entry}`);
		if (
			!/^(?:KiberOneYii2\/|public_html\/|DEPLOY\.md$|database-update\.sql$)/.test(
				entry,
			)
		) {
			throw new Error(`Unexpected archive path: ${entry}`);
		}
		if (
			!install &&
			protectedUpdatePaths.some((pattern) => pattern.test(entry))
		) {
			throw new Error(`Protected update path: ${entry}`);
		}
		if (
			/(?:^|\/)\.env$/i.test(entry) ||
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
    const { values: flags } = parseArgs({ options: {
        latest: { type: 'boolean', short: 'l' },
        build: { type: 'boolean', short: 'b' },
        'dry-run': { type: 'boolean', short: 'n' },
        test: { type: 'boolean', short: 't' },
        install: { type: 'boolean', short: 'i' },
        db: { type: 'boolean', short: 'd' },
        help: { type: 'boolean', short: 'h' }
    } })
    if (flags.help) return help()
    if (flags.test) return checkSsh(loadSshConfig(configFile))
    const localOnly = flags.build || flags['dry-run'] || flags.install || flags.db
    const config = localOnly ? null : loadSshConfig(configFile)
    if (config) checkSsh(config)
    process.env.SKIP_DATABASE_EXPORT = flags.db ? '0' : '1'
    const bundle = flags.latest ? latestBundle(flags.install) : await import(flags.install ? './build-shared-hosting.mjs' : './update-shared-hosting.mjs')
    const entries = archiveEntries(bundle.archive)
    validateEntries(entries, flags.install)
    console.log(`Пакет: ${bundle.output}`)
    if (localOnly) return
    if (entries.includes('database-update.sql')) throw new Error('В архиве есть SQL. Создай сборку без -d.')
    deployArchive(config, bundle.archive)
}
main().catch((error) => {
	console.error(error.message);
	process.exitCode = 1;
});
