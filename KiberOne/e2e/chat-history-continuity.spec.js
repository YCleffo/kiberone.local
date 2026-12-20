import { test, expect } from '@playwright/test'
import { fileURLToPath } from 'node:url'
import { login } from './helpers/auth.js'
import { runPhp, describePhpFailure } from './php-runner.mjs'

const api = '/backend/api/v1'

async function successful(response) {
    const body = await response.json()
    expect(response.ok(), JSON.stringify(body)).toBe(true)
    expect(body.success).toBe(true)
    return body.data
}

test('historical chat remains contiguous during polling, search and sending', async ({
    page,
    browser
}) => {
    test.skip(process.env.E2E_ISOLATED_DB !== '1', 'Requires isolated history fixtures')
    test.setTimeout(180000)
    const studentContext = await browser.newContext({
        baseURL: process.env.E2E_BASE_URL || 'http://localhost:5180'
    })
    try {
        const studentPage = await studentContext.newPage()
        await login(
            studentPage,
            'student',
            process.env.E2E_STUDENT_EMAIL,
            process.env.E2E_STUDENT_PASSWORD
        )
        const student = await successful(await studentPage.request.get(api + '/auth/me'))
        await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
        const chat = await successful(
            await page.request.post(api + '/chats', {
                data: { is_group: 1, title: 'E2E virtual chat', user_ids: [student.account.id] }
            })
        )
        const sendIncoming = (text) =>
            studentPage.request
                .post(api + '/chats/messages', {
                    data: { chat_id: chat.chat_id, encrypted_text: text }
                })
                .then(successful)
        const seed = await sendIncoming('E2E virtual message 001')
        const result = runPhp(fileURLToPath(new URL('./seed-virtual-chat.php', import.meta.url)), [
            String(chat.chat_id),
            String(seed.message.id),
            '720'
        ])
        expect(result.status, describePhpFailure(result)).toBe(0)

        const body = page.locator('.chat__body')
        const message = (number) =>
            body.locator('[data-message-id]').filter({
                hasText: 'E2E virtual message ' + String(number).padStart(3, '0')
            })
        const latestButton = page.getByRole('button', { name: 'К последним сообщениям' })
        const openOldQuote = async () => {
            const response = page.waitForResponse(
                (response) => response.url().includes('/chats/messages/context?') && response.ok()
            )
            await message(720).locator('.message-quote--button').click()
            const context = await successful(await response)
            expect(context.messages.length).toBeLessThanOrEqual(60)
            await expect(message(5)).toBeInViewport()
            await expect(message(720)).toHaveCount(0)
            await expect(latestButton).toBeVisible()
            // The context is a single page instead of one large list with a missing middle.
            expect(await body.evaluate((element) => element.scrollHeight)).toBeLessThan(4000)
            return context
        }

        await page.goto('/chat/' + chat.chat_id)
        await expect(message(720)).toBeInViewport()
        await expect(message(719)).toBeInViewport()
        const first = await message(719).boundingBox()
        const second = await message(720).boundingBox()
        await page.mouse.move(first.x + first.width - 12, first.y + first.height / 2)
        await page.mouse.down()
        await page.mouse.move(second.x + second.width - 12, second.y + second.height / 2, {
            steps: 8
        })
        await page.mouse.up()
        const deselect = page.getByRole('button', { name: 'Снять выделение сообщений' })
        await expect(deselect).toBeVisible()
        await openOldQuote()
        await expect(deselect).toBeVisible()
        const incomingText = 'E2E incoming while reading history'
        const poll = page.waitForResponse(
            async (response) => {
                const url = new URL(response.url())
                if (
                    !response.ok() ||
                    response.request().method() !== 'GET' ||
                    ![api + '/chats/messages', api + '/chats/messages/after'].includes(url.pathname)
                )
                    return false
                const payload = await response.json().catch(() => null)
                return JSON.stringify(payload?.data?.messages || []).includes(incomingText)
            },
            { timeout: 25000 }
        )
        const live = await sendIncoming(incomingText)
        await poll
        await expect(message(5)).toBeInViewport()
        await expect(body.locator('[data-message-id="' + live.message.id + '"]')).toHaveCount(0)
        expect(await body.evaluate((element) => element.scrollHeight)).toBeLessThan(4000)

        const latest = page.waitForResponse((response) => {
            const url = new URL(response.url())
            return (
                response.ok() &&
                url.pathname === api + '/chats/messages' &&
                url.searchParams.get('offset') === '0'
            )
        })
        await latestButton.click()
        await latest
        await expect(body.locator('[data-message-id="' + live.message.id + '"]')).toBeInViewport()
        await expect(message(5)).toHaveCount(0)
        await expect(message(719)).toHaveClass(/selected/)
        await expect(message(720)).toHaveClass(/selected/)
        await deselect.click()
        await expect(deselect).toHaveCount(0)

        // Search from the historical window must include its newer pages too.
        await openOldQuote()
        await page.getByRole('button', { name: 'Открыть поиск' }).click()
        await page.locator('#chat-message-search').fill('E2E virtual message 550')
        await page.locator('.chat__search__nav').last().click()
        await expect(message(550)).toBeInViewport()
        await expect(message(550)).toHaveClass(/message__item__content--search-active/)
        await expect.poll(() => body.locator('[data-message-id]').count()).toBeLessThan(65)

        // Reopening the route loads the latest page. Sending from a detached context
        // should return to the current conversation and retain the new outgoing message.
        await page.reload()
        await expect(message(720)).toBeInViewport()
        await openOldQuote()
        await page.locator('[contenteditable="true"]').first().fill('E2E sent from historical view')
        await page.getByRole('button', { name: 'Отправить сообщение', exact: true }).click()
        await expect(
            body.locator('[data-message-id]').filter({ hasText: 'E2E sent from historical view' })
        ).toBeInViewport()
        await expect(message(5)).toHaveCount(0)
    } finally {
        await studentContext.close()
    }
})
