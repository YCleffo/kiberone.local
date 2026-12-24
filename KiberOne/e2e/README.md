# E2E (Playwright)

Playwright specs live in `KiberOne/e2e` and run against the real Vite frontend and Yii2 backend.
All specs use dedicated fixtures seeded by `e2e/seed.php` and cleaned up by `e2e/cleanup.php`.

## Specs

| Spec | What it covers |
| --- | --- |
| `e2e/smoke.spec.js` | Staff login -> attendance save -> active module auto-completion (`lessons_count = 1`) and planned next module activation -> homework creation -> student login and submission -> tutor accepting the submission with a comment. |
| `e2e/two-factor.spec.js` | Staff login -> Settings -> "Двухфакторная защита" -> enable 2FA -> read secret -> confirm with generated TOTP -> recovery codes -> logout -> login with `#login-totp-code` -> disable 2FA with password + fresh TOTP -> disabled. Skipped unless `E2E_STAFF_EMAIL` and `E2E_STAFF_PASSWORD` are set. |
| `e2e/onboarding.spec.js` | Student first login with a placeholder email: yes path asks for email (`#onboarding-email-yes` / `#onboarding-email-skip`), sends a confirmation code, reads the newest mail file for the target recipient from the local mail spool, confirms the email, changes the temporary password, lands on `/student-home`, verifies DB state with `check-student.php`, and logs in again with the new email + new password. Skip path clicks `#onboarding-email-skip`, changes the password, lands on `/student-home`, and verifies the placeholder email stayed unchanged with `must_change=0`. Skipped unless `E2E_ONBOARD_*` env vars are set. |
| `e2e/ui-regressions.spec.js` | UI regression coverage with real browser: (A) unsaved attendance changes open exactly one "Несохранённые изменения" confirm dialog (no queue badge); confirm "Выйти" navigates to the clicked target (right-menu "Домашние задания", top-nav `/home`), cancel "Остаться" keeps `/attendance` and dirty state. (B) Attendance selection checkboxes mark all filtered students, floating "Отметить выбранных: Были"/"Не были" confirm actions update every row, "Снять выделение" resets selection, table min-width/header cells are not squished and no page errors occur (never saves). (C) Administration page shows compact admin header ("Раздел администрирования"), summary without `.app-stat-summary-grid`, scrollable `AppDataTable` with visible rows/columns in the initial viewport and no page horizontal overflow. (D) Student homework page loads the seeded homework card with answer textarea and "Отправить решение" button and sane card/textarea/button widths; skips gracefully if no unsubmitted homework card is present. |
| `e2e/staff-table-calendar.spec.js` | Staff UI regressions: (A) students data table checkbox is centered and all cells keep row borders/equal heights aligned; (B) calendar shows the reset button/state when navigating to another month, resets back to the initial month, and `/staff/tasks/birthdays` returns HTTP 200. Skipped unless `E2E_STAFF_EMAIL` and `E2E_STAFF_PASSWORD` are set. |
| `e2e/crud-scenarios.spec.js` | UI CRUD scenarios through real backend: staff create/edit/delete in Administration, parent create/approve/edit/delete in Parents, student create/edit/delete in Students, homework create/edit/delete for a lesson. New records are marked `E2E`/`e2e_*@example.test` so cleanup removes leftovers even on failure. Skipped unless `E2E_STAFF_EMAIL` and `E2E_STAFF_PASSWORD` are set. |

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

To exercise the shared-hosting production build locally, build with
`VITE_SHARED_HOSTING=true` and start `npm run preview -- --port 5180`
with the same `VITE_DEV_API_TARGET`. Preview forwards both `/backend/api`
and `/api` to the local backend.
If port `5180` is already occupied by an older Vite process, make sure it was started with `VITE_DEV_API_TARGET=http://127.0.0.1:8081` or stop it before starting the one above.

## 2. Seed fixtures

Playwright now seeds automatically in global setup. Use the manual commands below only when debugging a fixture; set `E2E_SKIP_GLOBAL_SETUP=1` for a run that uses the manually seeded credentials. Global teardown still cleans the fixture.

```powershell
$seedJson = php KiberOne/e2e/seed.php | Out-String
$fixture = $seedJson | ConvertFrom-Json
$seedJson
```

`seed.php` creates isolated records with a random prefix and prints JSON:

- Admin/staff account `e2e_admin_<rand>@example.test` (role `admin`, пароль случайный на прогон и лежит в fixture env `E2E_STAFF_PASSWORD`, `must_change=0`, 2FA off).
- Student account `e2e_student_<rand>@example.test` (пароль из `E2E_STUDENT_PASSWORD`, `must_change=0`, status `Активный`) with an active group membership and an `admin_group` link for the staff account.
- Two first-login onboarding students in the same group: `e2e_onboard_<rand>@kiberone.local` (placeholder email, пароль из `E2E_ONBOARD_PASSWORD`, `must_change=1`, status `Активный`) and `e2e_onboard_skip_<rand>@kiberone.local` (same flags). Also generates a real non-placeholder target email `e2e_onboard_new_<rand>@example.test` for the yes path.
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
| `E2E_PARENT_EMAIL`, `E2E_PARENT_PASSWORD` | Active parent linked to the fixture student for role-layout and load tests. |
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
npx playwright test e2e/staff-table-calendar.spec.js
npx playwright test e2e/crud-scenarios.spec.js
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

