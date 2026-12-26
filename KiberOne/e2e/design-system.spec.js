import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

async function themeColor(page, token) {
    return page.evaluate((name) => {
        const probe = document.createElement('span')
        probe.style.color = `var(${name})`
        document.body.append(probe)
        const color = getComputedStyle(probe).color
        probe.remove()
        return color
    }, token)
}

test('form controls and teleported selections use the same theme tokens', async ({ page }) => {
    test.setTimeout(180000)
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    for (const [label, theme] of [
        ['Темная', 'dark'],
        ['Красная', 'darkPurple'],
        ['Светлая', 'light']
    ]) {
        await page.setViewportSize({ width: 1440, height: 900 })
        await page.goto('/settings?tab=basic&sub=theme')
        await page.locator('.overlay-item').getByText(label, { exact: true }).click()
        await expect(page.locator('html')).toHaveAttribute('data-theme', theme)

        const control = await themeColor(page, '--surface-control')
        const interactive = await themeColor(page, '--interactive-color')
        await page.goto('/settings?tab=basic')
        const cursorSwitch = page.getByRole('switch', { name: 'Курсор KiberOne' })
        await expect(cursorSwitch).toBeVisible()
        const initiallyChecked = (await cursorSwitch.getAttribute('aria-checked')) === 'true'
        await expect(cursorSwitch).toHaveCSS(
            'background-color',
            initiallyChecked ? interactive : control
        )
        await cursorSwitch.click()
        await expect(cursorSwitch).toHaveAttribute('aria-checked', String(!initiallyChecked))
        await expect(cursorSwitch).toHaveCSS(
            'background-color',
            initiallyChecked ? control : interactive
        )
        await cursorSwitch.click()
        await expect(cursorSwitch).toHaveAttribute('aria-checked', String(initiallyChecked))

        await page.goto('/students')
        await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
        await page.getByRole('button', { name: 'Действия', exact: true }).click()
        await page.getByRole('menuitem', { name: 'Добавить ученика' }).click()
        const modal = page.locator('.modal')
        await expect(modal).toBeVisible()

        const surface = await themeColor(page, '--surface-primary')
        const text = await themeColor(page, '--text-primary')
        const height = await page
            .locator('html')
            .evaluate((element) =>
                getComputedStyle(element).getPropertyValue('--control-height-standard').trim()
            )
        const input = modal.locator('.app-input-field').first()
        const select = modal.locator('#student-group')
        const radio = modal.locator('.btn-radio:not(.selected)').first()
        await expect(input).toHaveCSS('height', height)
        await expect(select).toHaveCSS('height', height)
        await expect(radio).toHaveCSS('min-height', height)
        for (const field of [input, select, radio]) {
            await expect(field).toHaveCSS('background-color', control)
        }
        await expect(modal.locator('#first_name')).toHaveCSS('color', text)

        await select.click()
        const panel = page.locator('body > .app-select-dropdown')
        await expect(panel).toBeVisible()
        await expect(panel).toHaveCSS('background-color', surface)
        await expect(panel.locator('.app-select-option:not(.is-selected)').first()).toHaveCSS(
            'color',
            text
        )
        await page.keyboard.press('Escape')
        await expect(panel).toBeHidden()
        await expect(modal).toBeVisible()

        await page.setViewportSize({ width: 390, height: 844 })
        for (const field of [input, select, radio]) {
            await expect(field).toBeVisible()
            await expect(field).toHaveCSS('background-color', control)
        }
        await expect(input).toHaveCSS('height', height)
        await expect(select).toHaveCSS('height', height)
        await expect(radio).toHaveCSS('min-height', height)
        await expect
            .poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth))
            .toBeLessThanOrEqual(2)
    }
})
