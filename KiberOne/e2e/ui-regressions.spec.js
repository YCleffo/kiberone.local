import { test, expect } from '@playwright/test'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || '',
    studentEmail: process.env.E2E_STUDENT_EMAIL || '',
    studentPassword: process.env.E2E_STUDENT_PASSWORD || '',
    groupName: process.env.E2E_GROUP_NAME || '',
    studentName: process.env.E2E_STUDENT_NAME || '',
    homeworkTitle: process.env.E2E_HOMEWORK_TITLE || ''
}

async function login(page, role, email, password) {
    await page.goto('/login')
    await page.locator(`label[for="login-role-${role}"]`).click()
    await page.locator('#login-email').fill(email)
    await page.locator('#login-password').fill(password)
    await page.getByRole('button', { name: 'Войти' }).click()
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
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
    await rows.first().locator('.attendance-status-option--absent').click()
    await expect(
        rows.first().locator('.attendance-status-option--absent input.attendance-status-radio')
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

        const homeworkLink = page
            .locator('.nav__links a.nav__link__a[href="/homework-tutor"]')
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
            firstRow.locator('.attendance-status-option--absent input.attendance-status-radio')
        ).toBeChecked()

        await homeLink.click()
        await expectUnsavedDialog(page)
        await page.locator('.app-confirm-dialog__btn-cancel').click()
        await expect(page.locator('.app-confirm-dialog__backdrop')).toHaveCount(0)
        expect(new URL(page.url()).pathname).toBe('/attendance')
    })

    test('attendance bulk toolbar is below table and bulk presence actions update all selected rows', async ({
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
        const toolbar = page.locator('.attendance-bulk-toolbar')
        await expect(grid).toBeVisible()
        await expect(toolbar).toBeVisible()

        const gridBox = await grid.boundingBox()
        const toolbarBox = await toolbar.boundingBox()
        expect(gridBox).not.toBeNull()
        expect(toolbarBox).not.toBeNull()
        expect(toolbarBox.y).toBeGreaterThanOrEqual(gridBox.y + gridBox.height - 1)

        const domOrder = await page.evaluate(() => {
            const table = document.querySelector('.table__grid')
            const bulk = document.querySelector('.attendance-bulk-toolbar')
            return Boolean(
                table &&
                bulk &&
                table.compareDocumentPosition(bulk) & Node.DOCUMENT_POSITION_FOLLOWING
            )
        })
        expect(domOrder).toBe(true)

        const btnPresent = toolbar.getByRole('button', { name: 'Были', exact: true })
        const btnAbsent = toolbar.getByRole('button', { name: 'Не были', exact: true })
        const btnClear = toolbar.getByRole('button', { name: 'Снять', exact: true })
        await expect(btnPresent).toBeVisible()
        await expect(btnAbsent).toBeVisible()
        await expect(btnClear).toBeVisible()
        await expect(btnPresent).toBeDisabled()
        await expect(btnAbsent).toBeDisabled()
        await expect(btnClear).toBeDisabled()

        const counter = toolbar.locator('.attendance-bulk-check strong')
        await expect(counter).toHaveText('Выбрать всех')

        await page.locator('label[for="attendance-bulk-select-all"]').click()
        await expect(counter).toHaveText(`Выбрано: ${rowCount}`)
        await expect(page.locator('#attendance-bulk-select-all')).toBeChecked()
        await expect(page.locator('.table__grid .table__grid__row.row-selected')).toHaveCount(
            rowCount
        )
        await expect(btnPresent).toBeEnabled()
        await expect(btnAbsent).toBeEnabled()
        await expect(btnClear).toBeEnabled()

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
                '.table__grid .table__grid__row:not(.attendance-table-header) .attendance-status-option--present'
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
        await expect(counter).toHaveText('Выбрать всех')
        await expect(btnPresent).toBeDisabled()
        await expect(btnAbsent).toBeDisabled()
        await expect(btnClear).toBeDisabled()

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
        expect(tableMetrics.minWidth).toBeGreaterThanOrEqual(800)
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

        await expect(page.locator('.app-page-header__heading')).toHaveText('Администрирование')
        await expect(page.locator('.app-stat-summary-grid')).toHaveCount(0)
        await expect(page.locator('.admin-page')).toBeVisible()

        const tableWrap = page.locator('.admin-table-wrap')
        await expect(tableWrap).toBeVisible()

        const table = page.locator('.admin-table.app-data-table')
        await expect(table).toBeVisible()
        const tableClass = (await table.getAttribute('class')) || ''
        expect(tableClass.split(/\s+/)).toContain('scroll')
        expect(tableClass.split(/\s+/)).toContain('app-data-table')

        const rows = table.locator('.app-data-table__row:not(.app-data-table__row--head)')
        await expect(rows.first()).toBeVisible({ timeout: 20000 })
        expect(await rows.count()).toBeGreaterThan(0)

        const headerCellCount = await table.locator('.app-data-table__cell--head').count()
        expect(headerCellCount).toBeGreaterThanOrEqual(6)
        const headerWidths = await table
            .locator('.app-data-table__row--head .app-data-table__cell--head')
            .evaluateAll((cells) => cells.map((cell) => cell.getBoundingClientRect().width))
        for (const width of headerWidths) {
            expect(width).toBeGreaterThanOrEqual(80)
        }

        const firstRowWidths = await rows
            .first()
            .locator('.app-data-table__cell')
            .evaluateAll((cells) => cells.map((cell) => cell.getBoundingClientRect().width))
        expect(firstRowWidths.length).toBe(headerCellCount)
        for (const width of firstRowWidths) {
            expect(width).toBeGreaterThanOrEqual(80)
        }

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