For CI or a disposable local schema, point both the API and PHP scripts at the
same migrated database whose name contains a separate `test` segment, and set
`E2E_ISOLATED_DB=1`. The seed and cleanup scripts verify every application
table is empty, including expired and unexpired rate-limit buckets after
teardown. Only the migration history is retained. A surviving row fails the
run with its table name and count. The fixture manifest also records the
database identity to prevent cleaning a different schema accidentally.

`role-layout.spec.js` covers the staff, student and linked parent routes at
desktop and mobile widths. `themes.spec.js` changes the three built-in themes through Settings and verifies persistence. `load.spec.js` sends authenticated API reads in
waves of 5, 15 and 30 concurrent requests, validates responses and role
restrictions, and reports throughput and p95 latency. Both use the same
fixture lifecycle as the other E2E specs.

Playwright automatically runs `e2e/global-teardown.js` after every run (including failed runs), which invokes `cleanup.php` and removes the fixture file. `seed.php` also runs the cleanup sweep before inserting a new fixture, so stale data from crashed/previous runs cannot survive. Manual cleanup is still available:

```powershell
php KiberOne/e2e/cleanup.php
php KiberOne/e2e/cleanup.php --prefix=<rand>
```

`cleanup.php` reads `KiberOne/e2e/.fixtures.json` (or `--file=...` / `--prefix=...` / `--staff-email=... --student-email=...`), and also always sweeps the database by explicit E2E markers (`e2e%` emails, `@example.test`, names/groups/modules/homeworks/trainers `E2E ...`). It deletes all linked test data in FK-safe order inside a transaction: typing records, student typing results, attendance, homework attachments (including uploader-based rows)/submissions/assignments/homeworks, E2E-owned media assets, chats/messages, lessons, group modules, memberships, admin/group links, trainer notes, parent links/invites, parents, sessions/settings/notifications/tasks, onboarding email/reset challenges, audit/security events for fixture actors, session IDs, and identifier hashes, plus tasks. Chat/message/status deletions use typed columns (`participant_type`, `created_by_type`/`created_by_id`, `reader_type`) and avoid cross-actor-type ID collisions; legacy chat IDs are matched only in their typed/offset space. Orphan rows are swept for actor-owned tables (`account_settings`, `api_session`, `auth_email_challenge`, `email_change_challenge`, `password_reset_token`, `admin_notifications`, `audit_event`, `security_event`, `parent_invites`, `parent_student`, `chat_participant`, `message_status`, `trainer_notes`, `admin_group`) when their actor no longer exists in `admins`/`users`/`parents`. `admin_notifications` covers both `recipient_type='admin'` and `'staff'` for fixture staff, and global/system null-recipient rows whose payload references fixture IDs, emails, or prefixes. Trainers are deleted only when matched by fixture IDs or E2E markers and not still referenced by non-fixture typing records. Physical files for E2E-owned `media_asset` rows are removed only from the known `private-media/` / `uploads/chat/` roots via safe path containment (unknown/unsafe keys are reported as skipped). It also looks up onboarding users by fixture IDs, fixture emails (including the confirmed new target email), and the seeded prefix. Mail spool files under `KiberOneYii2/backend/runtime/mail` are removed when addressed to any fixture email or matching the E2E address pattern (including when `.fixtures.json` is missing). Because `rate_limit_bucket` has no actor/IP marker columns, shared-database cleanup deletes expired buckets. Isolated test-database cleanup deletes all buckets and verifies every application table is empty. `.fixtures.json` is removed only after cleanup succeeds and the file parsed as valid JSON; a malformed fixture file is kept so fixture IDs are not lost. Cleanup prints a JSON summary (use `--quiet` to suppress it).

`two-factor.spec.js` also calls `e2e/reset-2fa.php` in its `finally` block so the fixture staff account never keeps 2FA enabled if a test fails. Manual reset for a fixture email:

```powershell
php KiberOne/e2e/reset-2fa.php --email=e2e_admin_<rand>@example.test
```

Run cleanup on a dedicated test database. The shared-database sweep also removes orphaned actor-owned records, so use the isolated database mode whenever possible. Backend mailer uses file transport (`SMTP_USE_FILE_TRANSPORT=true`); verification mail is written under `KiberOneYii2/backend/runtime/mail` (Yii `@runtime/mail`, created on first send) as timestamped `.eml` files. `onboarding.spec.js` snapshots the existing `.eml` files before clicking "Отправить код", waits for a new `.eml` addressed to `E2E_ONBOARD_NEW_EMAIL`, decodes the quoted-printable HTML body, and extracts the 6-digit code rendered by `common/mail/change-email-html.php`.

`check-student.php` is a small read-only helper used by the onboarding spec to verify DB state after the browser flow (email, `email_normalized`, `must_change`, placeholder flag, active group, challenge count):

```powershell
php KiberOne/e2e/check-student.php --id=<student_id>
php KiberOne/e2e/check-student.php --email=e2e_onboard_xxx@example.test
```

Note: `email_change_challenge.resend_after` enforces a 60-second cooldown per actor/new email; reseeding creates fresh students so repeated onboarding runs are not blocked.

## CI note

The CI workflow runs frontend unit/build checks and backend tests, not this E2E suite, because it requires a live database, seeded fixtures, and both servers.
