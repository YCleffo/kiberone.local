import fs from 'node:fs'
import path from 'node:path'

const root = path.resolve(import.meta.dirname, '..')
const sourceRoot = path.join(root, 'src')
const sourceExtensions = new Set(['.js', '.ts', '.vue'])

const walk = (directory) =>
    fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const target = path.join(directory, entry.name)
        return entry.isDirectory() ? walk(target) : [target]
    })

const productionFiles = walk(sourceRoot).filter((file) => {
    const relative = path.relative(sourceRoot, file).replaceAll('\\', '/')
    return (
        sourceExtensions.has(path.extname(file)) &&
        !relative.startsWith('vendor/') &&
        !relative.includes('/__tests__/') &&
        !relative.startsWith('tests/') &&
        !relative.startsWith('test/')
    )
})
const sourceByFile = new Map(
    productionFiles.map((file) => [file, fs.readFileSync(file, 'utf8')])
)
const resolveImport = (sourceFile, specifier) => {
    const cleanSpecifier = specifier.split(/[?#]/u, 1)[0]
    let target
    if (cleanSpecifier.startsWith('.')) {
        target = path.resolve(path.dirname(sourceFile), cleanSpecifier)
    } else if (cleanSpecifier.startsWith('@/')) {
        target = path.join(sourceRoot, cleanSpecifier.slice(2))
    } else if (cleanSpecifier.startsWith('@shared/')) {
        target = path.join(sourceRoot, 'shared', cleanSpecifier.slice('@shared/'.length))
    } else if (cleanSpecifier.startsWith('@features/')) {
        target = path.join(sourceRoot, 'features', cleanSpecifier.slice('@features/'.length))
    } else if (cleanSpecifier.startsWith('@app/')) {
        target = path.join(sourceRoot, 'app', cleanSpecifier.slice('@app/'.length))
    } else if (cleanSpecifier.startsWith('@chat/')) {
        target = path.join(sourceRoot, 'features/chat', cleanSpecifier.slice('@chat/'.length))
    } else if (cleanSpecifier.startsWith('@staff/')) {
        target = path.join(sourceRoot, 'features/staff', cleanSpecifier.slice('@staff/'.length))
    } else if (cleanSpecifier.startsWith('@student/')) {
        target = path.join(sourceRoot, 'features/student', cleanSpecifier.slice('@student/'.length))
    } else if (cleanSpecifier.startsWith('@profile/')) {
        target = path.join(sourceRoot, 'features/profile', cleanSpecifier.slice('@profile/'.length))
    } else if (cleanSpecifier.startsWith('@settings/')) {
        target = path.join(sourceRoot, 'features/settings', cleanSpecifier.slice('@settings/'.length))
    } else if (cleanSpecifier.startsWith('@parent/')) {
        target = path.join(sourceRoot, 'features/parent', cleanSpecifier.slice('@parent/'.length))
    } else if (cleanSpecifier.startsWith('@auth/')) {
        target = path.join(sourceRoot, 'features/auth', cleanSpecifier.slice('@auth/'.length))
    } else if (cleanSpecifier.startsWith('@media/')) {
        target = path.join(sourceRoot, 'features/media', cleanSpecifier.slice('@media/'.length))
    } else if (cleanSpecifier.startsWith('@homework/')) {
        target = path.join(sourceRoot, 'features/homework', cleanSpecifier.slice('@homework/'.length))
    } else if (cleanSpecifier.startsWith('@legal/')) {
        target = path.join(sourceRoot, 'features/legal', cleanSpecifier.slice('@legal/'.length))
    } else if (cleanSpecifier.startsWith('@notifications/')) {
        target = path.join(
            sourceRoot,
            'features/notifications',
            cleanSpecifier.slice('@notifications/'.length)
        )
    } else if (cleanSpecifier.startsWith('@vendor/')) {
        target = path.join(sourceRoot, 'vendor', cleanSpecifier.slice('@vendor/'.length))
    } else {
        return null
    }
    const candidates = [
        target,
        `${target}.js`,
        `${target}.ts`,
        `${target}.vue`,
        path.join(target, 'index.js'),
        path.join(target, 'index.ts'),
        path.join(target, 'index.vue')
    ]
    return candidates.find((candidate) => fs.existsSync(candidate)) ?? null
}

const importPattern =
    /(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s*)['"]([^'"]+)['"]/gu
const dynamicImportPattern = /\bimport\s*\(\s*['"]([^'"]+)['"]\s*\)/gu
const globImportPattern = /import\.meta\.glob\s*\(\s*['"]([^'"]+)['"]/gu
const collectDependencies = (file) => {
    const source = sourceByFile.get(file) ?? ''
    const dependencies = []
    for (const pattern of [importPattern, dynamicImportPattern, globImportPattern]) {
        for (const match of source.matchAll(pattern)) {
            const resolved = resolveImport(file, match[1])
            if (resolved) dependencies.push(resolved)
        }
    }
    return dependencies
}
const reachable = new Set()
const queue = productionFiles.filter(
    (file) =>
        file === path.join(sourceRoot, 'main.js') ||
        file.replaceAll('\\', '/').includes('/app/router/')
)

while (queue.length > 0) {
    const file = queue.shift()
    if (reachable.has(file)) continue
    reachable.add(file)
    for (const resolved of collectDependencies(file)) {
        if (!reachable.has(resolved)) queue.push(resolved)
    }
}

for (const [, source] of sourceByFile) {
    for (const match of source.matchAll(/<([A-Z][\w.-]*)\b/g)) {
        const componentName = match[1].split('.').pop()
        const likelyFileName = `${componentName}.vue`
        for (const componentFile of productionFiles.filter((candidate) => candidate.endsWith('.vue'))) {
            if (path.basename(componentFile) === likelyFileName && !reachable.has(componentFile)) {
                queue.push(componentFile)
            }
        }
    }
}

while (queue.length > 0) {
    const file = queue.shift()
    if (reachable.has(file)) continue
    reachable.add(file)
    for (const resolved of collectDependencies(file)) {
        if (!reachable.has(resolved)) queue.push(resolved)
    }
}

const unused = productionFiles
    .filter((file) => file.endsWith('.vue') && !reachable.has(file))
    .map((file) => path.relative(root, file).replaceAll('\\', '/'))

if (unused.length > 0) {
    console.error(`Unused Vue components (${unused.length}):`)
    console.error(unused.join('\n'))
    process.exit(1)
}

console.log(`Component usage: OK (${sourceByFile.size} production source files checked)`)
