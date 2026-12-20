import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

const api = '/backend/api/v1'
const staff = (page) => login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
const student = (page) => login(page, 'student', process.env.E2E_STUDENT_EMAIL, process.env.E2E_STUDENT_PASSWORD)

async function successful(response) {
    const body = await response.json()
    expect(response.ok(), JSON.stringify(body)).toBe(true)
    expect(body.success).toBe(true)
    return body.data
}

test('typing history is retained on cancel and removed from the server and local storage on confirmation', async ({ page }) => {
    await student(page)
    const endpoint = `${api}/students/me/typing-results`
    await successful(await page.request.post(endpoint, {
        data: { wpm: 45, accuracy: 98, consistency: 90, chars: 220, elapsed_ms: 60000 }
    }))
    await page.goto('/typing')
    await page.getByRole('tab', { name: 'Рекорды и статистика' }).click()
    const clear = page.locator('.typing-records__head').getByRole('button', { name: 'Очистить историю', exact: true })
    await expect(clear).toBeVisible()
    await clear.click()
    const dialog = page.locator('.app-confirm-dialog__card')
    await expect(dialog).toContainText('Очистить историю тренировок?')
    await expect(dialog).toHaveClass(/app-confirm-dialog__card--danger/)
    await dialog.getByRole('button', { name: 'Отмена', exact: true }).click()
    await expect(clear).toBeVisible()
    expect((await successful(await page.request.get(endpoint))).records).toHaveLength(1)

    await clear.click()
    const deleted = page.waitForResponse((response) =>
        response.url().endsWith('/students/me/typing-results') && response.request().method() === 'DELETE' && response.ok()
    )
    await dialog.getByRole('button', { name: 'Очистить историю', exact: true }).click()
    await deleted
    await expect(clear).toHaveCount(0)
    await expect(page.getByText('Пока нет рекордов.', { exact: false })).toBeVisible()
    expect((await successful(await page.request.get(endpoint))).records).toEqual([])
    expect(await page.evaluate(() => localStorage.getItem('kiberone.typing.history.v1'))).toBeNull()
})

test('chat header distinguishes clearing from deleting and supports deselection and cancellation', async ({ page, browser }) => {
    test.setTimeout(120000)
    const context = await browser.newContext({ baseURL: process.env.E2E_BASE_URL || 'http://localhost:5180' })
    try {
        const child = await context.newPage()
        await student(child)
        const account = (await successful(await child.request.get(`${api}/auth/me`))).account
        await staff(page)
        const chat = await successful(await page.request.post(`${api}/chats`, {
            data: { is_group: 1, title: 'E2E confirmation chat', user_ids: [account.id] }
        }))
        const chatId = chat.chat_id
        const send = async (text) => (await successful(await child.request.post(`${api}/chats/messages`, {
            data: { chat_id: chatId, encrypted_text: text }
        }))).message
        const first = await send('Confirmation message one')
        const second = await send('Confirmation message two')
        const messagesEndpoint = `${api}/chats/messages?chat_id=${chatId}&limit=100`
        await page.goto(`/chat/${chatId}`)
        const firstRow = page.locator(`[data-message-id="${first.id}"]`)
        const secondRow = page.locator(`[data-message-id="${second.id}"]`)
        await expect(firstRow).toBeVisible()
        await expect(secondRow).toBeVisible()

        // Drag through the empty portion of two visible messages to select them.
        const firstBox = await firstRow.boundingBox()
        const secondBox = await secondRow.boundingBox()
        await page.mouse.move(firstBox.x + firstBox.width - 12, firstBox.y + firstBox.height / 2)
        await page.mouse.down()
        await page.mouse.move(secondBox.x + secondBox.width - 12, secondBox.y + secondBox.height / 2, { steps: 8 })
        await page.mouse.up()
        const deselect = page.getByRole('button', { name: 'Снять выделение сообщений' })
        await expect(deselect).toBeVisible()
        await expect(deselect.locator('use')).toHaveAttribute('href', '#icon-cross')
        await deselect.click()
        await expect(deselect).toHaveCount(0)

        const actions = page.getByRole('button', { name: 'Открыть действия чата' })
        const dialog = page.locator('.app-confirm-dialog__card')
        const clear = async () => {
            await actions.click()
            await page.getByRole('button', { name: 'Очистить историю', exact: true }).click()
            await expect(dialog).toContainText('Очистить историю чата?')
            await expect(dialog).toContainText('у всех участников')
        }
        await clear()
        await dialog.getByRole('button', { name: 'Отмена', exact: true }).click()
        await expect(firstRow).toBeVisible()
        const existing = await successful(await page.request.get(messagesEndpoint))
        expect(existing.messages).toHaveLength(2)

        await clear()
        const cleared = page.waitForResponse((response) =>
            response.url().includes('/chats/history/clear') && response.ok()
        )
        await dialog.getByRole('button', { name: 'Очистить историю', exact: true }).click()
        await cleared
        await expect(firstRow).toHaveCount(0)
        expect((await successful(await page.request.get(messagesEndpoint))).messages).toEqual([])

        await actions.click()
        await page.getByRole('button', { name: 'Удалить чат', exact: true }).click()
        await expect(dialog).toContainText('Удалить чат?')
        await expect(dialog.getByRole('button', { name: 'Удалить чат', exact: true })).toBeVisible()
        await dialog.getByRole('button', { name: 'Отмена', exact: true }).click()
        await expect(actions).toBeVisible()
    } finally {
        await context.close()
    }
})

