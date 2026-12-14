import fs from 'node:fs'
import path from 'node:path'
import process from 'node:process'

const projectRoot = process.cwd()
const sourceRoot = path.join(projectRoot, 'src')
const extensions = new Set(['.js', '.ts', '.vue'])
const aliases = new Map([
    ['@/', sourceRoot],
    ['@app/', path.join(sourceRoot, 'app')],
    ['@auth/', path.join(sourceRoot, 'features/auth')],
    ['@calls/', path.join(sourceRoot, 'features/calls')],
    ['@chat/', path.join(sourceRoot, 'features/chat')],
    ['@features/', path.join(sourceRoot, 'features')],
    ['@homework/', path.join(sourceRoot, 'features/homework')],
    ['@legal/', path.join(sourceRoot, 'features/legal')],
    ['@media/', path.join(sourceRoot, 'features/media')],
    ['@notifications/', path.join(sourceRoot, 'features/notifications')],
    ['@parent/', path.join(sourceRoot, 'features/parent')],
    ['@profile/', path.join(sourceRoot, 'features/profile')],
    ['@settings/', path.join(sourceRoot, 'features/settings')],
    ['@shared/', path.join(sourceRoot, 'shared')],
    ['@staff/', path.join(sourceRoot, 'features/staff')],
    ['@storage/', path.join(sourceRoot, 'features/storage')],
    ['@student/', path.join(sourceRoot, 'features/student')],
    ['@vendor/', path.join(sourceRoot, 'vendor')]
])

const walk = (directory) =>
    fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const target = path.join(directory, entry.name)
        if (entry.isDirectory()) return walk(target)
        return entry.isFile() && extensions.has(path.extname(entry.name)) ? [target] : []
    })

const resolveSpecifier = (sourceFile, specifier) => {
    const cleanSpecifier = specifier.split(/[?#]/u, 1)[0]
    let target = null

    if (cleanSpecifier.startsWith('.')) {
        target = path.resolve(path.dirname(sourceFile), cleanSpecifier)
    } else {
        for (const [prefix, aliasRoot] of aliases) {
            if (cleanSpecifier.startsWith(prefix)) {
                target = path.join(aliasRoot, cleanSpecifier.slice(prefix.length))
                break
            }
        }
    }

    if (!target) return true

    return [
        target,
        `${target}.js`,
        `${target}.ts`,
        `${target}.vue`,
        `${target}.json`,
        path.join(target, 'index.js'),
        path.join(target, 'index.ts'),
        path.join(target, 'index.vue')
    ].some((candidate) => fs.existsSync(candidate))
}

const importPattern = /(?:\bfrom\s*|\bimport\s*\()\s*['"]([^'"]+)['"]/gu
const removedRootPattern = /(?:@\/(?:components|composables|router|services|stores|utils|views)\/|features\/shared\/)/gu
const failures = []

for (const sourceFile of walk(sourceRoot)) {
    const source = fs.readFileSync(sourceFile, 'utf8')
    for (const match of source.matchAll(importPattern)) {
        if (!resolveSpecifier(sourceFile, match[1])) {
            const line = source.slice(0, match.index).split(/\r\n|\r|\n/u).length
            failures.push(`${path.relative(projectRoot, sourceFile)}:${line} -> ${match[1]}`)
        }
    }

    for (const match of source.matchAll(removedRootPattern)) {
        const line = source.slice(0, match.index).split(/\r\n|\r|\n/u).length
        failures.push(`${path.relative(projectRoot, sourceFile)}:${line} -> removed source root ${match[0]}`)
    }
}

if (failures.length > 0) {
    console.error(`Import resolution failed (${failures.length}):`)
    console.error(failures.join('\n'))
    process.exit(1)
}

console.log('Import resolution check passed.')
