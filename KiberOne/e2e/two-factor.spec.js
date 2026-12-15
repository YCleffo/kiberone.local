import { test, expect } from '@playwright/test'
import crypto from 'node:crypto'
import { execFileSync } from 'node:child_process'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || ''
}

const here = dirname(fileURLToPath(import.meta.url))
const resetTwoFactorScript = resolve(here, 'reset-2fa.php')

const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'

export function base32Decode(value) {
    const clean = String(value || '')
        .toUpperCase()
        .replace(/\s+/g, '')
        .replace(/=+$/g, '')
    if (!clean) {
        throw new Error('Empty TOTP secret')
    }

    let bits = ''
    for (const char of clean) {
        const index = BASE32_ALPHABET.indexOf(char)
        if (index === -1) {
            throw new Error(`Invalid base32 character: ${char}`)
        }
        bits += index.toString(2).padStart(5, '0')
    }

    const bytes = []
    for (let i = 0; i + 8 <= bits.length; i += 8) {
        bytes.push(Number.parseInt(bits.slice(i, i + 8), 2))
    }
    return Buffer.from(bytes)
}

export function generateTotp(secret, { timestamp = Date.now(), period = 30, digits = 6 } = {}) {
    const key = base32Decode(secret)
    const counter = Math.floor(timestamp / 1000 / period)
    const counterBuffer = Buffer.alloc(8)
    counterBuffer.writeBigUInt64BE(BigInt(counter))

    const digest = crypto.createHmac('sha1', key).update(counterBuffer).digest()
    const offset = digest[digest.length - 1] & 0x0f
    const binary =
        ((digest[offset] & 0x7f) << 24) |
        ((digest[offset + 1] & 0xff) << 16) |
        ((digest[offset + 2] & 0xff) << 8) |
        (digest[offset + 3] & 0xff)
    const code = (binary % 10 ** digits).toString().padStart(digits, '0')
    return code
}

function resetFixtureTwoFactor(email) {
    if (!email) return
    try {
        execFileSync('php', [resetTwoFactorScript, `--email=${email}`], {
            stdio: 'pipe',
            timeout: 20000
        })
    } catch (error) {
        console.warn(`[E2E] Failed to reset 2FA for ${email}: ${error?.message || error}`)
    }
}

async function dismissSuccessMessage(page) {
    const success = page.locator('.success__message')
    if (await success.isVisible().catch(() => false)) {
        await success.click({ timeout: 1500 }).catch(() => {})
    }
    await expect(success)
        .toBeHidden({ timeout: 5000 })
        .catch(() => {})
}

async function login(page, role, email, password) {
    await page.goto('/login')
    await page.locator(`.app-tab-item[data-value="${role}"]`).click()
    await page.locator('#login-email').fill(email)
    await page.locator('#login-password').fill(password)
    await page.getByRole('button', { name: 'Войти' }).click()
}

async function openTwoFactorSettings(page) {
    await page.goto('/settings')
    const securityTab = page.getByRole('tab', { name: /Двухфакторная защита/ })
    await expect(securityTab).toBeVisible({ timeout: 20000 })
    await securityTab.click()
    const panel = page.locator('.two-factor-panel')
    await expect(panel).toBeVisible({ timeout: 20000 })
    await expect(panel.locator('.two-factor-status')).not.toContainText('Загрузка', {
        timeout: 20000
    })
    return panel
}

async function logoutViaProfile(page) {
    await page.goto('/lk')
    const logoutButton = page.getByRole('button', { name: 'Выйти из аккаунта' })
    await expect(logoutButton).toBeVisible({ timeout: 20000 })
    await logoutButton.click()
    await page.waitForURL((url) => url.pathname.startsWith('/login'), { timeout: 20000 })
    const success = page.locator('.success__message')
    await expect(success)
        .toContainText('Выход успешно выполнен', { timeout: 15000 })
        .catch(() => {})
    await dismissSuccessMessage(page)
}

test.describe('KiberOne staff 2FA browser flow', () => {
    test('staff enables TOTP 2FA, logs in with code, and disables 2FA', async ({ page }) => {
        test.skip(
            !config.staffEmail || !config.staffPassword,
            'Set E2E_STAFF_EMAIL and E2E_STAFF_PASSWORD (see e2e/README.md)'
        )

        resetFixtureTwoFactor(config.staffEmail)

        try {
            await login(page, 'staff', config.staffEmail, config.staffPassword)
            await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
            await dismissSuccessMessage(page)

            const panel = await openTwoFactorSettings(page)
            await expect(panel.locator('.two-factor-status')).toContainText('Отключена')

            await panel.getByRole('button', { name: 'Подключить 2FA' }).click()
            const secretLocator = panel
                .locator('.two-factor-code:not(.two-factor-code--wrap)')
                .first()
            await expect(secretLocator).toBeVisible({ timeout: 20000 })
            const secret = (await secretLocator.innerText()).trim()
            expect(secret).toMatch(/^[A-Z2-7]{8,}$/)

            await panel.locator('#two-factor-confirm-code').fill(generateTotp(secret))
            await panel.getByRole('button', { name: 'Подтвердить и включить' }).click()

            await expect(panel.locator('.two-factor-status')).toContainText('Включена', {
                timeout: 20000
            })
            await expect(panel.locator('.two-factor-recovery-code').first()).toBeVisible({
                timeout: 20000
            })
            expect(await panel.locator('.two-factor-recovery-code').count()).toBeGreaterThan(0)
            await expect(panel).toContainText('Двухфакторная аутентификация включена.')

            await logoutViaProfile(page)

            await login(page, 'staff', config.staffEmail, config.staffPassword)
            const totpInput = page.locator('#login-totp-code')
            await expect(totpInput).toBeVisible({ timeout: 20000 })
            await expect(page.getByRole('heading', { name: 'Подтверждение входа' })).toBeVisible()

            await totpInput.fill(generateTotp(secret))
            await page.getByRole('button', { name: 'Подтвердить вход' }).click()
            await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
            await dismissSuccessMessage(page)

            await page.goto('/settings?tab=security')
            const securityPanel = page.locator('.two-factor-panel')
            await expect(securityPanel).toBeVisible({ timeout: 20000 })
            await expect(securityPanel.locator('.two-factor-status')).toContainText('Включена', {
                timeout: 20000
            })

            await securityPanel.getByRole('button', { name: 'Отключить 2FA' }).click()
            await securityPanel.locator('#two-factor-disable-code').fill(generateTotp(secret))
            await securityPanel.locator('#two-factor-disable-password').fill(config.staffPassword)
            await securityPanel.getByRole('button', { name: 'Подтвердить отключение' }).click()

            await expect(securityPanel.locator('.two-factor-status')).toContainText('Отключена', {
                timeout: 20000
            })
            await expect(securityPanel).toContainText('Двухфакторная аутентификация отключена.')
        } finally {
            resetFixtureTwoFactor(config.staffEmail)
        }
    })
})
