# E2E (Playwright)

Playwright specs live in `KiberOne/e2e` and run against the real Vite frontend and Yii2 backend.
All specs use dedicated fixtures seeded by `e2e/seed.php` and cleaned up by `e2e/cleanup.php`.

## Specs

| Spec | What it covers |
| --- | --- |
| `e2e/smoke.spec.js` | Staff login -> attendance save -> active module auto-completion (`lessons_count = 1`) and planned next module activation -> homework creation -> student login and submission -> tutor accepting the submission with a comment. |
| `e2e/two-factor.spec.js` | Staff login -> Settings -> "Двухфакторная защита" -> enable 2FA -> read secret -> confirm with generated TOTP -> recovery codes -> logout -> login with `#login-totp-code` -> disable 2FA with password + fresh TOTP -> disabled. Skipped unless `E2E_STAFF_EMAIL` and `E2E_STAFF_PASSWORD` are set. |
| `e2e/onboarding.spec.js` | Student first login with a placeholder email: yes path asks for email (`#onboarding-email-yes` / `#onboarding-email-skip`), sends a confirmation code, reads the newest mail file for the target recipient from the local mail spool, confirms the email, changes the temporary password, lands on `/student-home`, verifies DB state with `check-student.php`, and logs in again with the new email + new password. Skip path clicks `#onboarding-email-skip`, changes the password, lands on `/student-home`, and verifies the placeholder email stayed unchanged with `must_change=0`. Skipped unless `E2E_ONBOARD_*` env vars are set. |
| `e2e/ui-regressions.spec.js` | UI regression coverage with real browser: (A) unsaved attendance changes open exactly one "Несохранённые изменения" confirm dialog (no queue badge); confirm "Выйти" navigates to the clicked target (`/homework-tutor`, `/home`), cancel "Остаться" keeps `/attendance` and dirty state. (B) Attendance bulk toolbar renders below the table with "Были"/"Не были"/"Снять", select-all selects all filtered students, bulk present/absent confirm actions update every row, clear resets selection, table min-width/header cells are not squished and no page errors occur (never saves). (C) Administration page shows heading, compact summary (no `.app-stat-summary-grid`), scrollable `AppDataTable` with visible rows/columns in the initial viewport and no page horizontal overflow. (D) Student homework page loads the seeded homework card with answer textarea and "Отправить решение" button and sane card/textarea/button widths; skips gracefully if no unsubmitted homework card is present. |

All specs are serial (`workers: 1`) because they share fixture accounts and the local database.
Each smoke/onboarding run mutates the fixture (module completion, lesson, homework, emails, passwords), so reseed before every run.

## Prerequisites

- Windows with PowerShell 5.1+ (commands below are PowerShell), PHP 8.3 CLI (`pdo_mysql`, `mysqli`, `openssl`), Node.js, and the local MySQL database from `KiberOneYii2/.env` (default `DB_DSN=mysql:host=127.0.1.31;port=3306;dbname=KiberOne`).
- Playwright Chromium installed once:

```powershell
npm --prefix KiberOne exec playwright install chromium
```

- Frontend URL defaults to `http://localhost:5180` (Vite `strictPort: true`).
- Backend API runs on `http://127.0.0.1:8081` via `e2e/php-router.php` (pretty URL router around `KiberOneYii2/backend/web/index.php`).

## 1. Start servers

Run both from the repository root in separate terminals (or background processes). Stop them after tests.

Backend:

```powershell
php -S 127.0.0.1:8081 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
```

Health check: `Invoke-WebRequest -UseBasicParsing http://127.0.0.1:8081/api/v1/health` returns HTTP 200 JSON with `success: true` and `db: ok`.
`e2e/php-router.php` serves existing static files from `backend/web` and forwards every other request to Yii2 `index.php`.

Frontend (PowerShell):

```powershell
Set-Location C:\OSPanel\home\kiberone.local\KiberOne
$env:VITE_DEV_API_TARGET = 'http://127.0.0.1:8081'
npm run dev
```

Or from the repository root:

```powershell
$env:VITE_DEV_API_TARGET = 'http://127.0.0.1:8081'; npm --prefix KiberOne run dev
```

