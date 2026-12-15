import { test, expect } from '@playwright/test'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || ''
}

async function loginStaff(page) {
    await page.goto('/login')
    await page.locator('.app-tab-item[data-value="staff"]').click()
    await page.locator('#login-email').fill(config.staffEmail)
    await page.locator('#login-password').fill(config.staffPassword)
    await page.getByRole('button', { name: 'Войти' }).click()
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
}

test.describe('Staff tables and calendar regressions', () => {
    test.skip(
        !config.staffEmail || !config.staffPassword,
        'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD (see e2e/README.md)'
    )

    test('student table checkbox is centered and all cells keep row borders aligned', async ({
        page
    }) => {
        await loginStaff(page)
        await page.goto('/students')
        await page.waitForSelector('.app-data-table__row', { timeout: 20000 })
        await page.waitForTimeout(600)

        const metrics = await page.evaluate(() => {
            const rows = [...document.querySelectorAll('.app-data-table__row')]
            const row = rows.find((item) => item.querySelectorAll('.app-data-table__cell').length > 5 && item.querySelector('.student-selection-check'))
            if (!row) return null
            const cells = [...row.querySelectorAll('.app-data-table__cell')]
            const selectionCell = cells.find((cell) => cell.querySelector('.student-selection-check')) || cells[0]
            const checkbox = selectionCell.querySelector('.student-selection-check')
            const nameCell =
                cells.find((cell) => cell.querySelector('.student-name-cell')) ||
                cells[2]
            const rowRect = row.getBoundingClientRect()
            const selectionRect = selectionCell.getBoundingClientRect()
            const checkboxRect = checkbox.getBoundingClientRect()
            const nameRect = nameCell.getBoundingClientRect()
            const cellHeights = cells.map((cell) => cell.getBoundingClientRect().height)
            return {
                rowHeight: rowRect.height,
                rowBottom: rowRect.bottom,
                cellHeights,
                checkboxWidth: checkboxRect.width,
                checkboxHeight: checkboxRect.height,
                checkboxCenterX: checkboxRect.left + checkboxRect.width / 2,
                selectionCenterX: selectionRect.left + selectionRect.width / 2,
                checkboxCenterY: checkboxRect.top + checkboxRect.height / 2,
                selectionCenterY: selectionRect.top + selectionRect.height / 2,
                nameCellBottom: nameRect.bottom,
                nameCellBoxShadow: getComputedStyle(nameCell).boxShadow
            }
        })

        expect(metrics).not.toBeNull()
        expect(metrics.checkboxWidth).toBeGreaterThanOrEqual(20)
        expect(metrics.checkboxHeight).toBeGreaterThanOrEqual(20)
        expect(Math.abs(metrics.checkboxCenterX - metrics.selectionCenterX)).toBeLessThanOrEqual(1.5)
        expect(Math.abs(metrics.checkboxCenterY - metrics.selectionCenterY)).toBeLessThanOrEqual(1.5)
        for (const height of metrics.cellHeights) {
            expect(Math.abs(height - metrics.rowHeight)).toBeLessThanOrEqual(1)
        }
        expect(Math.abs(metrics.nameCellBottom - metrics.rowBottom)).toBeLessThanOrEqual(1)
        expect(metrics.nameCellBoxShadow).not.toBe('none')
        expect(metrics.nameCellBoxShadow).toContain('inset')
    })

    test('calendar shows reset button on another month and birthdays endpoint returns 200', async ({
        page
    }) => {
        const consoleErrors = []
        const birthdayResponses = []
        page.on('console', (msg) => {
            if (msg.type() === 'error') consoleErrors.push(msg.text())
        })
        page.on('response', (response) => {
            if (response.url().includes('/staff/tasks/birthdays')) {
                birthdayResponses.push(response.status())
            }
        })

        await loginStaff(page)
        await page.goto('/home')
        await page.waitForTimeout(1000)

        const leftSide = page.locator('.left__side').first()
        const toggle = page.locator('.left__side__toggle__btn').first()
        for (let attempt = 0; attempt < 4; attempt++) {
            if (await leftSide.isVisible().catch(() => false)) break
            if (await toggle.isVisible().catch(() => false)) {
                await toggle.click()
            }
            await page.waitForTimeout(500)
        }
        await expect(leftSide).toBeVisible({ timeout: 5000 })

        const calendarNext = page.locator('.left__side .calendar-picker-panel .next__btn').first()
        await expect(calendarNext).toBeVisible({ timeout: 20000 })

        const monthLabel = page.locator('.left__side .calendar-picker-panel .header-title').first()
        const resetButton = page.locator('.left__side .calendar-picker-panel .reset__button').first()
        const latestResetButton = page.locator('.left__side .calendar-picker-panel .reset__button--visible')
        const scheduleResetButton = page.locator('.schedule-view .schedule-nav-btn--reset')
        const initialMonth = (await monthLabel.innerText()).trim()

        await expect(resetButton).not.toHaveClass(/reset__button--visible/)
        await expect(resetButton).toBeDisabled()
        await expect(scheduleResetButton).toHaveCount(0)

        await calendarNext.click()
        await expect
            .poll(async () => (await monthLabel.innerText()).trim(), { timeout: 5000 })
            .not.toBe(initialMonth)
        await expect(resetButton).toHaveClass(/reset__button--visible/)
        await expect(resetButton).toBeEnabled()
        await expect(latestResetButton).toBeVisible()

        const scheduleActive = (await page.locator('.schedule-view').count()) > 0
        if (scheduleActive) {
            await expect(scheduleResetButton).toBeVisible()
        }

        await expect.poll(() => birthdayResponses.length, { timeout: 10000 }).toBeGreaterThan(0)
        expect(birthdayResponses.every((status) => status === 200)).toBe(true)

        await resetButton.click()
        await expect
            .poll(async () => (await monthLabel.innerText()).trim(), { timeout: 5000 })
            .toBe(initialMonth)
        await expect(resetButton).not.toHaveClass(/reset__button--visible/)
        await expect(resetButton).toBeDisabled()
        await expect(scheduleResetButton).toHaveCount(0)

        if (scheduleActive) {
            const scheduleNext = page.locator('.schedule-view .schedule-nav-btn').last()
            await scheduleNext.click()
            await expect.poll(async () => (await monthLabel.innerText()).trim()).not.toBe(initialMonth)
            await expect(scheduleResetButton).toBeVisible()
            await scheduleResetButton.click()
            await expect
                .poll(async () => (await monthLabel.innerText()).trim(), { timeout: 5000 })
                .toBe(initialMonth)
            await expect(scheduleResetButton).toHaveCount(0)
            await expect(resetButton).not.toHaveClass(/reset__button--visible/)
        }

        expect(birthdayResponses.every((status) => status < 400)).toBe(true)
        expect(consoleErrors.filter((text) => /500|Internal Server Error|Failed to load/i.test(text))).toEqual([])
    })
})
