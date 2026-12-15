import { test, expect } from '@playwright/test'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || '',
    groupName: process.env.E2E_GROUP_NAME || '',
    studentName: process.env.E2E_STUDENT_NAME || ''
}

async function login(page, role, email, password) {
    await page.goto('/login')
    await page.locator(`.app-tab-item[data-value="${role}"]`).click()
    await page.locator('#login-email').fill(email)
    await page.locator('#login-password').fill(password)
    await page.getByRole('button', { name: 'Войти' }).click()
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
}

async function dismissSuccessMessage(page) {
    const success = page.locator('.success__message')
    await success.waitFor({ state: 'visible', timeout: 5000 }).catch(() => {})
    if (await success.isVisible().catch(() => false)) {
        await success.click({ timeout: 1500 }).catch(() => {})
    }
    await expect(success)
        .toBeHidden({ timeout: 5000 })
        .catch(() => {})
}

async function closePasswordModalIfOpen(page) {
    const modal = page.locator('.modal')
    const isOpen = await modal.isVisible().catch(() => false)
    if (!isOpen) return
    const closeButton = modal.getByRole('button', { name: 'Закрыть', exact: true })
    if (await closeButton.isVisible().catch(() => false)) {
        await closeButton.click()
        await expect(modal).toBeHidden({ timeout: 15000 })
    }
}

async function openRowMenu(page, row) {
    await row.locator('.row-actions-btn').click()
    const menu = page.locator('.content__menu__body')
    await expect(menu).toBeVisible()
    return menu
}

