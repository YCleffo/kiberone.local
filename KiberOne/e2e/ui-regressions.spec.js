import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'
import { resolveThemePalette, THEME_OPTIONS } from '../src/shared/theme/palette.js'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || '',
    studentEmail: process.env.E2E_STUDENT_EMAIL || '',
    studentPassword: process.env.E2E_STUDENT_PASSWORD || '',
    groupName: process.env.E2E_GROUP_NAME || '',
    studentName: process.env.E2E_STUDENT_NAME || '',
    homeworkTitle: process.env.E2E_HOMEWORK_TITLE || ''
}

async function ensureAttendanceTable(page) {
    await expect(page.locator('.attendance__container')).toBeVisible()
    await page.waitForFunction(
        () => {
            const top = document.querySelector('.attendance-top-dropdown__button')
            const table = document.querySelector('.table__grid')
            const floating = document.querySelector('.attendance-floating-select')
            return Boolean(top || table || floating)
        },
        null,
        { timeout: 25000 }
    )

    const topGroupButton = page.locator('.attendance-top-dropdown__button').first()
    const topVisible = await topGroupButton.isVisible().catch(() => false)

    if (topVisible) {
        await topGroupButton.click()
        const groupItems = page.locator('.attendance-top-dropdown__item')
        await expect(groupItems.first()).toBeVisible()
        const targetGroup = config.groupName
            ? groupItems.filter({ hasText: config.groupName }).first()
            : groupItems.first()
        await expect(targetGroup).toBeVisible()
        await targetGroup.click()

        const calendar = page.locator('.attendance-top-dropdown__menu--calendar')
        const calendarOpened = await calendar
            .waitFor({ state: 'visible', timeout: 1500 })
            .then(() => true)
            .catch(() => false)
        if (!calendarOpened) {
            await page.locator('.attendance-top-dropdown__button').nth(1).click()
        }
        await expect(calendar).toBeVisible()

        const todayCell = calendar.locator('.calendar-grid .day.today').first()
        if (await todayCell.count()) {
            await todayCell.click()
        } else {
            await calendar.locator('.calendar-grid .day:not(.prev):not(.next)').first().click()
        }
    } else if (config.groupName) {
        const changeGroupButton = page
            .getByRole('button', { name: /Поменять группу|Скрыть выбор группы/ })
            .first()
        await expect(changeGroupButton).toBeVisible()
        await changeGroupButton.click()
        const option = page
            .locator('.attendance-floating-group-option')
            .filter({ hasText: config.groupName })
            .first()
        await expect(option).toBeVisible()
        await option.click()
    }

    const rows = page.locator('.table__grid .table__grid__row:not(.attendance-table-header)')
    await expect(rows.first()).toBeVisible({ timeout: 25000 })
    return rows
}

async function makeAttendanceDirty(page) {
    const rows = page.locator('.table__grid .table__grid__row:not(.attendance-table-header)')
    await expect(rows.first()).toBeVisible({ timeout: 20000 })
    await rows.first().locator('label.btn-radio[for^="attendance-absent-"]').click()
    await expect(
        rows.first().locator('input.attendance-status-radio[id^="attendance-absent-"]')
    ).toBeChecked()
}

async function expectUnsavedDialog(page) {
    const dialogs = page.locator('.app-confirm-dialog__backdrop')
    await expect(dialogs).toHaveCount(1)
    await expect(dialogs.first()).toBeVisible()
    await expect(page.locator('.app-confirm-dialog__title')).toHaveText('Несохранённые изменения')
    await expect(page.locator('.app-confirm-dialog__btn-confirm')).toHaveText('Выйти')
    await expect(page.locator('.app-confirm-dialog__btn-cancel')).toHaveText('Остаться')
    await expect(page.locator('.app-confirm-dialog__queue-badge')).toHaveCount(0)
    await page.waitForTimeout(400)
    await expect(page.locator('.app-confirm-dialog__backdrop')).toHaveCount(1)
    await expect(page.locator('.app-confirm-dialog__queue-badge')).toHaveCount(0)
}

