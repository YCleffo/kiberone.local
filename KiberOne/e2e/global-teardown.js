import { spawnSync } from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))

function resolvePhpBinary() {
    const candidates = [
        process.env.PHP_BINARY,
        'C:\\OSPanel\\modules\\PHP-8.3\\php.exe',
        'php'
    ].filter((candidate) => typeof candidate === 'string' && candidate.trim() !== '')

    for (const candidate of candidates) {
        const probe = spawnSync(candidate, ['-v'], { encoding: 'utf8' })
        if (!probe.error && probe.status === 0) {
            return candidate
        }
    }
    return null
}

export default async function globalTeardown() {
    const cleanupScript = path.join(__dirname, 'cleanup.php')
    if (!fs.existsSync(cleanupScript)) {
        throw new Error(`E2E cleanup script not found: ${cleanupScript}`)
    }

    const php = resolvePhpBinary()
    if (!php) {
        throw new Error(
            'PHP binary not found for E2E cleanup. Set PHP_BINARY env var or install PHP 8.3 (OSPanel path expected).'
        )
    }

    const result = spawnSync(php, [cleanupScript], {
        encoding: 'utf8',
        env: process.env
    })

    if (result.stdout && result.stdout.trim() !== '') {
        console.log(result.stdout.trim())
    }
    if (result.error || result.status !== 0) {
        const details = result.error
            ? result.error.message
            : (result.stderr || result.stdout || `exit code ${result.status}`).trim()
        throw new Error(`E2E cleanup failed: ${details}`)
    }
}
