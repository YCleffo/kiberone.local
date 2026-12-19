import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

test('all built-in themes persist and keep shared navigation controls visible', async ({ page }) => {
    test.setTimeout(120000)
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    const root = page.locator('html')
    for (const [label, theme] of [['Темная', 'dark'], ['Красная', 'darkPurple'], ['Светлая', 'light']]) {
        await page.goto('/settings?tab=basic&sub=theme')
        await page.locator('.overlay-item').getByText(label, { exact: true }).click()
        await expect(root).toHaveAttribute('data-theme', theme)
        const colors = await root.evaluate((element) => {
            const style = getComputedStyle(element)
            return ['--surface-primary', '--text-primary', '--interactive-color']
                .map((token) => style.getPropertyValue(token).trim())
        })
        expect(colors.every(Boolean)).toBe(true)
        await page.goto('/students')
        await expect(root).toHaveAttribute('data-theme', theme)
        await expect(page.getByRole('button', { name: 'Поиск', exact: true })).toBeVisible()
        await expect(page.locator('.main:not(.skeleton-main)').first()).toBeVisible()
        await page.setViewportSize({ width: 390, height: 844 })
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(2)
        await page.setViewportSize({ width: 1440, height: 900 })
    }
})