test.describe('KiberOne UI regressions', () => {
    test('autofilled login fields keep the full outline and use one background', async ({ page, browserName }) => {
        test.skip(browserName !== 'chromium', 'Chromium autofill pseudo-state is required')
        await page.addInitScript(() => localStorage.setItem('theme', 'hanok'))
        await page.goto('/login')
        await page.locator('#login-email').fill('autofill@example.test')
        await page.locator('#login-password').fill('TestPassword')

        const cdp = await page.context().newCDPSession(page)
        await cdp.send('DOM.enable')
        await cdp.send('CSS.enable')
        const { root } = await cdp.send('DOM.getDocument')
        for (const selector of ['#login-email', '#login-password']) {
            const { nodeId } = await cdp.send('DOM.querySelector', { nodeId: root.nodeId, selector })
            await cdp.send('CSS.forcePseudoState', { nodeId, forcedPseudoClasses: ['autofill'] })
        }

        await page.locator('#login-email').focus()
        for (const selector of ['#login-email', '#login-password']) {
            const field = await page.locator(selector).evaluate(input => {
                const container = input.closest('.app-input-field')
                const outline = getComputedStyle(container, '::after')
                const background = getComputedStyle(container).backgroundColor
                return {
                    autofilled: input.matches(':autofill'),
                    outline: outline.boxShadow,
                    fill: getComputedStyle(input).boxShadow,
                    background,
                    pointerEvents: outline.pointerEvents
                }
            })
            expect(field.autofilled).toBe(true)
            expect(field.outline).toContain('inset')
            expect(field.fill).toContain(field.background)
            expect(field.pointerEvents).toBe('none')
        }
        await cdp.detach()
    })

    test('student diary exposes three primary links and remembers the guide', async ({ page }) => {
        test.skip(!config.studentEmail || !config.studentPassword, 'Student fixtures required')

        await login(page, 'student', config.studentEmail, config.studentPassword)
        await page.goto('/student-home')
        await expect(page.getByRole('heading', { name: 'Мой дневник' })).toBeVisible()
        const primaryLinks = ['/student-home', '/typing', '/chat']
        const desktop = page.locator('.nav__links a.nav__link__a')
        expect(await desktop.evaluateAll((links) => links.map((link) => link.getAttribute('href'))))
            .toEqual(primaryLinks)
        await expect(page.locator('#header__app .notifications-bell')).toHaveCount(0)
        await expect(page.locator('.student-guide__step')).toHaveCount(4)
        await page.getByRole('button', { name: 'Понятно' }).click()
        await page.reload()
        await expect(page.getByRole('button', { name: 'Как пользоваться' })).toBeVisible()
        await page.locator('.nav__right__box').click()
        const menu = page.locator('.right__menu.open')
        for (const to of ['/homework-student', '/progress', '/cyberon', '/quiz', '/mafia', '/cps', '/settings']) {
            await expect(menu.locator(`a[href="${to}"]`)).toBeAttached()
        }
        await menu.locator('a[href="/settings"]').click()
        await expect(page).toHaveURL(/\/settings/)
        await page.setViewportSize({ width: 390, height: 650 })
        await page.goto('/student-home')
        const mobile = page.locator('.phone-nav a')
        await expect(mobile.first()).toBeVisible()
        expect(await mobile.evaluateAll((links) => links.map((link) => link.getAttribute('href'))))
            .toEqual(primaryLinks)
        for (const link of await mobile.all()) {
            await expect(link).not.toContainText(/Дневник|Тренажёр|Чат/)
        }
    })

    test('theme picker scrolls to the last option on desktop and phone', async ({ page }) => {
        test.skip(!config.studentEmail || !config.studentPassword, 'Student fixtures required')

        await login(page, 'student', config.studentEmail, config.studentPassword)
        for (const viewport of [{ width: 1280, height: 550 }, { width: 390, height: 650 }]) {
            await page.setViewportSize(viewport)
            await page.goto('/settings?tab=basic&sub=theme')
            const picker = page.locator('.choice-picker-overlay .overlay-content')
            await expect(picker).toBeVisible()
            await expect(picker.getByRole('heading', { name: 'Светлые темы' })).toBeVisible()
            await expect(picker.getByRole('heading', { name: 'Тёмные темы' })).toBeVisible()
            await expect(picker.locator('.choice-picker-group')).toHaveCount(2)
            for (const [title, scheme] of [['Светлые темы', 'light'], ['Тёмные темы', 'dark']]) {
                const themes = THEME_OPTIONS.filter((theme) => resolveThemePalette(theme.value).resolvedTheme === scheme)
                const items = picker.getByRole('region', { name: title }).locator('.overlay-item')
                await expect(items).toHaveText(themes.map((theme) => theme.label))
            }
            await expect.poll(() => picker.evaluate((el) => el.scrollHeight - el.clientHeight)).toBeGreaterThan(0)
            await picker.evaluate((el) => { el.scrollTop = el.scrollHeight })
            await expect.poll(() => picker.evaluate((el) => el.scrollTop)).toBeGreaterThan(0)
            await expect(picker.locator('.overlay-item').last()).toBeInViewport()
        }
    })

    test('typing dark overlay follows the active word without a light box and disappears on Escape', async ({ page }) => {
        test.skip(!config.studentEmail || !config.studentPassword, 'Student fixtures required')

        await login(page, 'student', config.studentEmail, config.studentPassword)
        await page.goto('/settings?tab=basic&sub=theme')
        const previousTheme = await page.locator('html').getAttribute('data-theme')
        await page.getByRole('region', { name: 'Тёмные темы' }).getByText('Matcha Moccha', { exact: true }).click()
        await expect(page.locator('html')).toHaveAttribute('data-theme', 'matchaMoccha')
        await page.locator('.nav__links a[href="/typing"]').click()
        const spotlight = page.locator('.typing-focus-spotlight')
        const word = page.locator('.typing-stage__word--current')
        await expect(spotlight).toBeVisible()
        await expect(word).toBeAttached()
        const backdrop = page.locator('.typing-focus-backdrop')
        await expect(backdrop).toBeVisible()
        const shade = await backdrop.evaluate((el) => {
            const context = document.createElement('canvas').getContext('2d')
            context.fillStyle = getComputedStyle(el).backgroundColor
            context.fillRect(0, 0, 1, 1)
            return [...context.getImageData(0, 0, 1, 1).data]
        })
        expect(shade.slice(0, 3)).toEqual([0, 0, 0])
        expect(shade[3]).toBeGreaterThan(100)
        expect(await spotlight.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgba(0, 0, 0, 0)')
        expect(await spotlight.evaluate((el) => getComputedStyle(el).boxShadow)).toBe('none')
        const getWordRect = () => word.evaluate((el) => el.getBoundingClientRect().toJSON())
        const spotDistance = async () => {
            const [highlight, active] = await Promise.all([
                spotlight.locator('.typing-focus-active-word').boundingBox(), getWordRect()
            ])
            return Math.abs(highlight.x - active.x) + Math.abs(highlight.y - active.y)
        }
        await expect.poll(spotDistance).toBeLessThan(5)
        const before = await getWordRect()
        const text = await word.locator('.typing-char').evaluateAll((chars) =>
            chars.map((char) => char.textContent.trim() || ' ').join('')
        )
        const firstLetter = Array.from(text)[0]
        const untypedColor = await spotlight.locator('.typing-char').first().evaluate(el => getComputedStyle(el).color)
        await page.keyboard.insertText(firstLetter)
        await expect(spotlight.locator('.typing-char--ok')).toHaveCount(1)
        expect(await spotlight.locator('.typing-char--ok').evaluate(el => getComputedStyle(el).color))
            .not.toBe(untypedColor)
        await expect.poll(() => spotlight.locator('.typing-char:not(.typing-char--ok)').first().evaluate(el => getComputedStyle(el).color))
            .toBe(untypedColor)
        await page.keyboard.insertText(text.slice(firstLetter.length))
        await expect.poll(async () => (await getWordRect()).x).not.toBe(before.x)
        await expect.poll(spotDistance).toBeLessThan(5)
        await page.keyboard.press('Escape')
        await expect(spotlight).toHaveCount(0)
        await page.locator('.typing-stage').click()
        await expect(spotlight).toBeVisible()
        await page.locator('.nav__links a[href="/student-home"]').click()
        await expect(page).toHaveURL(/\/student-home/)
        await expect(spotlight).toHaveCount(0)
        const previousOption = THEME_OPTIONS.find((theme) => theme.value === previousTheme)
        if (previousOption && previousTheme !== 'matchaMoccha') {
            await page.goto('/settings?tab=basic&sub=theme')
            await page.locator('.choice-picker-overlay').getByText(previousOption.label, { exact: true }).click()
            await expect(page.locator('html')).toHaveAttribute('data-theme', previousTheme)
        }
    })

    test('game links share the menu dimensions and theme scrollbar on desktop and mobile', async ({
        page
    }) => {
        test.skip(!config.staffEmail || !config.staffPassword, 'Staff fixtures required')

        await page.setViewportSize({ width: 1280, height: 650 })
        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/group')
        await page.locator('.nav__right__box').click()

        const desktop = page.locator('.right__menu.open')
        const quizLink = desktop.locator('a[href="/quiz"]')
        await expect(quizLink).toBeVisible()
        const desktopHeights = await desktop
            .locator(':scope > div:first-child > a.btn')
            .evaluateAll((links) => links.map((link) => link.getBoundingClientRect().height))
        expect(new Set(desktopHeights).size).toBe(1)
        expect(await desktop.evaluate((el) => el.scrollHeight > el.clientHeight)).toBe(true)

        const scrollbar = (element) => ({
            width: getComputedStyle(element, '::-webkit-scrollbar').width,
            thumb: getComputedStyle(element, '::-webkit-scrollbar-thumb').backgroundColor,
            track: getComputedStyle(element, '::-webkit-scrollbar-track').backgroundColor,
            buttons: getComputedStyle(element, '::-webkit-scrollbar-button').display
        })
        const desktopScrollbar = await desktop.evaluate(scrollbar)
        expect(desktopScrollbar.width).toBe('10px')
        expect(desktopScrollbar.track).toBe('rgba(0, 0, 0, 0)')
        expect(desktopScrollbar.buttons).toBe('none')

        await quizLink.click()
        await expect(page).toHaveURL(/\/quiz/)
        await page.setViewportSize({ width: 390, height: 600 })
        await page.getByRole('button', { name: 'Открыть меню', exact: true }).click()
        const mobile = page.locator('.nav__mobile__head__links')
        const mobileQuizLink = mobile.locator('a[href="/quiz"]')
        if (!(await mobileQuizLink.isVisible())) {
            await mobile.locator('.dropdown__button').first().click()
        }
        await expect(mobileQuizLink).toBeVisible()
        const mobileHeights = await mobile
            .locator('a.nav__link:visible')
            .evaluateAll((links) => links.map((link) => link.getBoundingClientRect().height))
        expect(new Set(mobileHeights).size).toBe(1)
        expect(await mobile.evaluate(scrollbar)).toEqual(desktopScrollbar)
    })

    test('unsaved attendance changes show one dialog, confirm navigates to clicked target, cancel stays', async ({
        page
    }) => {
        test.skip(
            !config.staffEmail || !config.staffPassword,
            'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD (see e2e/README.md)'
        )

        await login(page, 'staff', config.staffEmail, config.staffPassword)

        await page.goto('/attendance')
        await ensureAttendanceTable(page)
        await makeAttendanceDirty(page)

        await page.locator('.nav__right__box').click()
        const rightMenu = page.locator('.right__menu.open')
        await expect(rightMenu).toBeVisible()
        const homeworkLink = rightMenu
            .locator('a')
            .filter({ hasText: 'Домашние задания' })
            .first()
        await expect(homeworkLink).toBeVisible()
        await homeworkLink.click()

        await expectUnsavedDialog(page)
        await page.locator('.app-confirm-dialog__btn-confirm').click()
        await page.waitForURL('**/homework-tutor', { timeout: 15000 })
        expect(new URL(page.url()).pathname).toBe('/homework-tutor')
        await expect(page.locator('.app-confirm-dialog__backdrop')).toHaveCount(0)

        await page.goto('/attendance')
        await ensureAttendanceTable(page)
        await makeAttendanceDirty(page)

        const homeLink = page.locator('.nav__links a.nav__link__a[href="/home"]').first()
        await expect(homeLink).toBeVisible()
        await homeLink.click()

        await expectUnsavedDialog(page)
        await page.locator('.app-confirm-dialog__btn-cancel').click()
        await expect(page.locator('.app-confirm-dialog__backdrop')).toHaveCount(0)
        await page.waitForTimeout(400)
        expect(new URL(page.url()).pathname).toBe('/attendance')

        const firstRow = page
            .locator('.table__grid .table__grid__row:not(.attendance-table-header)')
            .first()
        await expect(
            firstRow.locator('input.attendance-status-radio[id^="attendance-absent-"]')
        ).toBeChecked()

        await homeLink.click()
        await expectUnsavedDialog(page)
        await page.locator('.app-confirm-dialog__btn-cancel').click()
        await expect(page.locator('.app-confirm-dialog__backdrop')).toHaveCount(0)
        expect(new URL(page.url()).pathname).toBe('/attendance')
    })

    test('attendance selection floating actions update all selected rows', async ({
        page
    }) => {
        test.skip(
            !config.staffEmail || !config.staffPassword,
            'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD (see e2e/README.md)'
        )

        const pageErrors = []
        page.on('pageerror', (error) => pageErrors.push(error.message))

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/attendance')
        const rows = await ensureAttendanceTable(page)
        const rowCount = await rows.count()
        expect(rowCount).toBeGreaterThan(0)

        const grid = page.locator('.table__grid')
        await expect(grid).toBeVisible()
        const selectAllCheckbox = page.locator('#attendance-select-all')
        await expect(selectAllCheckbox).toHaveCount(1)
        await expect(selectAllCheckbox).not.toBeChecked()

        const btnPresent = page.getByRole('button', { name: 'Отметить выбранных: Были' })
        const btnAbsent = page.getByRole('button', { name: 'Отметить выбранных: Не были' })
        const btnClear = page.locator('.floating-action-btn[aria-label="Снять выделение"]').last()
        await expect(btnPresent).toHaveCount(0)
        await expect(btnAbsent).toHaveCount(0)

        await page.locator('label[for="attendance-select-all"]').click()
        await expect(selectAllCheckbox).toBeChecked()
        await expect(page.locator('.table__grid .table__grid__row.row-selected')).toHaveCount(
            rowCount
        )
        await expect(btnPresent).toBeVisible()
        await expect(btnAbsent).toBeVisible()
        await expect(btnClear).toBeVisible()

        const confirmDialog = page.locator('.app-confirm-dialog__backdrop')
        const presentRadios = page.locator(
            '.table__grid .table__grid__row:not(.attendance-table-header) input.attendance-status-radio[id^="attendance-present-"]'
        )
        const absentRadios = page.locator(
            '.table__grid .table__grid__row:not(.attendance-table-header) input.attendance-status-radio[id^="attendance-absent-"]'
        )
        await expect(presentRadios).toHaveCount(rowCount)
        await expect(absentRadios).toHaveCount(rowCount)

        await btnPresent.click()
        await expect(confirmDialog).toBeVisible()
        await expect(confirmDialog.locator('.app-confirm-dialog__title')).toHaveText(
            'Изменить посещаемость?'
        )
        await expect(confirmDialog.locator('.app-confirm-dialog__btn-confirm')).toHaveText('Были')
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(confirmDialog).toHaveCount(0)
        await expect
            .poll(() => presentRadios.evaluateAll((els) => els.every((el) => el.checked)))
            .toBe(true)
        await expect
            .poll(() => absentRadios.evaluateAll((els) => els.every((el) => !el.checked)))
            .toBe(true)
        await expect(
            page.locator(
                '.table__grid .table__grid__row:not(.attendance-table-header) label.btn-radio.selected[for^="attendance-present-"]'
            )
        ).toHaveCount(rowCount)

        await btnAbsent.click()
        await expect(confirmDialog).toBeVisible()
        await expect(confirmDialog.locator('.app-confirm-dialog__btn-confirm')).toHaveText(
            'Не были'
        )
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(confirmDialog).toHaveCount(0)
        await expect
            .poll(() => absentRadios.evaluateAll((els) => els.every((el) => el.checked)))
            .toBe(true)
        await expect
            .poll(() => presentRadios.evaluateAll((els) => els.every((el) => !el.checked)))
            .toBe(true)

        await btnClear.click()
        await expect(selectAllCheckbox).not.toBeChecked()
        await expect(page.locator('.table__grid .table__grid__row.row-selected')).toHaveCount(0)
        await expect(btnPresent).toHaveCount(0)
        await expect(btnAbsent).toHaveCount(0)

        const tableMetrics = await grid.evaluate((el) => {
            const style = getComputedStyle(el)
            const minWidthRaw =
                style.getPropertyValue('--attendance-table-min-width').trim() ||
                el.style.getPropertyValue('--attendance-table-min-width')
            const headerCells = [
                ...el.querySelectorAll('.attendance-table-header .table__grid__cell')
            ]
            const row = el.querySelector('.table__grid__row:not(.attendance-table-header)')
            return {
                minWidth: Number.parseFloat(minWidthRaw) || 0,
                scrollWidth: el.scrollWidth,
                headerWidths: headerCells.map((cell) => cell.getBoundingClientRect().width),
                rowWidth: row ? row.getBoundingClientRect().width : 0
            }
        })
        // design minimum: sum of column min-widths (52+48+220+220+150)
        expect(tableMetrics.minWidth).toBeGreaterThanOrEqual(690)
        expect(tableMetrics.headerWidths.length).toBeGreaterThanOrEqual(5)
        expect(tableMetrics.scrollWidth + 1).toBeGreaterThanOrEqual(tableMetrics.minWidth)
        expect(tableMetrics.rowWidth + 1).toBeGreaterThanOrEqual(tableMetrics.minWidth)
        for (const width of tableMetrics.headerWidths) {
            expect(width).toBeGreaterThanOrEqual(40)
        }

        await expect(page.locator('.modal__error')).toHaveCount(0)
        expect(pageErrors).toEqual([])
    })

    test('administration page renders compact heading, toolbar and scrollable staff table in viewport', async ({
        page
    }) => {
        test.skip(
            !config.staffEmail || !config.staffPassword,
            'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD (see e2e/README.md)'
        )

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/administration')

        await expect(page.locator('.admin-top')).toBeVisible()
        await expect(
            page.getByRole('tablist', { name: 'Раздел администрирования' })
        ).toBeVisible()
        await expect(page.locator('.app-stat-summary-grid')).toHaveCount(0)
        await expect(page.locator('.admin-page')).toBeVisible()

        const tableWrap = page.locator('.admin-table-wrap')
        await expect(tableWrap).toBeVisible()

        const table = page.locator('.admin-table.app-data-table')
        await expect(table).toBeVisible()
        const tableClass = (await table.getAttribute('class')) || ''
        expect(tableClass.split(/\s+/)).toContain('scrollbar')
        expect(tableClass.split(/\s+/)).toContain('app-data-table')

        const rows = table.locator('.app-data-table__row:not(.app-data-table__row--head)')
        await expect(rows.first()).toBeVisible({ timeout: 20000 })
        expect(await rows.count()).toBeGreaterThan(0)

        const headerCellCount = await table.locator('.app-data-table__cell--head').count()
        expect(headerCellCount).toBeGreaterThanOrEqual(6)
        const headerWidths = await table
            .locator('.app-data-table__row--head .app-data-table__cell--head')
            .evaluateAll((cells) => cells.map((cell) => cell.getBoundingClientRect().width))
        expect(headerWidths.slice(0, -1).every((width) => width >= 80)).toBe(true)
        expect(headerWidths[headerWidths.length - 1]).toBeGreaterThanOrEqual(40)
        expect(headerWidths[headerWidths.length - 1]).toBeLessThanOrEqual(90)

        const firstRowWidths = await rows
            .first()
            .locator('.app-data-table__cell')
            .evaluateAll((cells) => cells.map((cell) => cell.getBoundingClientRect().width))
        expect(firstRowWidths.length).toBe(headerCellCount)
        expect(firstRowWidths.slice(0, -1).every((width) => width >= 80)).toBe(true)
        expect(firstRowWidths[firstRowWidths.length - 1]).toBeLessThanOrEqual(90)

        const layout = await page.evaluate(() => {
            const wrap = document.querySelector('.admin-table-wrap')?.getBoundingClientRect()
            const summary = document.querySelector('.admin-summary')?.getBoundingClientRect()
            return {
                wrapTop: wrap?.top ?? -1,
                wrapBottom: wrap?.bottom ?? -1,
                wrapHeight: wrap?.height ?? -1,
                summaryHeight: summary?.height ?? 0,
                docScrollWidth: document.documentElement.scrollWidth,
                docClientWidth: document.documentElement.clientWidth,
                bodyScrollWidth: document.body.scrollWidth,
                viewportWidth: window.innerWidth,
                viewportHeight: window.innerHeight
            }
        })
        expect(layout.wrapTop).toBeGreaterThanOrEqual(0)
        expect(layout.wrapTop).toBeLessThan(420)
        expect(layout.wrapBottom).toBeGreaterThan(400)
        expect(layout.wrapHeight).toBeGreaterThan(200)
        expect(layout.summaryHeight).toBeLessThanOrEqual(80)
        expect(layout.docScrollWidth).toBeLessThanOrEqual(layout.viewportWidth + 1)
        expect(layout.bodyScrollWidth).toBeLessThanOrEqual(layout.viewportWidth + 1)
        expect(layout.docScrollWidth).toBeLessThanOrEqual(layout.docClientWidth + 1)
    })

    test('student homework page shows assignment card, answer textarea and submit button', async ({
        page
    }) => {
        test.skip(
            !config.studentEmail || !config.studentPassword,
            'Set E2E_STUDENT_EMAIL, E2E_STUDENT_PASSWORD (see e2e/README.md)'
        )

        await login(page, 'student', config.studentEmail, config.studentPassword)
        await page.goto('/homework-student')
        await expect(page.getByRole('heading', { name: 'Домашние задания' })).toBeVisible()

        const grid = page.locator('.homework-list__grid')
        const empty = page.locator('.homework-list__empty')
        await expect(grid.or(empty)).toBeVisible({ timeout: 20000 })

        const cards = page.locator('.grid__item.homework-card')
        if ((await cards.count()) === 0) {
            test.skip(
                true,
                'No homework fixtures for the seeded student; skipping homework layout check'
            )
        }

        let card = config.homeworkTitle
            ? cards.filter({ hasText: config.homeworkTitle }).first()
            : cards.first()
        if ((await card.count()) === 0) {
            card = cards.first()
        }
        await expect(card).toBeVisible()

        const cardBox = await card.boundingBox()
        expect(cardBox).not.toBeNull()
        expect(cardBox.width).toBeGreaterThanOrEqual(300)

        if (
            config.homeworkTitle &&
            (await cards.filter({ hasText: config.homeworkTitle }).count()) > 0
        ) {
            await expect(card.locator('.homework-card__title')).toContainText(config.homeworkTitle)
        }

        const textarea = card.locator('textarea[aria-label="Ответ на домашнее задание"]')
        if ((await textarea.count()) === 0 || !(await textarea.isVisible())) {
            const unsubmittedCard = cards
                .filter({ has: page.locator('textarea[aria-label="Ответ на домашнее задание"]') })
                .first()
            if ((await unsubmittedCard.count()) === 0) {
                test.skip(
                    true,
                    'Student has no unsubmitted homework card; answer form is not rendered for checked/pending work'
                )
            }
            card = unsubmittedCard
            await expect(card).toBeVisible()
        }

        const formCardBox = await card.boundingBox()
        expect(formCardBox).not.toBeNull()
        expect(formCardBox.width).toBeGreaterThanOrEqual(300)
        await expect(card.locator('textarea[aria-label="Ответ на домашнее задание"]')).toBeVisible()
        await expect(card.getByRole('button', { name: 'Отправить решение' })).toBeVisible()
        const textareaBox = await card
            .locator('textarea[aria-label="Ответ на домашнее задание"]')
            .boundingBox()
        expect(textareaBox).not.toBeNull()
        expect(textareaBox.width).toBeGreaterThanOrEqual(200)
        const buttonBox = await card
            .getByRole('button', { name: 'Отправить решение' })
            .boundingBox()
        expect(buttonBox).not.toBeNull()
        expect(buttonBox.width).toBeGreaterThanOrEqual(120)
    })
})
