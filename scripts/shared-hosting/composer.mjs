import { execSync } from 'node:child_process'
import { mkdtempSync, realpathSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { basename, delimiter, dirname, join } from 'node:path'

export function installProductionDependencies(directory) {
    const tempRoot = realpathSync(tmpdir())
    const temp = mkdtempSync(join(tempRoot, 'kiberone-composer-'))
    try {
        // OSPanel can configure PHP's temp directory outside the writable build area.
        // Keep Composer's temporary files in this invocation's own writable directory.
        writeFileSync(join(temp, '99-build.ini'), `sys_temp_dir = "${temp.replaceAll('\\', '/')}"\n`)
        execSync('composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader', {
            cwd: directory,
            stdio: 'inherit',
            env: {
                ...process.env,
                PHP_INI_SCAN_DIR: [process.env.PHP_INI_SCAN_DIR || '', temp].join(delimiter),
                TMP: temp,
                TEMP: temp,
                TMPDIR: temp
            }
        })
    } finally {
        const target = realpathSync(temp)
        if (dirname(target) === tempRoot && basename(target).startsWith('kiberone-composer-')) {
            rmSync(target, { recursive: true, force: true })
        }
    }
}
