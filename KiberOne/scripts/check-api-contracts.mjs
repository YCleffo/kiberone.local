import fs from 'node:fs'
import path from 'node:path'
import process from 'node:process'
import vm from 'node:vm'
import * as pagination from '../src/shared/lib/pagination.js'
import { HOMEWORK_STATUS } from '../src/shared/lib/homeworkStatus.js'
import { SCHOOL_TIME_ZONE } from '../src/shared/lib/dateHelpers.js'

const projectRoot = process.cwd()
const backendConfigPath = path.resolve(projectRoot, '..', 'KiberOneYii2', 'backend', 'config', 'main.php')
const apiConfigPath = path.join(projectRoot, 'src', 'apiConfig.js')
const sourceRoot = path.join(projectRoot, 'src')

if (!fs.existsSync(backendConfigPath)) {
    console.error(`Backend route config not found: ${backendConfigPath}`)
    process.exit(1)
}

const loadApiConfig = () => {
    let source = fs.readFileSync(apiConfigPath, 'utf8')
    source = source
        .replace(/^import .*$/mu, '')
        .replace('export const API_BASE_URL', 'const API_BASE_URL')
        .replace('import.meta.env.VITE_API_BASE_URL', "''")
        .replace('export default', 'module.exports =')

    const sandbox = {
        sharedHosting: false,
        module: { exports: {} },
        globalThis: { location: { origin: 'http://localhost' } }
    }
    vm.runInNewContext(source, sandbox, { filename: apiConfigPath })
    return sandbox.module.exports
}

const apiConfig = loadApiConfig()
const endpointPaths = new Map()
for (const [key, value] of Object.entries(apiConfig)) {
    if (key === 'base') continue
    if (typeof value === 'string') endpointPaths.set(key, value)
    else if (typeof value === 'function') endpointPaths.set(key, value(1, 1))
}

const mainConfig = fs.readFileSync(backendConfigPath, 'utf8')
const rules = []
for (const match of mainConfig.matchAll(
    /'((?:GET|POST|PUT|PATCH|DELETE|OPTIONS)\s+api\/v1\/[^']*)'\s*=>\s*'([^']+)'/gu
)) {
    const [method, ...patternParts] = match[1].split(/\s+/u)
    rules.push({ method, pattern: patternParts.join(' '), target: match[2] })
}

const patternToRegex = (pattern) => {
    let regex = '^'
    for (const part of pattern.split(/(<[^>]+>)/gu)) {
        if (!part) continue
        if (part.startsWith('<')) {
            const inner = part.slice(1, -1)
            const colonIndex = inner.indexOf(':')
            const valuePattern = colonIndex >= 0 ? inner.slice(colonIndex + 1) : '[^/]+'
            regex += `(?:${valuePattern})`
        } else {
            regex += part.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&')
        }
    }
    return new RegExp(`${regex}$`, 'u')
}

