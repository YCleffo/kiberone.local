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
const unused = []

for (const componentFile of productionFiles.filter((file) => file.endsWith('.vue'))) {
    const componentName = path.basename(componentFile, '.vue')
    const isReferenced = [...sourceByFile].some(
        ([file, source]) => file !== componentFile && source.includes(componentName)
    )
    if (!isReferenced) {
        unused.push(path.relative(root, componentFile).replaceAll('\\', '/'))
    }
}

if (unused.length > 0) {
    console.error(`Unused Vue components (${unused.length}):`)
    console.error(unused.join('\n'))
    process.exit(1)
}

console.log(`Component usage: OK (${sourceByFile.size} production source files checked)`)
