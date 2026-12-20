import { test, expect } from '@playwright/test'
import { login } from './helpers/auth.js'

const config = {
    staffEmail: process.env.E2E_STAFF_EMAIL || '',
    staffPassword: process.env.E2E_STAFF_PASSWORD || '',
    studentEmail: process.env.E2E_STUDENT_EMAIL || '',
    studentPassword: process.env.E2E_STUDENT_PASSWORD || '',
    groupName: process.env.E2E_GROUP_NAME || '',
    studentName: process.env.E2E_STUDENT_NAME || '',
    moduleName: process.env.E2E_MODULE_NAME || '',
    nextModuleName: process.env.E2E_NEXT_MODULE_NAME || ''
}

async function dismissSuccessMessage(page) {
    const success = page.locator('.toast-msg')
    if (await success.isVisible().catch(() => false)) {
        await page.locator('.toast-container .toast-dismiss').first().click({ timeout: 1500 }).catch(() => {})
    }
    await expect(success)
        .toBeHidden({ timeout: 5000 })
        .catch(() => {})
}

async function ensureAttendanceTable(page) {
    await expect(page.locator('.attendance__container')).toBeVisible()
    await page.waitForFunction(
        () => {
            const top = document.querySelector('.attendance-top-dropdown__button')
            const table = document.querySelector('.table__grid')
            const floating = document.querySelector('.attendance-floating-select')
            return Boolean(top || table || floating)
        },
        null,
        { timeout: 25000 }
    )

    const topGroupButton = page.locator('.attendance-top-dropdown__button').first()
    const topVisible = await topGroupButton.isVisible().catch(() => false)

    if (topVisible) {
        await topGroupButton.click()
        const groupItems = page.locator('.attendance-top-dropdown__item')
        await expect(groupItems.first()).toBeVisible()
        const targetGroup = config.groupName
            ? groupItems.filter({ hasText: config.groupName }).first()
            : groupItems.first()
        await expect(targetGroup).toBeVisible()
        await targetGroup.click()

        const calendar = page.locator('.attendance-top-dropdown__menu--calendar')
        const calendarOpened = await calendar
            .waitFor({ state: 'visible', timeout: 1500 })
            .then(() => true)
            .catch(() => false)
        if (!calendarOpened) {
            await page.locator('.attendance-top-dropdown__button').nth(1).click()
        }
        await expect(calendar).toBeVisible()

        const todayCell = calendar.locator('.calendar-grid .day.today').first()
        if (await todayCell.count()) {
            await todayCell.click()
        } else {
            await calendar.locator('.calendar-grid .day:not(.prev):not(.next)').first().click()
        }
    } else if (config.groupName) {
        const changeGroupButton = page
            .getByRole('button', { name: /Поменять группу|Скрыть выбор группы/ })
            .first()
        await expect(changeGroupButton).toBeVisible()
        await changeGroupButton.click()
        const option = page
            .locator('.attendance-floating-group-option')
            .filter({ hasText: config.groupName })
            .first()
        await expect(option).toBeVisible()
        await option.click()
    }

    const rows = page.locator('.table__grid .table__grid__row:not(.attendance-table-header)')
    await expect(rows.first()).toBeVisible({ timeout: 25000 })
    return rows
}