const compiledRules = rules.map((rule) => ({ ...rule, regex: patternToRegex(rule.pattern) }))
const normalizePath = (value) =>
    value.replace(/^https?:\/\/[^/]+/u, '').replace(/^\/+/u, '/').replace(/^\/api\/v1\//u, 'api/v1/')

const failures = []
const backendRoot = path.dirname(path.dirname(backendConfigPath))
const readConstants = (file) => fs.readFileSync(path.join(backendRoot, file), 'utf8')
const backendPagination = readConstants('components/Pagination.php')
const backendHomework = readConstants('models/HomeworkSubmission.php')
const backendDateTime = readConstants('components/ApiDateTime.php')
const verifyConstant = (source, name, expected) => {
    const literal = typeof expected === 'string' ? `'${expected}'` : String(expected)
    if (!source.includes(`const ${name} = ${literal};`)) {
        failures.push(`API value mismatch: ${name} must be ${literal}`)
    }
}

for (const [serverKey, clientValue] of Object.entries({
    CHAT_DEFAULT: pagination.CHAT_PAGE_SIZE,
    CHAT_CONTEXT_DEFAULT: pagination.CHAT_CONTEXT_PAGE_SIZE,
    CHAT_CONTEXT_MIN: pagination.CHAT_CONTEXT_MIN,
    CHAT_CONTEXT_MAX: pagination.CHAT_CONTEXT_MAX,
    PARENTS_DEFAULT: pagination.PARENTS_PAGE_SIZE,
    MAX_LIMIT: pagination.MAX_PAGE_SIZE
})) {
    verifyConstant(backendPagination, serverKey, clientValue)
}
for (const [key, value] of Object.entries(HOMEWORK_STATUS)) {
    verifyConstant(backendHomework, `STATUS_${key}`, value)
}
verifyConstant(backendDateTime, 'TIME_ZONE', SCHOOL_TIME_ZONE)
const commonConfig = fs.readFileSync(path.join(backendRoot, '..', 'common', 'config', 'main.php'), 'utf8')
if (!commonConfig.includes(`'timeZone' => '${SCHOOL_TIME_ZONE}'`)) {
    failures.push('Backend application timezone differs from the datetime contract')
}

for (const [key, rawPath] of endpointPaths) {
    const normalized = normalizePath(rawPath)
    if (!normalized.startsWith('api/v1/')) continue
    if (!compiledRules.some((rule) => rule.regex.test(normalized))) {
        failures.push(`apiConfig.${key} -> ${rawPath}: route missing in backend/config/main.php`)
    }
}

const walk = (directory) =>
    fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const target = path.join(directory, entry.name)
        if (entry.isDirectory()) {
            if (entry.name === 'tests') return []
            return walk(target)
        }
        return /\.(js|ts|vue)$/u.test(entry.name) ? [target] : []
    })

const findCallEnd = (source, start) => {
    let depth = 1
    let index = start
    while (index < source.length && depth > 0) {
        const char = source[index]
        if (char === "'" || char === '"' || char === '`') {
            const quote = char
            index += 1
            while (index < source.length && source[index] !== quote) {
                if (source[index] === '\\') index += 1
                index += 1
            }
        } else if (char === '(') {
            depth += 1
        } else if (char === ')') {
            depth -= 1
        }
        index += 1
    }
    return index
}

let checkedCalls = 0
for (const sourceFile of walk(sourceRoot)) {
    if (path.basename(sourceFile) === 'apiConfig.js') continue
    const source = fs.readFileSync(sourceFile, 'utf8')
    for (const match of source.matchAll(/\bapi\.(get|post|put|patch|delete)\s*\(/gu)) {
        const callStart = match.index + match[0].length
        const callEnd = findCallEnd(source, callStart)
        const expression = source.slice(callStart, callEnd)
        for (const endpointMatch of expression.matchAll(/apiConfig\.(\w+)/gu)) {
            const key = endpointMatch[1]
            if (!endpointPaths.has(key)) {
                failures.push(`${path.relative(projectRoot, sourceFile)}: unknown endpoint apiConfig.${key}`)
                continue
            }
            let fullPath = endpointPaths.get(key)
            const afterKey = expression.slice(endpointMatch.index + endpointMatch[0].length)
            if (afterKey.startsWith('}')) {
                const closingBacktick = afterKey.indexOf('`')
                if (closingBacktick > 0) {
                    const suffix = afterKey.slice(1, closingBacktick).replace(/\$\{[^}]*\}/gu, '1')
                    if (suffix.startsWith('/')) fullPath += suffix.split('?')[0]
                }
            }
            const normalized = normalizePath(fullPath)
            const method = match[1].toUpperCase()
            checkedCalls += 1
            const allowed = compiledRules.some(
                (rule) => rule.method === method && rule.regex.test(normalized)
            )
            if (!allowed) {
                const line = source.slice(0, match.index).split(/\r\n|\r|\n/u).length
                failures.push(
                    `${path.relative(projectRoot, sourceFile)}:${line}: ${method} apiConfig.${key} (${fullPath}) has no matching route`
                )
            }
        }
    }
}

if (failures.length > 0) {
    console.error(`API contract check failed (${failures.length}):`)
    for (const failure of failures) console.error(` - ${failure}`)
    process.exit(1)
}

console.log(
    `API contract check passed: ${endpointPaths.size} endpoints, ${checkedCalls} frontend calls, ${rules.length} backend routes.`
)
