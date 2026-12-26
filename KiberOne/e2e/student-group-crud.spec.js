import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

test('real student and group CRUD with only the required student names', async ({ page }) => {
    test.setTimeout(180000)
    const suffix = Date.now().toString(36)
    const first = `Ученик ${suffix} А`
    const second = `Ученик ${suffix} Б`
    const edited = `${first} Обновлён`
    const modal = page.locator('.modal')
    const toast = page.locator('.toast-container')
    const studentRows = page.locator('.students-page .app-data-table__row')
    const groupRows = page.locator('.groups-table .app-data-table__row')

    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    await page.goto('/students')

    const addStudent = async () => {
        await page.getByRole('button', { name: 'Действия', exact: true }).click()
        await page.getByRole('menuitem', { name: 'Добавить ученика', exact: true }).click()
    }
    const confirm = page.locator('.app-confirm-dialog__backdrop')
    await addStudent()
    await expect(modal).toBeVisible()
    expect(await modal.evaluate(element => getComputedStyle(element).scale)).toBe('none')
    await modal.getByRole('button', { name: 'Закрыть окно' }).click()
    await expect(modal).toBeHidden()
    await expect(confirm).toBeHidden()

    await addStudent()
    await modal.locator('#first_name').fill('Изменение')
    await modal.getByRole('button', { name: 'Закрыть окно' }).click()
    await expect(confirm).toBeVisible()
    await expect(modal).toBeHidden()
    await expect(modal).toHaveAttribute('inert', '')
    await confirm.getByRole('button', { name: 'Остаться' }).click()
    await expect(modal).toBeVisible()
    await expect(modal.locator('#first_name')).toHaveValue('Изменение')
    await page.keyboard.press('Escape')
    await confirm.locator('.app-confirm-dialog__btn-confirm').click()
    await expect(modal).toBeHidden()
    await expect(confirm).toBeHidden()

    for (const lastName of [first, second]) {
        await addStudent()
        await expect(modal.locator('[name="student_contract"]:checked')).toHaveValue('Нет')
        await expect(modal.locator('[name="student_status"]:checked')).toHaveValue('Неактивный')
        await expect(modal.locator('#email')).not.toHaveAttribute('required', '')
        await modal.locator('#first_name').fill('E2E')
        await modal.locator('#last_name').fill(lastName)
        const saved = page.waitForResponse(response =>
            response.url().endsWith('/staff/students') && response.request().method() === 'POST'
        )
        await modal.getByRole('button', { name: 'Добавить', exact: true }).click()
        const response = await saved
        expect(response.status()).toBe(201)
        const { data } = await response.json()
        expect(data.student).toMatchObject({
            first_name: 'E2E', last_name: lastName, contract: 'Нет',
            status: 'Неактивный', birthdate: null, email: null
        })
        await expect(modal).toBeHidden()
        await expect(confirm).toBeHidden()
        await expect(toast).toContainText('Ученик добавлен')
        await expect(studentRows.filter({ hasText: lastName })).toHaveCount(1)
        if (lastName === first) {
            await addStudent()
            await expect(modal).toBeVisible()
            await expect(toast).toBeHidden()
            await modal.locator('#first_name').fill('Отложенное уведомление')
            await modal.getByRole('button', { name: 'Закрыть окно' }).click()
            await expect(confirm).toBeVisible()
            await expect(modal).toBeHidden()
            await expect(toast).toBeHidden()
            // The three-second toast must survive even a longer dialog interaction.
            await page.waitForTimeout(3300)
            await page.keyboard.press('Escape')
            await expect(modal).toBeVisible()
            await expect(modal.locator('#first_name')).toHaveValue('Отложенное уведомление')
            await expect(toast).toBeHidden()
            await modal.getByRole('button', { name: 'Закрыть окно' }).click()
            await confirm.locator('.app-confirm-dialog__btn-confirm').click()
            await expect(confirm).toBeHidden()
            await expect(modal).toBeHidden()
            await expect(toast).toBeVisible()
            await expect(toast).toContainText('Ученик добавлен')
            await toast.getByRole('button', { name: 'Закрыть уведомление' }).click()
            await expect(toast).toBeHidden()
        }
    }

    await page.goto('/group')
    await page.getByRole('button', { name: 'Действия', exact: true }).click()
    await page.getByRole('menuitem', { name: 'Добавить группу', exact: true }).click()
    await modal.getByRole('button', { name: 'Сб', exact: true }).click()
    await modal.getByRole('button', { name: new RegExp(first) }).click()
    const groupCreated = page.waitForResponse(response =>
        response.url().endsWith('/staff/groups') && response.request().method() === 'POST'
    )
    await modal.getByRole('button', { name: 'Добавить', exact: true }).click()
    const groupResponse = await groupCreated
    expect(groupResponse.ok()).toBeTruthy()
    const groupId = (await groupResponse.json()).data.group_id
    await expect(modal).toBeHidden()
    await expect(toast).toContainText('успешно создана')

    const groupRow = groupRows.filter({ hasText: `ID: ${groupId}` })
    await groupRow.getByRole('button', { name: 'Редактировать группу' }).click()
    await expect(modal.getByRole('button', { name: new RegExp(first) })).toHaveAttribute('aria-pressed', 'true')
    await modal.getByRole('button', { name: 'Закрыть окно' }).click()
    await expect(modal).toBeHidden()
    await expect(confirm).toBeHidden()
    await groupRow.getByRole('button', { name: 'Редактировать группу' }).click()
    await modal.getByRole('button', { name: 'Вс', exact: true }).click()
    await expect(modal.getByRole('button', { name: new RegExp(first) })).toHaveAttribute('aria-pressed', 'true')
    await modal.getByRole('button', { name: new RegExp(second) }).click()
    await modal.getByRole('button', { name: 'Сохранить', exact: true }).click()
    await expect(modal).toBeHidden()
    await expect(groupRow).toContainText('Вс 12:00')
    await expect(toast).toContainText('успешно обновлена')

    await page.goto('/students')
    const rowAction = async (lastName, action) => {
        await studentRows.filter({ hasText: lastName }).locator('.row-actions-btn').click()
        await page.locator('.content__menu__item').filter({ hasText: action }).first().click()
    }
    await rowAction(first, 'Редактировать')
    await expect(modal.locator('#student-group')).toContainText('Вс 12:00')
    const inviteCreated = page.waitForResponse(response => response.url().endsWith('/staff/students/generate-invite') && response.status() === 201)
    await modal.getByRole('button', { name: 'Создать код' }).click()
    await inviteCreated
    await expect(modal.getByText('Код приглашения:', { exact: false })).toBeVisible()
    await expect(toast).toBeHidden()
    await modal.locator('#last_name').fill(edited)
    await modal.getByRole('button', { name: 'Сохранить', exact: true }).click()
    await expect(modal).toBeHidden()
    await expect(toast).toContainText('Данные ученика обновлены')
    await expect(studentRows.filter({ hasText: edited })).toContainText('Неактивный')

    for (const lastName of [edited, second]) {
        await rowAction(lastName, 'Удалить')
        await page.locator('.app-confirm-dialog__btn-confirm').click()
        await expect(studentRows.filter({ hasText: lastName })).toHaveCount(0)
        await expect(toast).toContainText('Ученик удалён')
    }

    await page.goto('/group')
    await groupRow.getByRole('button', { name: 'Удалить группу' }).click()
    await page.locator('.app-confirm-dialog__btn-confirm').click()
    await expect(groupRow).toHaveCount(0)
    await expect(toast).toContainText('Группа удалена')
})