Verify `http://localhost:5180/` loads and `http://localhost:5180/api/v1/health` returns the backend health JSON through the Vite proxy.
If port `5180` is already occupied by an older Vite process, make sure it was started with `VITE_DEV_API_TARGET=http://127.0.0.1:8081` or stop it before starting the one above.

## 2. Seed fixtures

```powershell
$seedJson = php KiberOne/e2e/seed.php | Out-String
$fixture = $seedJson | ConvertFrom-Json
$seedJson
```

`seed.php` creates isolated records with a random prefix and prints JSON:

- Admin/staff account `e2e_admin_<rand>@example.test` (role `admin`, password `E2ePass123!`, `must_change=0`, 2FA off).
- Student account `e2e_student_<rand>@example.test` (password `E2ePass123!`, `must_change=0`, status `Активный`) with an active group membership and an `admin_group` link for the staff account.
- Two first-login onboarding students in the same group: `e2e_onboard_<rand>@kiberone.local` (placeholder email, password `E2ePass123!`, `must_change=1`, status `Активный`) and `e2e_onboard_skip_<rand>@kiberone.local` (same flags). Also generates a real non-placeholder target email `e2e_onboard_new_<rand>@example.test` for the yes path.
- Group `E2E Группа <rand>` with an active group module whose catalog module has `lessons_count = 1`, a planned next module `E2E Следующий модуль <rand>`, and a scheduled lesson for today's local date.
- Two catalog modules `E2E Модуль <rand>` and `E2E Следующий модуль <rand>`.
- One unsubmitted homework `E2E Домашнее задание <rand>` authored by the fixture staff for the fixture lesson with a `homework_assignments` row for the fixture student (used by `ui-regressions.spec.js`).

The same payload is written to `KiberOne/e2e/.fixtures.json` for `cleanup.php`.

Load env vars into the current PowerShell session:

```powershell
foreach ($p in $fixture.env.PSObject.Properties) {
    Set-Item -Path "Env:$($p.Name)" -Value $p.Value
}
```

Or load from a previous seed file:

```powershell
$fixture = Get-Content -Raw -Encoding UTF8 KiberOne/e2e/.fixtures.json | ConvertFrom-Json
foreach ($p in $fixture.env.PSObject.Properties) { Set-Item -Path "Env:$($p.Name)" -Value $p.Value }
```

## Environment variables

| Variable | Purpose |
| --- | --- |
| `E2E_BASE_URL` | Frontend base URL (default `http://localhost:5180`). |
| `E2E_STAFF_EMAIL`, `E2E_STAFF_PASSWORD` | Staff credentials. Smoke and 2FA specs are skipped without them. |
| `E2E_STUDENT_EMAIL`, `E2E_STUDENT_PASSWORD` | Student credentials for the smoke spec. |
| `E2E_GROUP_NAME` | Seeded group name containing the test student. |
| `E2E_STUDENT_NAME` | Student display name in attendance (e.g. `E2E Ученик <rand>`). |
| `E2E_MODULE_NAME` | Module expected to become completed after attendance save. |
| `E2E_NEXT_MODULE_NAME` | Planned module expected to become active automatically. |
| `E2E_HOMEWORK_TITLE` | Seeded unsubmitted homework title for the fixture student (`ui-regressions.spec.js`). |
| `E2E_ONBOARD_ID`, `E2E_ONBOARD_EMAIL`, `E2E_ONBOARD_PASSWORD` | First-login onboarding student (placeholder email, `must_change=1`) for the yes-email path. Onboarding spec is skipped unless these and `E2E_ONBOARD_NEW_EMAIL` are set. |
| `E2E_ONBOARD_NEW_EMAIL` | Real target email (`e2e_onboard_new_<rand>@example.test`) the onboarding spec confirms for the yes path. |
| `E2E_ONBOARD_NAME` | Display name of the onboarding student. |
| `E2E_ONBOARD_SKIP_ID`, `E2E_ONBOARD_SKIP_EMAIL`, `E2E_ONBOARD_SKIP_PASSWORD` | First-login onboarding student for the skip-email path. Onboarding spec is skipped unless these are set. |
| `E2E_ONBOARD_SKIP_NAME` | Display name of the skip-path onboarding student. |
| `E2E_WORKERS` | Playwright worker count override (default `1`). |
| `E2E_WEB_SERVER_COMMAND` | Optional Playwright `webServer` command (not needed when servers are started manually). Backend must still run separately. |

