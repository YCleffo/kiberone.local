import { test, expect } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'
import { execFileSync } from 'node:child_process'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const config = {
    onboardId: process.env.E2E_ONBOARD_ID || '',
    onboardEmail: process.env.E2E_ONBOARD_EMAIL || '',
    onboardPassword: process.env.E2E_ONBOARD_PASSWORD || '',
    onboardNewEmail: process.env.E2E_ONBOARD_NEW_EMAIL || '',
    onboardSkipId: process.env.E2E_ONBOARD_SKIP_ID || '',
    onboardSkipEmail: process.env.E2E_ONBOARD_SKIP_EMAIL || '',
    onboardSkipPassword: process.env.E2E_ONBOARD_SKIP_PASSWORD || ''
}

const here = dirname(fileURLToPath(import.meta.url))
const repoRoot = resolve(here, '../..')
const mailSpoolDir = resolve(repoRoot, 'KiberOneYii2/backend/runtime/mail')
const checkStudentScript = resolve(here, 'check-student.php')
const NEW_PASSWORD = 'NewE2ePass123!'

async function login(page, role, email, password) {
    await page.goto('/login')
    await page.locator(`.app-tab-item[data-value="${role}"]`).click()
    await page.locator('#login-email').fill(email)
    await page.locator('#login-password').fill(password)
    await page.getByRole('button', { name: 'Войти' }).click()
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
}

function listMailFiles() {
    if (!fs.existsSync(mailSpoolDir)) return new Set()
    return new Set(fs.readdirSync(mailSpoolDir).filter((name) => name.endsWith('.eml')))
}

function decodeQuotedPrintable(value) {
    return value
        .replace(/=\r?\n/g, '')
        .replace(/=([0-9A-Fa-f]{2})/g, (_, hex) => String.fromCharCode(Number.parseInt(hex, 16)))
}

function extractCodeFromMailFile(filePath) {
    const raw = fs.readFileSync(filePath, 'utf8')
    const separatorIndex = raw.search(/\r?\n\r?\n/)
    const rawBody = separatorIndex >= 0 ? raw.slice(separatorIndex).replace(/^\r?\n\r?\n/, '') : raw
    const decoded = decodeQuotedPrintable(rawBody)
    const digitCells = [
        ...decoded.matchAll(/<td[^>]*height:\s*54px[^>]*>\s*(\d)\s*<\/td>/gi)
    ].map((match) => match[1])
    if (digitCells.length >= 6) return digitCells.slice(0, 6).join('')
    const contextual = decoded.match(/letter-spacing:\s*6px;[^>]*>\s*(\d{6})\s*</i)
    if (contextual) return contextual[1]
    const textPartCode = decoded.match(/:\s*(\d{6})(?:\s|$)/m)
    if (textPartCode) return textPartCode[1]
    const candidates = [...decoded.matchAll(/(?<!\d)(\d{6})(?!\d)/g)].map((match) => match[1])
    const candidate = candidates.find((value) => value !== '000000')
    return candidate || ''
}

async function waitForNewMailCode(targetEmail, beforeFiles, timeoutMs = 15000) {
    const deadline = Date.now() + timeoutMs
    const loweredTarget = targetEmail.toLowerCase()
    let lastReason = 'mail not found'

    while (Date.now() < deadline) {
        if (!fs.existsSync(mailSpoolDir)) {
            lastReason = `mail spool directory missing: ${mailSpoolDir}`
            await new Promise((resolvePromise) => setTimeout(resolvePromise, 250))
            continue
        }
        const newFiles = fs
            .readdirSync(mailSpoolDir)
            .filter((name) => name.endsWith('.eml') && !beforeFiles.has(name))
            .map((name) => {
                const filePath = path.join(mailSpoolDir, name)
                const stat = fs.statSync(filePath)
                return { name, filePath, mtimeMs: stat.mtimeMs }
            })
            .filter(({ filePath }) => {
                try {
                    return fs.readFileSync(filePath, 'utf8').toLowerCase().includes(loweredTarget)
                } catch {
                    return false
                }
            })
            .sort((a, b) => b.mtimeMs - a.mtimeMs)

        if (newFiles.length > 0) {
            const code = extractCodeFromMailFile(newFiles[0].filePath)
            if (code) {
                return { code, file: newFiles[0].name }
            }
            lastReason = `no 6-digit code found in ${newFiles[0].filePath}`
        } else {
            lastReason = `no new .eml for ${targetEmail} in ${mailSpoolDir}`
        }
        await new Promise((resolvePromise) => setTimeout(resolvePromise, 250))
    }

    throw new Error(`[E2E] Timed out waiting for verification mail: ${lastReason}`)
}

function readStudentState(studentId) {
    const output = execFileSync('php', [checkStudentScript, `--id=${studentId}`], {
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
        timeout: 20000
    })
    return JSON.parse(output.trim())
}

