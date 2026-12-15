import { spawnSync } from 'node:child_process'
import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const runGuard = (env = {}) =>
    spawnSync(process.execPath, ['./scripts/validate-production-env.mjs'], {
        cwd: process.cwd(),
        encoding: 'utf8',
        env: {
            ...Object.fromEntries(
                Object.entries(process.env).filter(([key]) => !key.startsWith('VITE_'))
            ),
            ENV_GUARD_SKIP_ENV_FILES: 'true',
            VITE_API_BASE_URL: 'https://api.example.com',
            ...env
        }
    })

describe('production env guard', () => {
    it('accepts public HTTPS/WSS production endpoints', () => {
        const result = runGuard()

        expect(result.status).toBe(0)
        expect(result.stdout).toContain('is safe')
    })

    it('rejects .local production endpoints', () => {
        const result = runGuard({ VITE_API_BASE_URL: 'https://api.kiberone.local' })

        expect(result.status).toBe(1)
        expect(result.stderr).toContain('.local')
    })

    it('rejects public frontend env names that look secret-like', () => {
        const result = runGuard({ VITE_CHAT_MESSAGE_ENCRYPTION_KEY: 'not-public' })

        expect(result.status).toBe(1)
        expect(result.stderr).toContain('VITE_CHAT_MESSAGE_ENCRYPTION_KEY')
    })

    it('keeps committed Vite config and env examples free from machine-specific paths', () => {
        const viteConfig = readFileSync(resolve(process.cwd(), 'vite.config.js'), 'utf8')
        const localExamplePath = resolve(process.cwd(), '.env.local.example')
        const localExample = existsSync(localExamplePath)
            ? readFileSync(localExamplePath, 'utf8')
            : ''
        const committedConfig = `${viteConfig}\n${localExample}`

        expect(committedConfig).not.toMatch(/[A-Z]:[\\/]/)
        expect(committedConfig).not.toContain('/Users/')
    })
})