## 3. Run tests

All specs (Chromium, 1 worker):

```powershell
npm --prefix KiberOne run test:e2e
```

Single spec:

```powershell
Set-Location KiberOne
npx playwright test e2e/smoke.spec.js
npx playwright test e2e/two-factor.spec.js
npx playwright test e2e/onboarding.spec.js
npx playwright test e2e/ui-regressions.spec.js
```

Run `npx playwright test` from the `KiberOne` directory (or use `npm --prefix KiberOne run test:e2e` from the repository root) so `playwright.config.js` with `baseURL` is loaded.

Seed + run + guaranteed cleanup in one PowerShell command (recommended):

```powershell
$seedJson = php KiberOne/e2e/seed.php | Out-String
$fixture = $seedJson | ConvertFrom-Json
foreach ($p in $fixture.env.PSObject.Properties) { Set-Item -Path "Env:$($p.Name)" -Value $p.Value }
try {
    npm --prefix KiberOne run test:e2e
    $exitCode = $LASTEXITCODE
} finally {
    php KiberOne/e2e/cleanup.php
}
exit $exitCode
```

List specs without a browser or running app:

```powershell
npm --prefix KiberOne exec playwright test --list
```

## 4. Cleanup

Always run cleanup after tests, including on failure:

```powershell
php KiberOne/e2e/cleanup.php
```

`cleanup.php` reads `KiberOne/e2e/.fixtures.json` (or `--file=...` / `--staff-email=... --student-email=...`), resets 2FA columns on fixture staff, and deletes fixture records in FK-safe order (typing records, attendance, homework attachments/submissions/assignments/homeworks, lessons, memberships, admin/group links, trainer notes, parent links, group modules, groups, modules, sessions/settings/notifications/tasks, onboarding email/reset challenges, audit/security events for fixture students, users/admins). It also looks up onboarding users by fixture IDs, fixture emails (including the confirmed new target email), and the seeded prefix (`e2e_onboard_*<prefix>`). Mail spool files under `KiberOneYii2/backend/runtime/mail` addressed to any fixture email are removed. It removes the fixtures file on success and prints a JSON summary.

`two-factor.spec.js` also calls `e2e/reset-2fa.php` in its `finally` block so the fixture staff account never keeps 2FA enabled if a test fails. Manual reset for a fixture email:

```powershell
php KiberOne/e2e/reset-2fa.php --email=e2e_admin_<rand>@example.test
```

Cleanup/seed behavior does not touch non-`E2E` production-like local records. Backend mailer uses file transport (`SMTP_USE_FILE_TRANSPORT=true`); verification mail is written under `KiberOneYii2/backend/runtime/mail` (Yii `@runtime/mail`, created on first send) as timestamped `.eml` files. `onboarding.spec.js` snapshots the existing `.eml` files before clicking "Отправить код", waits for a new `.eml` addressed to `E2E_ONBOARD_NEW_EMAIL`, decodes the quoted-printable HTML body, and extracts the 6-digit code rendered by `common/mail/change-email-html.php`.

`check-student.php` is a small read-only helper used by the onboarding spec to verify DB state after the browser flow (email, `email_normalized`, `must_change`, placeholder flag, active group, challenge count):

```powershell
php KiberOne/e2e/check-student.php --id=<student_id>
php KiberOne/e2e/check-student.php --email=e2e_onboard_xxx@example.test
```

Note: `email_change_challenge.resend_after` enforces a 60-second cooldown per actor/new email; reseeding creates fresh students so repeated onboarding runs are not blocked.

## CI note

The CI workflow runs frontend unit/build checks and backend tests, not this E2E suite, because it requires a live database, seeded fixtures, and both servers.
