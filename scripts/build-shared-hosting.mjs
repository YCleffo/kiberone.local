import { execFileSync, execSync } from 'node:child_process'
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readdirSync, statSync } from 'node:fs'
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
const output = mkdtempSync(join(outputRoot, 'kiberone-shared-'))
const webRoot = join(output, 'public_html')
const yiiRoot = join(output, 'KiberOneYii2')

// A hosting build uses its own public configuration regardless of local .env files.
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

const files = []
function walkFiles(dir, prefix = '') {
    for (const entry of readdirSync(dir, { withFileTypes: true })) {
        const full = join(dir, entry.name)
        const relative = prefix ? prefix + '/' + entry.name : entry.name
        if (entry.isDirectory()) {
            if (entry.name === 'runtime' || entry.name === 'tests' || entry.name === 'vendor' || entry.name === 'web' || entry.name === 'node_modules') continue
            walkFiles(full, relative)
        } else {
            files.push(relative)
        }
    }
}
for (const app of ['backend', 'common', 'console']) {
    walkFiles(join(backend, app), app)
}
for (const file of files) {
    const source = join(backend, file)
    if (!existsSync(source)) continue
    if (/^(?:backend|common|console)\/config\/.*(?:-local|test|__autocomplete)\.php$/.test(file)) continue
    if (/^(?:backend|common|console)\/.*\.php$/.test(file) || /^backend\/.*\.(?:css|js|json)$/.test(file)) {
        copyFile(source, join(yiiRoot, file))
    }
}
function copyRecursive(source, target) {
    if (statSync(source).isDirectory()) {
        mkdirSync(target, { recursive: true })
        for (const entry of readdirSync(source)) copyRecursive(join(source, entry), join(target, entry))
    } else {
        mkdirSync(dirname(target), { recursive: true })
        copyFileSync(source, target)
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
for (const file of ['composer.json', 'composer.lock']) {
    copyFile(join(backend, file), join(yiiRoot, file))
}
const favicon = join(backend, 'backend/web/favicon.ico')
if (existsSync(favicon)) copyFile(favicon, join(webRoot, 'backend/favicon.ico'))

const baseline = 'console/schema/kiberone_baseline.sql'
copyFile(join(backend, baseline), join(yiiRoot, baseline))

const production = join(templates, 'config')
for (const app of ['backend', 'common', 'console']) {
    for (const file of ['main-local.php', 'params-local.php']) {
        const config = join(app, 'config', file)
        copyFile(join(production, config), join(yiiRoot, config))
    }
}
copyFile(join(production, 'yii'), join(yiiRoot, 'yii'))
copyFile(join(templates, 'backend.env.example'), join(yiiRoot, '.env.example'))
copyFile(join(templates, '.htaccess'), join(webRoot, '.htaccess'))
copyFile(join(templates, 'backend-index.php'), join(webRoot, 'backend', 'index.php'))
copyFile(join(templates, 'backup.sh'), join(yiiRoot, 'scripts', 'backup.sh'))
copyFile(join(templates, 'cron.example'), join(yiiRoot, 'scripts', 'cron.example'))
copyFile(join(templates, 'DEPLOY.md'), join(output, 'DEPLOY.md'))

const frontendFonts = join(frontend, 'src', 'assets', 'fonts')
for (const file of readdirSync(frontendFonts)) {
    if (/^Poppins-.*\.ttf$/.test(file)) {
        copyFile(join(frontendFonts, file), join(webRoot, 'backend', 'assets', 'fonts', file))
    }
}

for (const writable of [join(yiiRoot, 'backend', 'runtime'), join(yiiRoot, 'console', 'runtime'),
    join(webRoot, 'backend', 'assets'), join(webRoot, 'backend', 'uploads')]) {
    mkdirSync(writable, { recursive: true })
}

execSync('composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader', {
    cwd: yiiRoot,
    stdio: 'inherit'
})

const database = join(output, 'database.sql')
if (process.env.SKIP_DATABASE_EXPORT === '1') {
    console.log('SKIP_DATABASE_EXPORT=1: database export skipped')
} else {
    execFileSync('php', [join(templates, 'export-database.php'), database], { cwd: root, stdio: 'inherit' })
}

const archive = join(output, 'KiberOne-shared-hosting.tar.gz')
execFileSync('tar', [
    '-czf', archive, '--exclude=.env', '--exclude=.git', '-C', output,
    'KiberOneYii2', 'public_html', 'DEPLOY.md'
], {
    stdio: 'inherit'
})
console.log(`Shared hosting package: ${archive}`)
console.log(`Database import: ${database}`)
