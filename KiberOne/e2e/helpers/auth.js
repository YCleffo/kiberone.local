// Shared e2e login helpers.
//
// The login screen renders role tabs through the shared AppTabs component,
// which emits buttons with role="tab" and a localized label (no data-* hooks).
// Selectors here mirror that reality; keeping them in one place avoids the
// six stale copies that previously drifted out of sync with the UI.

export const ROLE_LABELS = {
    student: 'Ученик',
    parent: 'Родитель',
    staff: 'Учитель'
}

async function submitLogin(page, role, email, password) {
    await page.goto('/login')
    await page.getByRole('tab', { name: ROLE_LABELS[role], exact: true }).click()
    await page.locator('#login-email').fill(email)
    await page.locator('#login-password').fill(password)
    await page.getByRole('button', { name: 'Войти' }).click()
}

// Logs in and waits until the app navigates away from /login.
export async function login(page, role, email, password) {
    await submitLogin(page, role, email, password)
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20000 })
}

// Logs in without waiting for a redirect — for flows that stay on /login
// (e.g. the TOTP two-factor step) or assert navigation themselves.
export async function loginWithoutRedirectWait(page, role, email, password) {
    await submitLogin(page, role, email, password)
}