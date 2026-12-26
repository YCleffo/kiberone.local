import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

test('shared actions menu, mobile student row and birthdate calendar work through their real routes', async ({
    page
}) => {
    test.setTimeout(180000)
    const errors = []
    page.on('pageerror', (error) => errors.push(error.message))
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    await page.goto('/group')
    const actions = page.getByRole('button', { name: 'Действия', exact: true })
    const groupMenu = page.getByRole('menu')
    const openGroups = async () => {
        await actions.click()
        await page.getByRole('menuitem', { name: 'Группа', exact: true }).click()
        await expect(groupMenu).toContainText(process.env.E2E_GROUP_NAME)
    }
    await openGroups()
    await actions.click()
    await expect(groupMenu).toBeHidden()
    await openGroups()
    await groupMenu.getByRole('menuitem', { name: process.env.E2E_GROUP_NAME, exact: true }).click()
    await expect(groupMenu).toBeHidden()

    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/students')
    const row = page
        .locator('.students__view .mobile__group__dropdown')
        .filter({ hasText: process.env.E2E_STUDENT_NAME })
        .first()
    const trigger = row.locator('.dropdown__button')
    await expect(trigger).toBeVisible()
    await trigger.click()
    await expect(trigger).toHaveAttribute('aria-expanded', 'true')
    await expect(row.getByRole('button', { name: 'Информация' })).toBeVisible()
    await trigger.click()
    await expect(trigger).toHaveAttribute('aria-expanded', 'false')
    await expect(row.getByRole('button', { name: 'Информация' })).toBeHidden()

    await page.getByRole('button', { name: 'Действия', exact: true }).click()

    await page.getByRole('menuitem', { name: 'Добавить ученика' }).click()
    const modal = page.locator('.modal')
    await expect(modal).toBeVisible()
    await modal.locator('.student-birthday-trigger').click()
    const calendar = modal.locator('.calendar-picker-panel')
    await expect(calendar.locator('.years-grid')).toBeVisible()
    await calendar.locator('.year-cell').first().click()
    await expect(calendar.locator('.months-grid')).toBeVisible()
    await calendar.locator('.month-cell').first().click()
    await expect(calendar.locator('.calendar-grid')).toBeVisible()
    await calendar.locator('.calendar-grid button.day:not(.prev):not(.next)').first().click()
    await expect(calendar).toBeHidden()
    await expect(modal.locator('.student-birthday-trigger')).toContainText('Новое')
    expect(errors).toEqual([])
})

test('profile cropper produces a 660px preview and closes the editor', async ({ page }) => {
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    await page.goto('/lk')
    await page.getByRole('button', { name: 'Редактировать', exact: true }).click()
    const png = await page.evaluate(() => {
        const canvas = document.createElement('canvas')
        canvas.width = 160
        canvas.height = 100
        const context = canvas.getContext('2d')
        context.fillStyle = '#2260ff'
        context.fillRect(0, 0, canvas.width, canvas.height)
        return canvas.toDataURL('image/png').split(',')[1]
    })
    await page
        .locator('input#avatar')
        .setInputFiles({
            name: 'crop-test.png',
            mimeType: 'image/png',
            buffer: Buffer.from(png, 'base64')
        })
    const cropper = page.locator('.image__crop_wrapper')
    await expect(cropper.locator('.cropper-crop-box')).toBeVisible()
    await expect(page.locator('.modal')).toBeHidden()
    await expect(page.locator('.app-dialog-surface:visible')).toHaveCount(1)
    await cropper.getByRole('button', { name: 'Обрезать', exact: true }).click()
    await expect(cropper).toBeHidden()
    const preview = page.locator('.final-avatar')
    await expect(preview).toBeVisible()
    await expect
        .poll(() => preview.evaluate((img) => [img.naturalWidth, img.naturalHeight]))
        .toEqual([660, 660])
})

test('attachment crop and preview use one visible dialog and preserve the homework form', async ({ page }) => {
    test.setTimeout(120000)
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    await page.goto('/homework-tutor')
    await page.getByRole('button', { name: 'Действия', exact: true }).click()
    await page.getByRole('menuitem', { name: /Добавить задание/ }).click()
    const form = page.locator('.modal')
    await form.locator('#hwGroup').click()
    await page.getByRole('option', { name: process.env.E2E_GROUP_NAME, exact: true }).click()
    await expect(form.locator('#hwLesson')).toBeVisible()
    await expect(form.locator('#hwLesson')).not.toContainText('Выберите занятие')
    const title = `E2E файл ${Date.now()}`
    await form.locator('#hwTitle').fill(title)
    await form.locator('#hwDescription').fill('Проверка вложенного редактора')
    await form.getByRole('button', { name: 'Прикрепить файл' }).click()
    const png = await page.evaluate(() => {
        const canvas = document.createElement('canvas')
        canvas.width = 160
        canvas.height = 100
        const context = canvas.getContext('2d')
        context.fillStyle = '#2260ff'
        context.fillRect(0, 0, canvas.width, canvas.height)
        return canvas.toDataURL('image/png').split(',')[1]
    })
    await form.locator('input[type="file"]').setInputFiles({
        name: 'original.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64')
    })
    await form.getByRole('button', { name: 'Редактировать изображение' }).click()
    const crop = page.locator('.crop-image-modal')
    await expect(crop.locator('.cropper-crop-box')).toBeVisible()
    await expect(form).toBeHidden()
    await crop.locator('#crop-image-file-name').fill('Edited')
    await crop.getByRole('button', { name: 'Сохранить', exact: true }).click()
    await expect(crop).toBeHidden()
    await expect(form).toBeVisible()
    await expect(page.locator('.toast-container')).toBeHidden()
    await expect(form.getByAltText('Edited.png')).toBeVisible()
    await form.getByRole('button', { name: 'Готово', exact: true }).click()
    await expect(form.locator('#hwTitle')).toHaveValue(title)
    await form.locator('button[type="submit"]').click()
    await expect(form).toBeHidden()
    await expect(page.locator('.toast-container')).toBeVisible()

    await page.goto('/homework-tutor')
    const card = page.locator('.grid__item').filter({ hasText: title }).first()
    await card.getByRole('button', { name: 'Прикрепленные файлы' }).click()
    await expect(form).toBeVisible()
    await form.getByText('Edited.png', { exact: true }).dblclick()
    const preview = page.locator('.preview-modal')
    await expect(preview.locator('.preview-image')).toBeVisible()
    await expect(form).toBeHidden()
    await page.goBack()
    await expect(preview).toBeHidden()
    await expect(form).toBeVisible()
    await page.keyboard.press('Escape')
    await expect(form).toBeHidden()
    await expect(page.locator('.app-confirm-dialog__backdrop')).toBeHidden()
    await card.getByRole('button', { name: 'Удалить задание' }).click()
    await page.locator('.app-confirm-dialog__btn-confirm').click()
    await expect(card).toHaveCount(0)
})
