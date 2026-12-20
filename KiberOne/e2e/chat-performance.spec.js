import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

const api = '/backend/api/v1'

async function successful(response) {
    const body = await response.json()
    expect(response.ok(), JSON.stringify(body)).toBe(true)
    expect(body.success).toBe(true)
    return body.data
}

test('chat coalesces its initial requests, marks visible messages read and loads emoji data on demand', async ({ page, browser }) => {
    test.setTimeout(120000)
    const studentContext = await browser.newContext({ baseURL: process.env.E2E_BASE_URL || 'http://localhost:5180' })
    const studentPage = await studentContext.newPage()
    try {
        await login(studentPage, 'student', process.env.E2E_STUDENT_EMAIL, process.env.E2E_STUDENT_PASSWORD)
        const student = await successful(await studentPage.request.get(`${api}/auth/me`))
        await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
        const chat = await successful(await page.request.post(`${api}/chats`, {
            data: { is_group: 1, title: 'E2E performance chat', user_ids: [student.account.id] }
        }))
        const chatId = chat.chat_id
        const sendIncoming = (text) => studentPage.request.post(`${api}/chats/messages`, {
            data: { chat_id: chatId, encrypted_text: text }
        }).then(successful)

        const incoming = await sendIncoming('E2E incoming initial message')
        let listRequests = 0
        let emojiRequests = 0
        page.on('request', (request) => {
            const url = new URL(request.url())
            if (request.method() === 'GET' && url.pathname === `${api}/chats` && url.searchParams.get('with_latest') === '1') listRequests++
            if (/\/all-[\w-]+\.json$/.test(url.pathname)) emojiRequests++
        })
        await page.route('**/backend/api/v1/chats?with_latest=1', async (route) => {
            // Keep the list request in flight just long enough for both mount callers to overlap.
            await new Promise((resolve) => setTimeout(resolve, 600))
            await route.continue()
        })
        let readAttempts = 0
        await page.route('**/backend/api/v1/chats/messages/read', async (route) => {
            if (++readAttempts === 1) {
                await route.fulfill({ status: 503, json: { success: false } })
            } else {
                await route.continue()
            }
        })
        const read = page.waitForResponse((response) =>
            response.url().endsWith('/chats/messages/read') && response.ok()
        )
        await page.goto(`/chat/${chatId}`)
        const firstMessage = page.locator(`[data-message-id="${incoming.message.id}"]`)
        await expect(firstMessage).toContainText('E2E incoming initial message')
        const readResult = await successful(await read)
        expect(readResult.message_ids).toContain(incoming.message.id)
        expect(readAttempts).toBeGreaterThanOrEqual(2)
        expect(listRequests).toBe(1)
        expect(emojiRequests).toBe(0)

        // The visibility observer must register subsequently appended messages as well.
        const nextRead = page.waitForResponse((response) =>
            response.url().endsWith('/chats/messages/read') && response.ok()
        )
        const appended = await sendIncoming('E2E incoming appended message')
        await expect(page.locator(`[data-message-id="${appended.message.id}"]`)).toBeVisible({ timeout: 20000 })
        expect((await successful(await nextRead)).message_ids).toContain(appended.message.id)

        await page.getByRole('button', { name: 'Выбрать эмодзи' }).click()
        await expect(page.locator('.emoji-picker .emoji-mart-emoji').first()).toBeVisible({ timeout: 20000 })
        expect(emojiRequests).toBe(1)
        await page.locator('.emoji-picker .emoji-mart-emoji').first().click()
        const editor = page.locator('[contenteditable="true"]').first()
        await expect(editor).not.toBeEmpty()
        await editor.fill('E2E outgoing message')
        await page.getByRole('button', { name: 'Отправить сообщение', exact: true }).click()
        await expect(page.locator('[data-message-id]').filter({ hasText: 'E2E outgoing message' }).first()).toBeVisible()
    } finally {
        await studentContext.close()
    }
})
