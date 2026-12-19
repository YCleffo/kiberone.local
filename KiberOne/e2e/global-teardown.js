import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { runPhp, describePhpFailure } from './php-runner.mjs'

const __dirname = path.dirname(fileURLToPath(import.meta.url))

export default async function globalTeardown() {
    const cleanupScript = path.join(__dirname, 'cleanup.php')
    if (!fs.existsSync(cleanupScript)) {
        throw new Error(`E2E cleanup script not found: ${cleanupScript}`)
    }

    const result = runPhp(cleanupScript)

    if (result.stdout && result.stdout.trim() !== '') {
        console.log(result.stdout.trim())
    }
    if (result.error || result.status !== 0) {
        throw new Error(`E2E cleanup failed: ${describePhpFailure(result)}`)
    }
}