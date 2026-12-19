import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

const routes = {
    staff: ['/home', '/group', '/module', '/students', '/attendance', '/administration', '/administration/activity-log', '/settings'],
    student: ['/student-home', '/cyberon', '/homework-student', '/progress', '/typing', '/settings'],
    parent: ['/parent-home', '/homework-parent', '/progress', '/notifications']
}

for (const [actor, paths] of Object.entries(routes)) {
    test(`${actor} routes render shared layouts at desktop and mobile widths`, async ({ page }) => {
        test.setTimeout(240000)
        const errors = []
        page.on('pageerror', (error) => errors.push(error.message))
        await login(
            page,
            actor,
            process.env[`E2E_${actor.toUpperCase()}_EMAIL`],
            process.env[`E2E_${actor.toUpperCase()}_PASSWORD`]
        )
        for (const route of paths) {
            await page.setViewportSize({ width: 1440, height: 900 })
            await page.goto(route)
            await expect(page).toHaveURL(new RegExp(`${route.replaceAll('/', '\\/')}$`))
            await expect(page.locator('.main:not(.skeleton-main)').first()).toBeVisible()
            if (route === '/parent-home') {
                await expect(page.locator('.parent-child-card')).toContainText(process.env.E2E_STUDENT_NAME)
            }
            for (const width of [1440, 390]) {
                await page.setViewportSize({ width, height: 900 })
                await expect(page.locator('.main:not(.skeleton-main)').first()).toBeVisible()
                await expect.poll(
                    () => page.evaluate(() => document.documentElement.scrollWidth - innerWidth),
                    { message: `${actor} ${route} at ${width}px` }
                ).toBeLessThanOrEqual(2)
            }
        }
        expect(errors).toEqual([])
    })
}
