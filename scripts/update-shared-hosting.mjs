import { execFileSync, execSync } from 'node:child_process'
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, statSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, join } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const root = fileURLToPath(new URL('..', import.meta.url))
const frontend = join(root, 'KiberOne')
const backend = join(root, 'KiberOneYii2')
const templates = join(root, 'scripts', 'shared-hosting')
const outputRoot = join(root, '_bundles')

const requireFrontend = createRequire(join(frontend, 'package.json'))
const viteModule = requireFrontend.resolve('vite')

mkdirSync(outputRoot, { recursive: true })
const output = mkdtempSync(join(outputRoot, 'kiberone-update-'))
const webRoot = join(output, 'public_html')
const yiiRoot = join(output, 'KiberOneYii2')

for (const key of Object.keys(process.env)) {
    if (key.startsWith('VITE_')) delete process.env[key]
}
process.env.VITE_SHARED_HOSTING = 'true'
process.env.ENV_GUARD_SKIP_ENV_FILES = 'true'
process.env.NODE_ENV = 'production'

execFileSync(process.execPath, ['scripts/validate-production-env.mjs'], {
    cwd: frontend,
    stdio: 'inherit'
})

const { build } = await import(pathToFileURL(viteModule).href)
await build({
    root: frontend,
    mode: 'production',
    envDir: false,
    base: '/',
    build: { outDir: webRoot, sourcemap: false }
})

function copyFile(source, target) {
    if (!statSync(source).isFile()) throw new Error(`Not a regular file: ${source}`)
    mkdirSync(dirname(target), { recursive: true })
    copyFileSync(source, target)
}

function copyRecursive(source, target) {
    if (statSync(source).isDirectory()) {
        mkdirSync(target, { recursive: true })
        for (const entry of readdirSync(source)) {
            copyRecursive(join(source, entry), join(target, entry))
        }
    } else {
        copyFile(source, target)
    }
}

const skippedDirectories = new Set(['runtime', 'tests', 'vendor', 'web', 'node_modules'])
const projectFiles = []
function walkFiles(dir, prefix = '') {
    for (const entry of readdirSync(dir, { withFileTypes: true })) {
        const full = join(dir, entry.name)
        const relative = prefix ? prefix + '/' + entry.name : entry.name
        if (entry.isDirectory()) {
            if (skippedDirectories.has(entry.name)) continue
            walkFiles(full, relative)
        } else {
            projectFiles.push(relative)
        }
    }
}
for (const app of ['backend', 'common', 'console']) {
    walkFiles(join(backend, app), app)
}

const localConfigPattern = /^(?:backend|common|console)\/config\/(?:.*-local|test|test-local|codeception-local|__autocomplete)\.php$/
for (const file of projectFiles) {
    const source = join(backend, file)
    if (!existsSync(source)) continue
    if (localConfigPattern.test(file)) continue
    if (/^(?:backend|common|console)\/.*\.php$/.test(file) || /^backend\/.*\.(?:css|js|json)$/.test(file)) {
        copyFile(source, join(yiiRoot, file))
    }
}

for (const asset of ['backend/web/css', 'backend/web/js']) {
    const dir = join(backend, asset)
    if (existsSync(dir)) copyRecursive(dir, join(webRoot, asset.replace('backend/web/', 'backend/')))
}
copyFile(join(backend, 'backend/web/index.php'), join(yiiRoot, 'backend/web/index.php'))
if (existsSync(join(backend, 'backend/web/assets/fancybox'))) {
    copyRecursive(join(backend, 'backend/web/assets/fancybox'), join(webRoot, 'backend/assets/fancybox'))
}
for (const file of ['favicon.ico', 'robots.txt', 'openapi.yaml']) {
    const source = join(backend, 'backend/web', file)
    if (existsSync(source)) copyFile(source, join(webRoot, 'backend', file))
}
for (const file of ['composer.json', 'composer.lock']) {
    copyFile(join(backend, file), join(yiiRoot, file))
}
if (existsSync(join(backend, '.htaccess'))) {
    copyFile(join(backend, '.htaccess'), join(yiiRoot, '.htaccess'))
}

const baseline = 'console/schema/kiberone_baseline.sql'
copyFile(join(backend, baseline), join(yiiRoot, baseline))
copyFile(join(templates, 'config', 'yii'), join(yiiRoot, 'yii'))
copyFile(join(templates, 'backend.env.example'), join(yiiRoot, '.env.example'))
copyFile(join(templates, '.htaccess'), join(webRoot, '.htaccess'))
copyFile(join(templates, 'backend-index.php'), join(webRoot, 'backend', 'index.php'))
copyFile(join(templates, 'backup.sh'), join(yiiRoot, 'scripts', 'backup.sh'))
copyFile(join(templates, 'cron.example'), join(yiiRoot, 'scripts', 'cron.example'))
copyFile(join(templates, 'DEPLOY.md'), join(output, 'DEPLOY.md'))

