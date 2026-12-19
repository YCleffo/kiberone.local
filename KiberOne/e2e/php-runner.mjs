import { spawnSync } from 'node:child_process'

// Shared PHP runner for the E2E global setup/teardown hooks.
// Resolves a working PHP 8.3 binary once and caches it, then spawns scripts.

let cachedPhp = null

export function resolvePhpBinary() {
    if (cachedPhp) {
        return cachedPhp
    }

    const candidates = [
        process.env.PHP_BINARY,
        'C:\\OSPanel\\modules\\PHP-8.3\\php.exe',
        'php'
    ].filter((candidate) => typeof candidate === 'string' && candidate.trim() !== '')

    for (const candidate of candidates) {
        const probe = spawnSync(candidate, ['-v'], { encoding: 'utf8' })
        if (!probe.error && probe.status === 0) {
            cachedPhp = candidate
            return candidate
        }
    }

    return null
}

export function runPhp(scriptPath, args = []) {
    const php = resolvePhpBinary()
    if (!php) {
        throw new Error(
            'PHP binary not found. Set PHP_BINARY env var or install PHP 8.3 (OSPanel path expected).'
        )
    }

    return spawnSync(php, [scriptPath, ...args], {
        encoding: 'utf8',
        env: process.env
    })
}

export function describePhpFailure(result) {
    if (result.error) {
        return result.error.message
    }
    return (result.stderr || result.stdout || `exit code ${result.status}`).trim()
}