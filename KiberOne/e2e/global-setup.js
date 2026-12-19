import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { runPhp, describePhpFailure } from './php-runner.mjs'

const __dirname = path.dirname(fileURLToPath(import.meta.url))

// Runs before every Playwright invocation.
//
// Why this exists: globalTeardown alone cannot clean the database when a run is
// interrupted (Ctrl+C / killed process / crash) - teardown never fires and the
// fixtures survive. seed.php already runs cleanup.php before inserting anything,
// so driving seeding from here guarantees two things on every run:
//   1. leftovers from crashed/previous runs are swept before tests start;
//   2. fresh fixtures exist and their E2E_* credentials are exported to workers.
//
// Set E2E_SKIP_GLOBAL_SETUP=1 to opt out (e.g. when seeding/credentials are
// managed manually and a run must not touch the fixture set).

export default async function globalSetup() {
    if (process.env.E2E_SKIP_GLOBAL_SETUP === '1') {
        console.log('[e2e] globalSetup skipped (E2E_SKIP_GLOBAL_SETUP=1)')
        return
    }

    const seedScript = path.join(__dirname, 'seed.php')
    if (!fs.existsSync(seedScript)) {
        throw new Error(`E2E seed script not found: ${seedScript}`)
    }

    let payload
    try {
        const result = runPhp(seedScript)
        if (result.error || result.status !== 0) {
            throw new Error(`E2E seeding failed: ${describePhpFailure(result)}`)
        }
        payload = extractJson(result.stdout || '')
        if (!payload || !payload.env) {
            throw new Error('E2E seeding produced no fixture payload; cannot continue.')
        }
    } catch (error) {
        const cleanup = runPhp(path.join(__dirname, 'cleanup.php'))
        if (cleanup.error || cleanup.status !== 0) {
            throw new AggregateError([error, new Error(describePhpFailure(cleanup))], 'E2E setup and cleanup failed', { cause: error })
        }
        throw error
    }

    for (const [key, value] of Object.entries(payload.env)) {
        if (typeof value === 'string') {
            process.env[key] = value
        }
    }

    const prefix = payload.fixtures && payload.fixtures.prefix ? payload.fixtures.prefix : '?'
    console.log(`[e2e] fixtures ready (prefix=${prefix})`)
}

function extractJson(stdout) {
    const start = stdout.indexOf('{')
    const end = stdout.lastIndexOf('}')
    if (start === -1 || end <= start) {
        return null
    }
    try {
        return JSON.parse(stdout.slice(start, end + 1))
    } catch {
        return null
    }
}
