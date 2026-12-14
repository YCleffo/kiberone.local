import fs from 'node:fs'
import path from 'node:path'
import process from 'node:process'

const ENV_FILES = ['.env', '.env.local', '.env.production', '.env.production.local']
const FORBIDDEN_PUBLIC_ENV_PATTERN = /^VITE_.*(?:SECRET|TOKEN|KEY|PASSWORD|PRIVATE)/i
const PUBLIC_ENV_ALLOWLIST = new Set(['VITE_API_BASE_URL', 'VITE_SHARED_HOSTING'])

function unquote(value) {
    const trimmed = value.trim()
    if ((trimmed.startsWith('"') && trimmed.endsWith('"')) || (trimmed.startsWith("'") && trimmed.endsWith("'"))) {
        return trimmed.slice(1, -1)
    }
    return trimmed
}

function parseEnvFile(filePath) {
    if (!fs.existsSync(filePath)) return {}
    const result = {}
    for (const rawLine of fs.readFileSync(filePath, 'utf8').split(/\r?\n/)) {
        const line = rawLine.trim()
        if (!line || line.startsWith('#')) continue
        const match = line.match(/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)=(.*)$/)
        if (match) result[match[1]] = unquote(match[2])
    }
    return result
}

function loadEnv() {
    if (process.env.ENV_GUARD_SKIP_ENV_FILES === 'true') return { ...process.env }
    const envFromFiles = {}
    for (const envFile of ENV_FILES) {
        Object.assign(envFromFiles, parseEnvFile(path.join(process.cwd(), envFile)))
    }
    return { ...envFromFiles, ...process.env }
}

function hasUnsafeProductionHost(url) {
    const host = url.hostname.toLowerCase()
    if (host === 'localhost' || host.endsWith('.local')) return true
    if (host === '127.0.0.1' || host === '::1') return true
    if (/^127\./.test(host) || /^10\./.test(host) || /^192\.168\./.test(host)) return true
    const private172 = host.match(/^172\.(\d+)\./)
    return Boolean(private172 && Number(private172[1]) >= 16 && Number(private172[1]) <= 31)
}

function endpointFailure(value, protocols, allowEmpty = true) {
    if (!value) return allowEmpty ? null : 'value is required'
    try {
        const url = new URL(value)
        if (!protocols.includes(url.protocol)) return `protocol must be ${protocols.join(' or ')}`
        if (!value.startsWith('/') && hasUnsafeProductionHost(url)) {
            return 'host must not be localhost, .local, loopback, or private LAN in production'
        }
        return null
    } catch {
        return null
    }
}

const env = loadEnv()
const failures = []
const apiBase = env.VITE_API_BASE_URL || ''
if (apiBase && !apiBase.startsWith('/')) {
    const reason = endpointFailure(apiBase, ['https:'], true)
    if (reason) failures.push({ key: 'VITE_API_BASE_URL', description: 'API endpoint must use HTTPS in production', reason })
}
for (const [key, value] of Object.entries(env)) {
    if (!key.startsWith('VITE_')) continue
    if (FORBIDDEN_PUBLIC_ENV_PATTERN.test(key) && !PUBLIC_ENV_ALLOWLIST.has(key)) {
        failures.push({ key, description: 'VITE_* values are embedded into the public frontend bundle', reason: 'public frontend env name looks secret-like', value })
    }
}
if (failures.length > 0) {
    console.error('Unsafe frontend production environment:')
    for (const failure of failures) {
        console.error(`- ${failure.key}=${failure.value ?? env[failure.key] ?? '<empty>'} (${failure.description}; ${failure.reason})`)
    }
    console.error('Never expose secrets through VITE_* variables.')
    process.exit(1)
}
console.log('Frontend production environment is safe.')