const frontendFonts = join(frontend, 'src', 'assets', 'fonts')
if (existsSync(frontendFonts)) {
    for (const file of readdirSync(frontendFonts)) {
        if (/^Poppins-.*\.ttf$/.test(file)) {
            copyFile(join(frontendFonts, file), join(webRoot, 'backend', 'assets', 'fonts', file))
        }
    }
}

execSync('composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader', {
    cwd: yiiRoot,
    stdio: 'inherit'
})

const database = join(output, 'database-update.sql')
if (process.env.SKIP_DATABASE_EXPORT === '1') {
    console.log('SKIP_DATABASE_EXPORT=1: database update export skipped')
} else {
    execFileSync('php', [join(templates, 'export-database.php'), database, '--update'], { cwd: root, stdio: 'inherit' })
    const sql = readFileSync(database, 'utf8')
    const forbiddenSql = [
        [/\bDROP\s+(?:TABLE|DATABASE|SCHEMA)\b/i, 'DROP'],
        [/\bTRUNCATE\b/i, 'TRUNCATE'],
        [/\bDELETE\s+FROM\b/i, 'DELETE'],
        [/\bREPLACE\s+INTO\b/i, 'REPLACE'],
        [/\bUPDATE\s+`/i, 'UPDATE'],
        [/\bINSERT\s+INTO\b/i, 'plain INSERT']
    ]
    for (const [pattern, reason] of forbiddenSql) {
        if (pattern.test(sql)) throw new Error(`Update SQL contains forbidden ${reason} statement`)
    }
    if (!sql.includes('CREATE TABLE IF NOT EXISTS') || !sql.includes('INSERT IGNORE INTO')) {
        throw new Error('Update SQL must create missing tables and insert only missing rows')
    }
}

const archive = join(output, 'KiberOne-shared-hosting-update.tar.gz')
const archiveItems = ['KiberOneYii2', 'public_html', 'DEPLOY.md']
if (existsSync(database)) archiveItems.push('database-update.sql')
execFileSync('tar', [
    '-czf', archive, '--exclude=.env', '--exclude=.git', '-C', output,
    ...archiveItems
], {
    stdio: 'inherit'
})

const archiveEntries = execFileSync('tar', ['-tzf', archive], { encoding: 'utf8' })
    .split(/\r?\n/)
    .filter(Boolean)
const protectedRules = [
    [/(?:^|\/)\.env$/, 'env file'],
    [/^KiberOneYii2\/(?:backend|common|console)\/config\/(?:main-local|params-local|test|test-local|codeception-local|__autocomplete)\.php$/, 'local config'],
    [/^KiberOneYii2\/(?:backend|console)\/runtime(?:\/|$)/, 'runtime'],
    [/^KiberOneYii2\/backend\/web\/uploads(?:\/|$)/, 'uploads'],
    [/^public_html\/backend\/uploads(?:\/|$)/, 'uploads'],
    [/^KiberOneYii2\/backups(?:\/|$)/, 'backups'],
    [/(?:^|\/)private-media(?:\/|$)/, 'private media'],
    [/^public_html\/(?:.*\/)?database(?:-update)?\.sql$/, 'database dump inside webroot']
]
for (const entry of archiveEntries) {
    for (const [pattern, reason] of protectedRules) {
        if (pattern.test(entry)) throw new Error(`Update archive contains protected ${reason}: ${entry}`)
    }
}
for (const required of [
    'public_html/index.html',
    'public_html/backend/index.php',
    'KiberOneYii2/backend/web/index.php',
    'KiberOneYii2/common/config/env.php',
    'KiberOneYii2/composer.json'
]) {
    if (!archiveEntries.includes(required)) throw new Error(`Update archive is missing required file: ${required}`)
}

console.log(`Shared hosting update package: ${archive}`)
if (existsSync(database)) {
    console.log(`Database update SQL (safe merge): ${database}`)
}
console.log('Preserved on server (not in archive): .env, config/main-local.php, config/params-local.php, runtime/, uploads/, private-media/, backups/')
console.log('Apply over the existing site root, then import database-update.sql into the current database (missing tables/columns/rows are added, existing data is kept).')
console.log('After import run on the server: cd KiberOneYii2 && php yii migrate --interactive=0 && php yii project/schema-check')
