# KiberOne

Платформа школы программирования: Vue 3 SPA (`KiberOne/`), Yii2 API и админка (`KiberOneYii2/`), скрипты сборки (`scripts/`). На хостинге Node.js не нужен: Vue открывается с `/`, админка и API — через `/backend`.

## Как сейчас работает бэкенд (локально)

Бэкенд — отдельное Yii2-приложение с точкой входа `KiberOneYii2/backend/web/index.php`. В OSPanel сайт для `kiberone.local` не зарегистрирован (нет `.osp\project.ini`, hosts и vhost), поэтому `http://kiberone.local`, `http://api.kiberone.local` и `http://admin.kiberone.local` не работают, а бэкенд сам не стартует. `npm run dev` поднимает только Vite-фронтенд и проксирует `/api` и `/uploads` на `VITE_DEV_API_TARGET` (по умолчанию `http://api.kiberone.local` — без hosts это даёт ошибку `getaddrinfo ENOTFOUND api.kiberone.local`). Поэтому локально нужно запускать **два процесса в двух терминалах**.

### Первый запуск (один раз)

Нужны PHP 8.3, Composer, MySQL 8 / MariaDB, Node.js 20+.

```powershell
cd C:\OSPanel\home\kiberone.local\KiberOneYii2
composer install
Copy-Item .env.example .env    # заполнить DB_*, ключи, KIBERONE_*, KIBERONE_ADMIN_BASE_URL=http://localhost:8080
php yii migrate --interactive=0
php yii project/schema-check

cd C:\OSPanel\home\kiberone.local\KiberOne
npm install
```

### Терминал 1 — бэкенд (оставить открытым)

```powershell
cd C:\OSPanel\home\kiberone.local
php -S 127.0.0.1:8080 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
```

- Админка: `http://127.0.0.1:8080/pages/login`
- Обзор: `http://127.0.0.1:8080/pages/index`
- Миграции (только администратор): `http://127.0.0.1:8080/migrations`
- База данных (универсальный CRUD всех таблиц + структура + экспорт CSV): `http://127.0.0.1:8080/database`
- API: `http://127.0.0.1:8080/api/v1/...`
- Health-check: `http://127.0.0.1:8080/api/v1/health` (должен вернуть JSON `{"success":true,...}`)

В локальном `KiberOneYii2/.env`: `KIBERONE_ADMIN_BASE_URL=http://localhost:8080`, `KIBERONE_API_HOST=api.kiberone.local`. На встроенном сервере хост `127.0.0.1:8080` не равен `apiHost`, поэтому доступны и админка, и API. Если настроить OSPanel-сайт с доменом `api.kiberone.local` и web-root `KiberOneYii2/backend/web`, то этот домен будет отдавать только `/api/v1/*`, а админка — на `KIBERONE_ADMIN_BASE_URL`.

### Терминал 2 — фронтенд

```powershell
cd C:\OSPanel\home\kiberone.local
$env:VITE_DEV_API_TARGET='http://127.0.0.1:8080'
npm run dev
```

Открыть `http://localhost:5180`. Если Vite уже был запущен без `VITE_DEV_API_TARGET`, перезапусти его (`Ctrl+C` → снова команды выше), иначе он продолжит ходить на несуществующий `api.kiberone.local`.

Ссылка «Админ панель» в Vue: `VITE_BACKEND_ADMIN_URL` (если задан), в dev — `VITE_DEV_API_TARGET` (по умолчанию `http://127.0.0.1:8080/`), на хостинге — `/backend/` (`https://journal-kiber-one.ru/backend`). Вход в админку разрешён только администраторам и суперадминам.

## Миграции и обновление БД

- Веб: админка → «Миграции» (`/migrations`). «Применить миграции» запускает только неприменённые файлы из `KiberOneYii2/console/migrations` строго по порядку; «Откатить последнюю» откатывает последнюю миграцию. Там же журнал, статус и проверка схемы.
- CLI:

```powershell
cd KiberOneYii2
php yii migrate/new all             # показать новые миграции
php yii maintenance/backup          # резервная копия перед изменениями
php yii migrate --interactive=0     # применить миграции
php yii project/schema-check        # проверить схему
```

- Безопасность: существующие данные не перезаписываются; пустые устаревшие таблицы удаляются, непустые сохраняются как `*_backup_*`; неизвестные таблицы не затрагиваются. Ошибка не записывается в историю, следующие миграции не запускаются, одновременный запуск заблокирован. Подробнее — `KiberOneYii2/console/migrations/README.md`.

## Обновление на хостинге

Сборка — локально (Node 20+, PHP 8.3, Composer, tar, настроенный `KiberOneYii2/.env`):

```powershell
node scripts/update-shared-hosting.mjs
# только код, без экспорта БД:
$env:SKIP_DATABASE_EXPORT='1'; node scripts/update-shared-hosting.mjs
```

Результат: `_bundles\kiberone-update-*\KiberOne-shared-hosting-update.tar.gz` и `database-update.sql`.

Порядок действий на сервере:

1. Сделай бэкап: `cd KiberOneYii2 && php yii maintenance/backup` и бэкап файлов/БД в панели хостинга.
2. Распакуй архив обновления поверх корня сайта (выше `public_html`). `.env`, `config/*-local.php`, `runtime/`, `uploads/`, `private-media/`, `backups/` не перезаписываются.
3. При необходимости импортируй `database-update.sql` в phpMyAdmin — файл только добавляет недостающие таблицы/колонки/индексы/строки, без `DROP/DELETE/UPDATE`.
4. Примени миграции: в админке `/backend/pages/login` → «Миграции» → «Применить миграции» **или** на сервере `cd KiberOneYii2 && php yii migrate --interactive=0`.
5. Проверь: `php yii project/schema-check` → `OK`; `curl -I https://<домен>/backend/api/v1/health`; открой админку и `/backend/pages/index`.
6. Проверь основные страницы Vue-фронтенда.

## Первичная установка на хостинг

```powershell
node scripts/build-shared-hosting.mjs
```

1. Распакуй `_bundles\kiberone-shared-*\KiberOne-shared-hosting.tar.gz` выше `public_html`.
2. Скопируй `KiberOneYii2/.env.example` в `.env`, заполни БД, SMTP, ключи и домен.
3. Импортируй `database.sql` в новую пустую БД через phpMyAdmin.
4. Дай запись на `public_html/backend/{assets,uploads}` и `KiberOneYii2/{backend,console}/runtime`.
5. Выполни в `KiberOneYii2`: `php yii migrate --interactive=0` и `php yii project/schema-check`.
6. Проверь `https://<домен>/backend/api/v1/health`. Подробнее — `scripts/shared-hosting/DEPLOY.md`.

## Важные команды

```powershell
# Фронтенд
npm --prefix KiberOne run lint
npm --prefix KiberOne run test
npm --prefix KiberOne run check
npm --prefix KiberOne run build
npm --prefix KiberOne run build:check-env

# Бэкенд
cd KiberOneYii2
vendor\bin\phpunit.bat              # Linux/macOS: vendor/bin/phpunit
php yii project/schema-check

# Обслуживание (cron: scripts/shared-hosting/cron.example)
php yii maintenance/cleanup
php yii maintenance/optimize
php yii maintenance/health-check
php yii notifications/homework-deadlines --hours=24
```

## Переменные окружения

- `KiberOne/.env.example` — публичные `VITE_*` (секреты хранить нельзя). `VITE_SHARED_HOSTING=true` — API через `/backend` на том же домене.
- `KiberOneYii2/.env.example` — локальный backend (`DB_*`, `KIBERONE_*`, ключи, SMTP).
- `scripts/shared-hosting/backend.env.example` — production-шаблон для хостинга.

Документация: `KiberOne/README.md`, `KiberOneYii2/README.md`, `KiberOneYii2/console/migrations/README.md`, `scripts/shared-hosting/DEPLOY.md`, `KiberOne/e2e/README.md`.