async function changeTemporaryPassword(page, currentPassword, newPassword) {
    await expect(page.locator('#force-current-password')).toBeVisible({ timeout: 20000 })
    await page.locator('#force-current-password').fill(currentPassword)
    await page.locator('#force-new-password').fill(newPassword)
    await page.locator('#force-confirm-password').fill(newPassword)
    await page.getByRole('button', { name: 'Сменить пароль' }).click()
    await page.waitForURL(
        (url) =>
            !url.pathname.startsWith('/login') &&
            !url.pathname.startsWith('/force-password-change'),
        { timeout: 20000 }
    )
    await expect(page).toHaveURL(/\/student-home(?:$|[/?#])/, { timeout: 20000 })
}

test.describe('KiberOne student first-login onboarding', () => {
    test('student adds real email with code confirmation, changes temp password, and logs in with new credentials', async ({
        page,
        browser
    }) => {
        test.skip(
            !config.onboardId ||
                !config.onboardEmail ||
                !config.onboardPassword ||
                !config.onboardNewEmail,
            'Set E2E_ONBOARD_ID, E2E_ONBOARD_EMAIL, E2E_ONBOARD_PASSWORD, E2E_ONBOARD_NEW_EMAIL (see e2e/README.md)'
        )

        await login(page, 'student', config.onboardEmail, config.onboardPassword)
        await expect(page).toHaveURL(/\/force-password-change(?:$|[/?#])/, { timeout: 20000 })
        await expect(
            page.getByRole('heading', { name: 'Добавьте электронную почту' })
        ).toBeVisible()
        await expect(page.locator('#onboarding-email-yes')).toBeVisible()
        await expect(page.locator('#onboarding-email-skip')).toBeVisible()

        await page.locator('#onboarding-email-yes').click()
        await expect(page.locator('#onboarding-email-input')).toBeVisible()
        await page.locator('#onboarding-email-input').fill(config.onboardNewEmail)

        const beforeMailFiles = listMailFiles()
        await page.locator('#onboarding-email-send').click()
        await expect(page.locator('#onboarding-email-code')).toBeVisible({ timeout: 20000 })
        const { code } = await waitForNewMailCode(config.onboardNewEmail, beforeMailFiles)
        expect(code).toMatch(/^\d{6}$/)

        const codeBoxes = page.locator('.email-code-input__box')
        await expect(codeBoxes).toHaveCount(6)
        for (let index = 0; index < code.length; index += 1) {
            await codeBoxes.nth(index).fill(code[index])
        }
        await page.locator('#onboarding-email-confirm').click()
        await expect(page.locator('#force-current-password')).toBeVisible({ timeout: 20000 })
        await expect(page.locator('.restore-message-success')).toContainText(
            'Email подтверждён. Теперь смените временный пароль.'
        )

        await changeTemporaryPassword(page, config.onboardPassword, NEW_PASSWORD)

        const state = readStudentState(config.onboardId)
        expect(state.found).toBe(true)
        expect(String(state.email).toLowerCase()).toBe(config.onboardNewEmail.toLowerCase())
        expect(String(state.email_normalized).toLowerCase()).toBe(
            config.onboardNewEmail.toLowerCase()
        )
        expect(state.must_change).toBe(0)
        expect(state.email_is_placeholder).toBe(false)

        const newContext = await browser.newContext({ viewport: { width: 1440, height: 900 } })
        const newPage = await newContext.newPage()
        try {
            await login(newPage, 'student', config.onboardNewEmail, NEW_PASSWORD)
            await expect(newPage).toHaveURL(/\/student-home(?:$|[/?#])/, { timeout: 20000 })
            await expect(newPage.locator('#force-current-password')).toBeHidden()
            await expect(newPage.locator('#onboarding-email-yes')).toBeHidden()
        } finally {
            await newContext.close()
        }
    })

    test('student skips email setup, changes temp password, and lands on student home', async ({
        page
    }) => {
        test.skip(
            !config.onboardSkipId || !config.onboardSkipEmail || !config.onboardSkipPassword,
            'Set E2E_ONBOARD_SKIP_ID, E2E_ONBOARD_SKIP_EMAIL, E2E_ONBOARD_SKIP_PASSWORD (see e2e/README.md)'
        )

        await login(page, 'student', config.onboardSkipEmail, config.onboardSkipPassword)
        await expect(page).toHaveURL(/\/force-password-change(?:$|[/?#])/, { timeout: 20000 })
        await expect(page.locator('#onboarding-email-yes')).toBeVisible()
        await expect(page.locator('#onboarding-email-skip')).toBeVisible()

        await page.locator('#onboarding-email-skip').click()
        await expect(page.locator('.restore-message')).toContainText(
            'Вы пропустили добавление почты. Её можно указать позже в профиле.'
        )
        await expect(page.locator('#force-current-password')).toBeVisible()

        await changeTemporaryPassword(page, config.onboardSkipPassword, NEW_PASSWORD)

        const state = readStudentState(config.onboardSkipId)
        expect(state.found).toBe(true)
        expect(String(state.email).toLowerCase()).toBe(config.onboardSkipEmail.toLowerCase())
        expect(state.must_change).toBe(0)
        expect(state.email_is_placeholder).toBe(true)
    })
})
