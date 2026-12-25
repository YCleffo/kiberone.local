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

const staticImportPattern = /(?:\bfrom\s*|\bexport\s+[^;]*?\bfrom\s*|\bimport\s*)['"]([^'"]+)['"]/gu
const dynamicImportPattern = /\bimport\s*\(\s*['"]([^'"]+)['"]\s*\)/gu
const removedRootPattern =
    /(?:@\/(?:components|composables|router|services|stores|utils|views)\/|features\/shared\/)/gu
const aliasPrefixes = [...aliases.keys()]
const matchesKnownAlias = (specifier) =>
    aliasPrefixes.some(
        (prefix) => specifier === prefix.slice(0, -1) || specifier.startsWith(prefix)
    )
const resolvesInNodeModules = (specifier) => {
    const parts = specifier.split('/')
    const packageName = specifier.startsWith('@') ? parts.slice(0, 2).join('/') : parts[0]
    return packageName !== '' && fs.existsSync(path.join(projectRoot, 'node_modules', packageName))
}
const failures = []
const staticGraph = new Map()
const fullGraph = new Map()

const resolveImportTarget = (sourceFile, specifier) => {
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
    if (!target) return null
    const candidates = [
        target,
        `${target}.js`,
        `${target}.ts`,
        `${target}.vue`,
        `${target}.json`,
        path.join(target, 'index.js'),
        path.join(target, 'index.ts'),
        path.join(target, 'index.vue')
    ]
    return candidates.find((candidate) => fs.existsSync(candidate)) ?? null
}

for (const sourceFile of walk(sourceRoot)) {
    const source = fs.readFileSync(sourceFile, 'utf8')
    const staticDependencies = new Set()
    const allDependencies = new Set()
    const registerEdge = (specifier, matchIndex, isDynamic) => {
        const resolved = resolveImportTarget(sourceFile, specifier)
        if (resolved) {
            allDependencies.add(resolved)
            if (!isDynamic) staticDependencies.add(resolved)
        }
        const line = source.slice(0, matchIndex).split(/\r\n|\r|\n/u).length
        if (!resolveSpecifier(sourceFile, specifier)) {
            failures.push(`${path.relative(projectRoot, sourceFile)}:${line} -> ${specifier}`)
        } else if (
            specifier.startsWith('@') &&
            !matchesKnownAlias(specifier) &&
            !resolvesInNodeModules(specifier)
        ) {
            failures.push(
                `${path.relative(projectRoot, sourceFile)}:${line} -> unknown alias ${specifier}`
            )
        }
    }
    for (const match of source.matchAll(staticImportPattern))
        registerEdge(match[1], match.index, false)
    for (const match of source.matchAll(dynamicImportPattern))
        registerEdge(match[1], match.index, true)

    for (const match of source.matchAll(removedRootPattern)) {
        const line = source.slice(0, match.index).split(/\r\n|\r|\n/u).length
        failures.push(
            `${path.relative(projectRoot, sourceFile)}:${line} -> removed source root ${match[0]}`
        )
    }
    staticGraph.set(sourceFile, staticDependencies)
    fullGraph.set(sourceFile, allDependencies)
}

if (failures.length > 0) {
    console.error(`Import resolution failed (${failures.length}):`)
    console.error(failures.join('\n'))
    process.exit(1)
}

const findCycle = (dependencyGraph) => {
    const cycle = []
    const visiting = new Set()
    const visited = new Set()
    const visit = (file, stack) => {
        if (visiting.has(file)) {
            const index = stack.indexOf(file)
            cycle.push(...stack.slice(index >= 0 ? index : 0), file)
            return true
        }
        if (visited.has(file)) return false
        visiting.add(file)
        for (const dependency of dependencyGraph.get(file) ?? []) {
            if (visit(dependency, [...stack, file])) {
                visiting.delete(file)
                return true
            }
        }
        visiting.delete(file)
        visited.add(file)
        return false
    }

    for (const file of dependencyGraph.keys()) {
        if (visit(file, [])) break
    }
    return cycle
}

const formatCycle = (cycle) =>
    cycle.map((file) => path.relative(projectRoot, file).replaceAll('\\', '/')).join(' -> ')

const staticCycle = findCycle(staticGraph)
if (staticCycle.length > 0) {
    console.error(`Circular dependency detected: ${formatCycle(staticCycle)}`)
    process.exit(1)
}

// Lazy import() cycles are a tolerated pattern in this project: the bundler
// warns about them, but these stores are loaded on demand and never at module
// evaluation time. They are reported for visibility without failing the check.
const lazyCycle = findCycle(fullGraph)
if (lazyCycle.length > 0) {
    console.warn(`Tolerated lazy import cycle: ${formatCycle(lazyCycle)}`)
}

// Keep legacy dependencies and oversized modules visible while preventing new debt.
// Public feature entry points live under features/<feature>/public/.
// The shared layer must not depend on app/ or features/ at all.
const posixRelative = (file) => path.relative(sourceRoot, file).replaceAll('\\', '/')
const productionSource = (file) => {
    const relative = posixRelative(file)
    return !relative.startsWith('tests/') && !relative.startsWith('vendor/')
}
const featureOf = (relative) => /^features\/([^/]+)\//.exec(relative)?.[1]
const privateEdges = new Set()
const oversizedFiles = {}
for (const [file, dependencies] of fullGraph) {
    if (!productionSource(file)) continue
    const from = posixRelative(file)
    const fromFeature = featureOf(from)
    const fromShared = from.startsWith('shared/')
    for (const dependency of dependencies) {
        const to = posixRelative(dependency)
        const toFeature = featureOf(to)
        if (fromShared) {
            // shared — нижний слой: не должен зависеть ни от app, ни от features.
            if (to.startsWith('app/') || toFeature) {
                privateEdges.add(`${from} -> ${to}`)
            }
            continue
        }
        if (!toFeature) continue
        const crossFeature = fromFeature && fromFeature !== toFeature
        if (crossFeature && !to.startsWith(`features/${toFeature}/public/`)) {
            privateEdges.add(`${from} -> ${to}`)
        }
    }
    const lines = fs
        .readFileSync(file, 'utf8')
        .trimEnd()
        .split(/\r\n|\r|\n/u).length
    if (lines > 800) oversizedFiles[from] = lines
}
const violations = [...privateEdges]
for (const [file, lines] of Object.entries(oversizedFiles)) {
    violations.push(`${file}: ${lines} lines (limit 800)`)
}
if (violations.length) {
    console.error('Architecture regressions:\n' + violations.join('\n'))
    process.exit(1)
}
console.log('Architecture: no private dependencies or oversized modules.')

console.log('Import resolution check passed.')