test('empty student search offers one reset on desktop and mobile', async ({ page }) => {
    await staff(page)
    await page.goto('/students')
    const desktopSearch = page.locator('#students-search')
    await expect(desktopSearch).toBeVisible()
    await expect(page.locator('.students-table .app-data-table__row:not(.app-data-table__row--head)').first()).toBeVisible()
    await desktopSearch.fill('e2e-no-matching-student-951')
    const empty = page.locator('.table__no-data')
    await expect(empty).toContainText('Ученики не найдены')
    const reset = page.getByRole('button', { name: 'Сбросить фильтры', exact: true })
    await expect(reset).toHaveCount(1)
    await reset.click()
    await expect(desktopSearch).toHaveValue('')

    await page.setViewportSize({ width: 390, height: 844 })
    const mobileSearch = page.locator('#students-mobile-search')
    await expect(mobileSearch).toBeVisible()
    await page.getByRole('button', { name: 'Открыть фильтр' }).click()
    await expect(page.locator('.students-mobile-filter-panel')).toBeVisible()
    await mobileSearch.fill('e2e-no-matching-student-951')
    await expect(empty).toBeVisible()
    await expect(reset).toHaveCount(1)
    await page.setViewportSize({ width: 1440, height: 900 })
    await expect(page.locator('.students-filter-panel')).toBeVisible()
    await expect(reset).toHaveCount(1)
    await reset.click()
    await expect(desktopSearch).toHaveValue('')
    await expect(empty).toHaveCount(0)
})

test('settings, groups and file import use distinct action names', async ({ page }) => {
    await staff(page)
    await page.goto('/group')
    const deleteGroup = page.getByRole('button', { name: 'Удалить группу' }).first()
    await expect(deleteGroup).toBeVisible()
    await expect(deleteGroup).toHaveAttribute('title', 'Удалить группу')

    await page.goto('/settings?tab=basic')
    await expect(page.getByRole('button', { name: 'Сбросить оформление', exact: true })).toBeVisible()
    await page.goto('/settings?tab=bg')
    await expect(page.getByRole('button', { name: 'Сбросить фон', exact: true })).toBeVisible()

    await page.goto('/administration/bulk')
    await page.getByRole('tab', { name: 'Импорт CSV/XLSX', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Проверить файл', exact: true })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Проверить файл', exact: true })).toBeDisabled()
    await expect(page.getByText('dry run', { exact: false })).toHaveCount(0)
})

test('empty chats and homework use explanatory shared states with the appropriate actions', async ({ page, browser }) => {
    test.setTimeout(120000)
    await staff(page)
    await page.goto('/chat')
    const emptyChat = page.locator('.chat__list .app-empty-state')
    await expect(emptyChat).toContainText('Чатов пока нет')
    await expect(emptyChat).toContainText('Создайте беседу или начните личный диалог с участником.')
    await expect(page.locator('.chat__list').getByRole('button', { name: 'Создать чат', exact: true })).toBeVisible()

    await page.goto('/homework-tutor')
    const homework = page.locator('.grid__item').filter({ hasText: process.env.E2E_HOMEWORK_TITLE }).first()
    await expect(homework).toBeVisible()
    await homework.getByRole('button', { name: 'Удалить задание' }).click()
    await page.locator('.app-confirm-dialog__card').getByRole('button', { name: 'Удалить', exact: true }).click()
    const tutorEmpty = page.locator('.homework-empty')
    await expect(tutorEmpty).toContainText('Добавьте первое задание, выбрав группу и занятие.')
    await expect(tutorEmpty.getByRole('button', { name: 'Добавить задание' })).toBeVisible()
    await tutorEmpty.getByRole('button', { name: 'Добавить задание' }).click()
    await expect(page.locator('.modal')).toBeVisible()

    const context = await browser.newContext({ baseURL: process.env.E2E_BASE_URL || 'http://localhost:5180' })
    try {
        const child = await context.newPage()
        await student(child)
        await child.goto('/homework-student')
        await expect(child.locator('.homework-list__empty')).toContainText('У вас пока нет домашних заданий')
        await expect(child.locator('.homework-list__empty')).toContainText('Когда преподаватель выдаст задание, оно появится здесь.')
    } finally {
        await context.close()
    }
})
