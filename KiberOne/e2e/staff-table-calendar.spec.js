import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || ''
}

test.describe('Staff tables and calendar regressions', () => {
    test.skip(
        !config.staffEmail || !config.staffPassword,
        'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD (see e2e/README.md)'
    )

    test('student table checkbox is centered and all cells keep row borders aligned', async ({
        page
    }) => {
        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/students')
        await page.waitForSelector('.app-data-table__row', { timeout: 20000 })
        await expect(page.locator('.student-selection-check')).toHaveCount(0)
        await page.getByRole('button', { name: 'Действия', exact: true }).click()
        await page.getByRole('menuitem', { name: 'Выделить', exact: true }).click()
        await expect(page.locator('.student-selection-check').first()).toBeVisible()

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

    test('calendar month navigation works and birthdays endpoint returns 200', async ({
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

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/home')
        await page.waitForTimeout(1000)

        const calendarDialog = page.locator('.calendar-picker-modal').first()
        const openCalendarTrigger = page.locator('.time__zone, .settings__btn').first()
        for (let attempt = 0; attempt < 4; attempt++) {
            if (await calendarDialog.isVisible().catch(() => false)) break
            if (await openCalendarTrigger.isVisible().catch(() => false)) {
                await openCalendarTrigger.click()
            }
            await page.waitForTimeout(500)
        }
        await expect(calendarDialog).toBeVisible({ timeout: 5000 })

        const calendarNext = page.locator('.calendar-picker-modal .calendar-picker-panel .next__btn').first()
        await expect(calendarNext).toBeVisible({ timeout: 20000 })

        const calendarPrev = page.locator('.calendar-picker-modal .calendar-picker-panel .prev__btn').first()
        const monthLabel = page.locator('.calendar-picker-modal .calendar-picker-panel .header-title').first()
        const initialMonth = (await monthLabel.innerText()).trim()

        await calendarNext.click()
        await expect
            .poll(async () => (await monthLabel.innerText()).trim(), { timeout: 5000 })
            .not.toBe(initialMonth)

        await calendarPrev.click()
        await expect
            .poll(async () => (await monthLabel.innerText()).trim(), { timeout: 5000 })
            .toBe(initialMonth)

        await expect.poll(() => birthdayResponses.length, { timeout: 10000 }).toBeGreaterThan(0)
        expect(birthdayResponses.every((status) => status === 200)).toBe(true)

        // Extension/DNS noise (e.g. AdGuard content scripts) is not an app failure.
        const appConsoleErrors = consoleErrors.filter(
            (text) => /500|Internal Server Error|Failed to load/i.test(text) && !/ERR_NAME_NOT_RESOLVED|adguard/i.test(text)
        )
        expect(appConsoleErrors).toEqual([])
    })
})
