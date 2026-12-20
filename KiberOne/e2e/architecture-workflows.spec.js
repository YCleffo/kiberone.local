import { readFile } from 'node:fs/promises'
import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

test('bulk export and student profile tabs work after separating their view controllers', async ({ page }) => {
    test.setTimeout(120000)
    const errors = []
    page.on('pageerror', (error) => errors.push(error.message))
    await login(page, 'staff', process.env.E2E_STAFF_EMAIL, process.env.E2E_STAFF_PASSWORD)
    await page.goto('/administration/bulk')
    await expect(page.locator('#bulk-export-title')).toBeVisible()
    const downloadPromise = page.waitForEvent('download')
    await page.getByRole('button', { name: 'Экспорт групп (CSV)', exact: true }).click()
    const download = await downloadPromise
    expect(download.suggestedFilename()).toMatch(/\.csv$/i)
    expect(await readFile(await download.path(), 'utf8')).toContain(process.env.E2E_GROUP_NAME)
    await expect(page.getByRole('status')).toContainText('скачан')

    await page.getByRole('tab', { name: 'Сброс паролей' }).click()
    await page.getByRole('button', { name: 'Выбрать учеников', exact: true }).click()
    const student = page.locator('.bulk-student-row').filter({ hasText: process.env.E2E_STUDENT_NAME })
    await expect(student).toBeVisible()
    await student.locator('.checkbox-wrapper').click()
    await expect(student.getByRole('checkbox')).toBeChecked()
    await expect(page.locator('.bulk-students-box')).toContainText('Выбрано: 1')
    await student.locator('.checkbox-wrapper').click()
    await expect(student.getByRole('checkbox')).not.toBeChecked()
    await expect(page.locator('.bulk-students-box')).toContainText('Выбрано: 0')

    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/students')
    const row = page.locator('.students__view .mobile__group__dropdown')
        .filter({ hasText: process.env.E2E_STUDENT_NAME }).first()
    await row.locator('.dropdown__button').click()
    await row.getByRole('button', { name: 'Информация' }).click()
    const profile = page.locator('.student-profile-container')
    await expect(profile).toBeVisible()
    await profile.getByRole('tab', { name: 'График динамики' }).click()
    await expect(profile.locator('.charts-tab')).toBeVisible()
    await profile.getByRole('tab', { name: 'Рекорды' }).click()
    await expect(profile.locator('.records-tab')).toBeVisible()
    await profile.getByRole('tab', { name: 'История посещений' }).click()
    await expect(profile.locator('.view-history-table')).toBeVisible()
    expect(errors).toEqual([])
})
