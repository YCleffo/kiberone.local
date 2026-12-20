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

test('virtual chat preserves history position and navigates to unmounted search results', async ({ page, browser }) => {
    test.skip(process.env.E2E_ISOLATED_DB !== '1', 'Requires isolated history fixtures')
    test.setTimeout(120000)
    const studentContext = await browser.newContext({ baseURL: process.env.E2E_BASE_URL || 'http://localhost:5180' })
    try {
        const studentPage = await studentContext.newPage()
        await login(studentPage, 'student', process.env.E2E_STUDENT_EMAIL, process.env.E2E_STUDENT_PASSWORD)
        const student = await successful(await studentPage.request.get(api + '/auth/me'))
        await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
        const chat = await successful(await page.request.post(api + '/chats', {
            data: { is_group: 1, title: 'E2E virtual chat', user_ids: [student.account.id] }
        }))
        const seed = await successful(await studentPage.request.post(api + '/chats/messages', {
            data: { chat_id: chat.chat_id, encrypted_text: 'E2E virtual message 001' }
        }))
        const result = runPhp(fileURLToPath(new URL('./seed-virtual-chat.php', import.meta.url)), [
            String(chat.chat_id), String(seed.message.id)
        ])
        expect(result.status, describePhpFailure(result)).toBe(0)

        await page.goto('/chat/' + chat.chat_id)
        const body = page.locator('.chat__body')
        const message = (number) => body.locator('[data-message-id]').filter({
            hasText: 'E2E virtual message ' + String(number).padStart(3, '0')
        })
        await expect(message(180)).toBeInViewport()
        await expect(message(81)).toHaveCount(0)
        expect(await body.locator('[data-message-id]').count()).toBeLessThan(65)

        // At the oldest loaded page, an actual scroll triggers the history request.
        let releaseOlder
        const delayOlder = new Promise((resolve) => { releaseOlder = resolve })
        await page.route('**/chats/messages/before?*', async (route) => {
            await delayOlder
            await route.continue()
        })
        const older = page.waitForResponse((response) =>
            response.url().includes('before_id=') && response.ok()
        )
        await body.evaluate((element) => { element.scrollTop = 0 })
        await expect(message(81)).toBeInViewport()
        const previousTop = (await message(81).boundingBox()).y
        releaseOlder()
        await older
        await expect.poll(() => body.evaluate((element) => element.scrollTop)).toBeGreaterThan(500)
        await expect(message(81)).toBeInViewport()
        await expect.poll(async () => Math.abs((await message(81).boundingBox()).y - previousTop)).toBeLessThan(35)
        expect(await body.locator('[data-message-id]').count()).toBeLessThan(65)

        // Searching a cached message that was never mounted must render it on demand.
        let contextRequests = 0
        page.on('request', (request) => {
            if (request.url().includes('message_id=') && request.url().includes('context')) contextRequests++
        })
        await page.getByRole('button', { name: 'Открыть поиск' }).click()
        await page.locator('#chat-message-search').fill('E2E virtual message 005')
        await page.locator('.chat__search__nav').last().click()
        await expect(message(5)).toBeInViewport()
        await expect(message(5)).toHaveClass(/message__item__content--search-active/)
        expect(contextRequests).toBe(0)
        expect(await body.locator('[data-message-id]').count()).toBeLessThan(65)

        // Selection is stored with the message and survives unmounting its DOM row.
        await expect(message(6)).toBeInViewport()
        const first = await message(5).boundingBox()
        const second = await message(6).boundingBox()
        await page.mouse.move(first.x + first.width - 12, first.y + first.height / 2)
        await page.mouse.down()
        await page.mouse.move(second.x + second.width - 12, second.y + second.height / 2, { steps: 8 })
        await page.mouse.up()
        await expect(message(5)).toHaveClass(/selected/)
        await expect(message(6)).toHaveClass(/selected/)
        const deselect = page.getByRole('button', { name: 'Снять выделение сообщений' })
        await expect(deselect).toBeVisible()

        await page.locator('.message__to__bottom').click()
        await expect(message(180)).toBeInViewport()
        await expect(message(5)).toHaveCount(0)
        await expect(deselect).toBeVisible()
        await body.evaluate((element) => { element.scrollTop = 0 })
        await expect(message(5)).toBeInViewport()
        await expect(message(5)).toHaveClass(/selected/)
        await expect(message(6)).toHaveClass(/selected/)
        await deselect.click()
        await page.locator('.message__to__bottom').click()
        await expect(message(180)).toBeInViewport()
        await page.setViewportSize({ width: 390, height: 844 })
        await expect(message(180)).toBeInViewport()
        expect(await body.locator('[data-message-id]').count()).toBeLessThan(65)
    } finally {
        await studentContext.close()
    }
})