async function clickRowAction(page, row, label) {
    const menu = await openRowMenu(page, row)
    await menu.locator('.content__menu__item').filter({ hasText: label }).first().click()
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

test.describe('KiberOne CRUD scenarios', () => {
    test.skip(
        () => !config.staffEmail || !config.staffPassword,
        'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD (see e2e/README.md)'
    )

    test('staff can create, edit and delete a staff member from administration', async ({
        page
    }) => {
        const unique = Date.now().toString(36)
        const email = `e2e_staff_${unique}@example.test`
        const firstName = `E2E Сотрудник ${unique}`
        const updatedFirstName = `E2E Сотрудник ${unique} Обновлён`

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/administration')
        await expect(page.locator('.admin-table')).toBeVisible({ timeout: 20000 })

        await page.getByRole('button', { name: 'Добавить сотрудника' }).first().click()
        const modal = page.locator('.modal')
        await expect(modal).toBeVisible()
        await modal.locator('#csf-first_name').fill(firstName)
        await modal.locator('#csf-last_name').fill('Тест')
        await modal.locator('#csf-email').fill(email)
        await modal.getByRole('button', { name: 'Создать' }).click()
        await expect(page.getByRole('dialog', { name: 'Новый пароль' })).toBeVisible({ timeout: 20000 })
        await closePasswordModalIfOpen(page)
        await dismissSuccessMessage(page)

        const rows = page.locator('.admin-table .app-data-table__row')
        const createdRow = rows.filter({ hasText: email }).first()
        await expect(createdRow).toBeVisible({ timeout: 20000 })
        await expect(createdRow).toContainText(firstName)

        await clickRowAction(page, createdRow, 'Редактировать')
        const editModal = page.locator('.modal')
        await expect(editModal).toBeVisible()
        await editModal.locator('#csf-first_name').fill(updatedFirstName)
        await editModal.getByRole('button', { name: 'Сохранить' }).click()
        await expect(editModal).toBeHidden({ timeout: 20000 })
        await dismissSuccessMessage(page)

        const updatedRow = page.locator('.admin-table .app-data-table__row').filter({ hasText: email }).first()
        await expect(updatedRow).toContainText(updatedFirstName, { timeout: 20000 })

        await clickRowAction(page, updatedRow, 'Удалить')
        const confirmDialog = page.locator('.app-confirm-dialog__backdrop')
        await expect(confirmDialog).toBeVisible()
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(page.locator('.admin-table .app-data-table__row').filter({ hasText: email })).toHaveCount(0, {
            timeout: 20000
        })
        await dismissSuccessMessage(page)
    })

    test('admin can create, approve, edit and delete a parent', async ({ page }) => {
        const unique = Date.now().toString(36)
        const email = `e2e_parent_${unique}@example.test`
        const firstName = `E2E Родитель ${unique}`
        const updatedFirstName = `E2E Родитель ${unique} Обновлён`

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/administration/parents')
        await expect(page.getByRole('heading', { name: 'Родители' })).toBeVisible({ timeout: 20000 })

        await page.getByRole('button', { name: 'Добавить родителя' }).first().click()
        const modal = page.locator('.modal')
        await expect(modal).toBeVisible()
        await modal.locator('#parent-first-name').fill(firstName)
        await modal.locator('#parent-last-name').fill('Тестов')
        await modal.locator('#parent-email').fill(email)
        await modal.locator('#parent-phone').fill('+7 999 000-00-00')
        if (config.studentName) {
            const childButton = modal.getByRole('button', { name: config.studentName })
            if ((await childButton.count()) > 0) {
                await childButton.first().click()
            }
        }
        await modal.getByRole('button', { name: 'Создать' }).click()
        await expect(page.getByRole('dialog', { name: 'Новый пароль' })).toBeVisible({ timeout: 20000 })
        await closePasswordModalIfOpen(page)
        await dismissSuccessMessage(page)

        const rows = page.locator('.parents-table-wrap .app-data-table__row')
        const createdRow = rows.filter({ hasText: email }).first()
        await expect(createdRow).toBeVisible({ timeout: 20000 })
        await expect(createdRow).toContainText(firstName)

        if (await createdRow.getByText('Ожидает', { exact: true }).count()) {
            await clickRowAction(page, createdRow, 'Одобрить')
            await expect(createdRow).toContainText('Активный', { timeout: 20000 })
            await dismissSuccessMessage(page)
        }

        const editableRow = rows.filter({ hasText: email }).first()
        await clickRowAction(page, editableRow, 'Редактировать')
        const editModal = page.locator('.modal')
        await expect(editModal).toBeVisible()
        await editModal.locator('#parent-first-name').fill(updatedFirstName)
        await editModal.getByRole('button', { name: 'Сохранить' }).click()
        await expect(editModal).toBeHidden({ timeout: 20000 })
        await dismissSuccessMessage(page)

        const updatedRow = page.locator('.parents-table-wrap .app-data-table__row').filter({ hasText: email }).first()
        await expect(updatedRow).toContainText(updatedFirstName, { timeout: 20000 })

        await clickRowAction(page, updatedRow, 'Удалить')
        const confirmDialog = page.locator('.app-confirm-dialog__backdrop')
        await expect(confirmDialog).toBeVisible()
        await expect(confirmDialog.locator('.app-confirm-dialog__title')).toHaveText('Удалить родителя?')
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(page.locator('.parents-table-wrap .app-data-table__row').filter({ hasText: email })).toHaveCount(0, {
            timeout: 20000
        })
        await dismissSuccessMessage(page)
    })

    test('staff can create, edit and delete a student', async ({ page }) => {
        const unique = Date.now().toString(36)
        const email = `e2e_student_crud_${unique}@example.test`
        const lastName = `Ученик ${unique}`
        const updatedLastName = `Ученик ${unique} Обновлён`

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/students')
        await expect(page.locator('.students-page')).toBeVisible({ timeout: 20000 })

        await page.locator('.students-create-btn').click()
        const modal = page.locator('.modal')
        await expect(modal).toBeVisible()
        await modal.locator('#first_name').fill('E2E')
        await modal.locator('#last_name').fill(lastName)
        await modal.locator('#email').fill(email)

        await modal.locator('#student-group').click()
        const groupOptions = page.locator('.app-select-option')
        await expect(groupOptions.first()).toBeVisible()
        const groupOption = config.groupName
            ? groupOptions.filter({ hasText: config.groupName }).first()
            : groupOptions.first()
        await expect(groupOption).toBeVisible()
        await groupOption.click()

        await modal.locator('#student-status').click()
        const statusOptions = page.locator('.app-select-option')
        await expect(statusOptions.first()).toBeVisible()
        await statusOptions.filter({ hasText: 'Активный' }).first().click()

        await modal.getByRole('button', { name: 'Добавить' }).click()
        await expect(modal).toBeHidden({ timeout: 20000 })
        await dismissSuccessMessage(page)

        const searchInput = page.locator('#students-search')
        await searchInput.fill(lastName)
        const rows = page.locator('.students-page .app-data-table__row')
        const createdRow = rows.filter({ hasText: lastName }).first()
        await expect(createdRow).toBeVisible({ timeout: 20000 })
        await expect(createdRow).toContainText('E2E')

        await clickRowAction(page, createdRow, 'Редактировать')
        const editModal = page.locator('.modal')
        await expect(editModal).toBeVisible()
        await editModal.locator('#last_name').fill(updatedLastName)
        await editModal.getByRole('button', { name: 'Сохранить' }).click()
        await expect(editModal).toBeHidden({ timeout: 20000 })
        await dismissSuccessMessage(page)

        await searchInput.fill(updatedLastName)
        const updatedRow = page.locator('.students-page .app-data-table__row').filter({ hasText: updatedLastName }).first()
        await expect(updatedRow).toBeVisible({ timeout: 20000 })
        await expect(updatedRow).toContainText('E2E')

        await clickRowAction(page, updatedRow, 'Удалить')
        const confirmDialog = page.locator('.app-confirm-dialog__backdrop')
        await expect(confirmDialog).toBeVisible()
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(page.locator('.students-page .app-data-table__row').filter({ hasText: updatedLastName })).toHaveCount(0, {
            timeout: 20000
        })
        await dismissSuccessMessage(page)
    })

    test('staff can create, edit and delete homework', async ({ page }) => {
        const unique = Date.now().toString(36)
        const title = `E2E ДЗ CRUD ${unique}`
        const updatedTitle = `E2E ДЗ CRUD ${unique} обновлено`

        await login(page, 'staff', config.staffEmail, config.staffPassword)
        await page.goto('/attendance')
        await ensureAttendanceTable(page)

        await page.getByRole('button', { name: 'Новое задание' }).click()
        const createModal = page.locator('.modal')
        await expect(createModal).toBeVisible()
        await createModal.locator('#hwTitle').fill(title)
        await createModal.locator('#hwDescription').fill(`E2E описание ${unique}`)
        await createModal.locator('button[type="submit"]').click()
        await expect(createModal).toBeHidden({ timeout: 20000 })
        await dismissSuccessMessage(page)

        await page.goto('/homework-tutor')
        const card = page.locator('.grid__item').filter({ hasText: title }).first()
        await expect(card).toBeVisible({ timeout: 20000 })

        await card.getByRole('button', { name: 'Редактировать задание' }).click()
        const editModal = page.locator('.modal')
        await expect(editModal).toBeVisible()
        await editModal.locator('#hwTitle').fill(updatedTitle)
        await editModal.locator('#hwDescription').fill(`E2E обновлённое описание ${unique}`)
        await editModal.locator('button[type="submit"]').click()
        await expect(editModal).toBeHidden({ timeout: 20000 })
        await dismissSuccessMessage(page)

        const updatedCard = page.locator('.grid__item').filter({ hasText: updatedTitle }).first()
        await expect(updatedCard).toBeVisible({ timeout: 20000 })
        await expect(updatedCard.locator('.homework-card__title')).toContainText(updatedTitle)

        await updatedCard.getByRole('button', { name: 'Удалить задание' }).click()
        const confirmDialog = page.locator('.app-confirm-dialog__backdrop')
        await expect(confirmDialog).toBeVisible()
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(page.locator('.grid__item').filter({ hasText: updatedTitle })).toHaveCount(0, {
            timeout: 20000
        })
        await dismissSuccessMessage(page)
    })
})