test.describe('KiberOne staff/student homework smoke', () => {
    test.describe.configure({ timeout: 180000 });
    test('login -> attendance -> module auto-completion -> homework create -> student submit -> tutor check', async ({
        page,
        browser
    }) => {
        test.skip(
            !config.staffEmail ||
                !config.staffPassword ||
                !config.studentEmail ||
                !config.studentPassword,
            'Set E2E_STAFF_EMAIL, E2E_STAFF_PASSWORD, E2E_STUDENT_EMAIL, E2E_STUDENT_PASSWORD (see e2e/README.md)'
        )

        const unique = Date.now().toString(36)
        const homeworkTitle = `E2E homework ${unique}`
        const studentAnswer = `E2E solution ${unique}`
        const tutorComment = `E2E accepted ${unique}`

        await login(page, 'staff', config.staffEmail, config.staffPassword)

        // 1. Attendance: select group/date, mark a student present, save
        await page.goto('/attendance')
        const studentRows = await ensureAttendanceTable(page)
        const targetRow = config.studentName
            ? studentRows.filter({ hasText: config.studentName }).first()
            : studentRows.first()
        await expect(targetRow).toBeVisible()
        await targetRow.locator('label.btn-radio[for^="attendance-present-"]').click()

        await page.getByRole('button', { name: 'Сохранить посещаемость' }).click()
        const confirmDialog = page.locator('.app-confirm-dialog__backdrop')
        await expect(confirmDialog).toBeVisible()
        await confirmDialog.locator('.app-confirm-dialog__btn-confirm').click()
        const attendanceSuccess = page.locator('.toast-msg')
        await expect(attendanceSuccess).toContainText('Посещаемость сохранена', { timeout: 20000 })
        await dismissSuccessMessage(page)

        // 2. Module auto-completion: active module with lessons_count=1 should be completed
        await page.goto('/module')
        const moduleGroupButton = page.locator('.module-group-dropdown .app-select-trigger').first()
        await expect(moduleGroupButton).toBeVisible({ timeout: 20000 })
        await moduleGroupButton.click()
        const moduleGroupItems = page.locator('.app-select-option')
        await expect(moduleGroupItems.first()).toBeVisible()
        const targetModuleGroup = config.groupName
            ? moduleGroupItems.filter({ hasText: config.groupName }).first()
            : moduleGroupItems.first()
        await expect(targetModuleGroup).toBeVisible()
        await targetModuleGroup.click()

        const completedModuleCard = config.moduleName
            ? page
                  .locator('.module-card.passed-module')
                  .filter({ hasText: config.moduleName })
                  .first()
            : page.locator('.module-card.passed-module').first()
        await expect(completedModuleCard).toBeVisible({ timeout: 20000 })
        if (config.nextModuleName) {
            await expect(
                page
                    .locator('.module-card.active-module')
                    .filter({ hasText: config.nextModuleName })
                    .first()
            ).toBeVisible({ timeout: 20000 })
        }

        // 3. Create homework from attendance screen for the selected lesson
        await page.goto('/attendance')
        await ensureAttendanceTable(page)
        await page.getByRole('button', { name: 'Новое задание' }).click()
        const homeworkModal = page.locator('.modal')
        await expect(homeworkModal).toBeVisible()
        await homeworkModal.locator('#hwTitle').fill(homeworkTitle)
        await homeworkModal.locator('#hwDescription').fill(`E2E description ${unique}`)
        await homeworkModal.locator('button[type="submit"]').click()
        await expect(homeworkModal).toBeHidden({ timeout: 20000 })
        const homeworkCreatedSuccess = page.locator('.toast-msg')
        await expect(homeworkCreatedSuccess).toContainText('Задание успешно создано', {
            timeout: 20000
        })
        await dismissSuccessMessage(page)

        // 4. Student logs in and submits a solution
        const studentContext = await browser.newContext({
            viewport: { width: 1440, height: 900 },
            timezoneId: 'America/Los_Angeles'
        })
        const studentPage = await studentContext.newPage()
        try {
            await login(studentPage, 'student', config.studentEmail, config.studentPassword)
            await studentPage.goto('/homework-student')
            const studentCard = studentPage
                .locator('.grid__item')
                .filter({ hasText: homeworkTitle })
                .first()
            await expect(studentCard).toBeVisible({ timeout: 20000 })
            await studentCard
                .locator('textarea[aria-label="Ответ на домашнее задание"]')
                .fill(studentAnswer)
            await studentCard.getByRole('button', { name: 'Отправить решение' }).click()
            const submitSuccess = studentPage.locator('.toast-msg')
            await expect(submitSuccess).toContainText('Решение отправлено на проверку', {
                timeout: 20000
            })
            await dismissSuccessMessage(studentPage)
            await expect(
                studentCard.locator('textarea[aria-label="Ответ на домашнее задание"]')
            ).toBeHidden({ timeout: 20000 })
            await expect(studentCard).toContainText('На проверке')
        } finally {
            await studentContext.close()
        }

        // 5. Tutor checks the submission
        await page.goto('/homework-tutor')
        const tutorCard = page.locator('.grid__item').filter({ hasText: homeworkTitle }).first()
        await expect(tutorCard).toBeVisible({ timeout: 20000 })
        await tutorCard.getByRole('button', { name: 'Проверить ответы' }).click()
        const submissionsModal = page.locator('.modal')
        await expect(submissionsModal).toBeVisible()
        const submissionItem = submissionsModal
            .locator('.submission__item')
            .filter({ hasText: studentAnswer })
            .first()
        await expect(submissionItem).toBeVisible({ timeout: 20000 })
        await submissionItem
            .locator('textarea[aria-label="Комментарий к домашнему заданию"]')
            .fill(tutorComment)
        await submissionItem.getByRole('button', { name: 'На доработку' }).click()
        await expect(submissionItem).toContainText('На доработку', { timeout: 20000 })
        await dismissSuccessMessage(page)

        const revisionContext = await browser.newContext({ timezoneId: 'America/Los_Angeles' })
        const revisionPage = await revisionContext.newPage()
        const revisedAnswer = studentAnswer + ' revised'
        try {
            await login(revisionPage, 'student', config.studentEmail, config.studentPassword)
            await revisionPage.goto('/homework-student')
            const card = revisionPage.locator('.grid__item').filter({ hasText: homeworkTitle }).first()
            await expect(card).toContainText('На доработку', { timeout: 20000 })
            await card.locator('textarea[aria-label="Ответ на домашнее задание"]').fill(revisedAnswer)
            await card.getByRole('button', { name: 'Отправить решение' }).click()
            await expect(card).toContainText('На проверке', { timeout: 20000 })
        } finally {
            await revisionContext.close()
        }

        await page.goto('/homework-tutor')
        await tutorCard.getByRole('button', { name: 'Проверить ответы' }).click()
        const revisedSubmission = submissionsModal
            .locator('.submission__item')
            .filter({ hasText: revisedAnswer })
            .first()
        await revisedSubmission.locator('textarea[aria-label="Комментарий к домашнему заданию"]').fill(tutorComment)
        await revisedSubmission.getByRole('button', { name: 'Принять' }).click()
        const gradeSuccess = page.locator('.toast-msg')
        await expect(gradeSuccess).toContainText('Оценка сохранена', { timeout: 20000 })
        await dismissSuccessMessage(page)

        const gradedSubmission = submissionsModal
            .locator('.submission__item')
            .filter({ hasText: studentAnswer })
            .first()
        await expect(gradedSubmission).toContainText('Принято', { timeout: 20000 })
        await expect(gradedSubmission).toContainText(tutorComment)
    })
})
