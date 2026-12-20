import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

test('switching from staff to parent clears the prior session and protects staff routes', async ({
    page
}) => {
    test.setTimeout(120000)
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    await page.goto('/lk')
    const logout = page.getByRole('button', { name: 'Выйти из аккаунта' })
    await expect(logout).toBeVisible()
    await logout.click({ timeout: 35000 })
    const confirm = page.locator('.app-confirm-dialog__backdrop')
    if (await confirm.isVisible()) await confirm.locator('.app-confirm-dialog__btn-confirm').click()
    await expect(page).toHaveURL(/\/login$/, { timeout: 20000 })
    expect(await page.evaluate(() => localStorage.getItem('loggedInUser'))).toBeNull()
    expect(await page.evaluate(() => sessionStorage.getItem('kiberone:auth:session'))).toBeNull()
    await login(page, 'parent', process.env.E2E_PARENT_EMAIL, process.env.E2E_PARENT_PASSWORD)
    await page.goto('/parent-home')
    await expect(page.locator('.parent-child-card')).toContainText(process.env.E2E_STUDENT_NAME)
    await page.reload()
    await expect(page.locator('.parent-child-card')).toContainText(process.env.E2E_STUDENT_NAME)
    await page.goto('/administration')
    await expect(page).toHaveURL(/\/parent-home$/)
    expect(await page.evaluate(() => localStorage.getItem('loggedInUser'))).toBeNull()
})
