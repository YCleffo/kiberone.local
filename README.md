# KiberOne

Платформа управления школой программирования: Vue 3 SPA и Yii2 REST API/админка для размещения на обычном shared-хостинге.

## Структура

- `KiberOne/` — Vue 3 + Vite + Pinia SPA.
- `KiberOneYii2/` — Yii2 API, админка и консольные команды.
- `scripts/` — сборка shared-hosting пакета и шаблоны деплоя.

Node.js Socket.IO, Windows Agent, KiberOneStorage, LiveKit-звонки, «Диск» и управление устройствами удалены. Чат работает через HTTP polling.

## Переменные окружения

- `KiberOne/.env.example` — публичные переменные фронтенда (`VITE_SHARED_HOSTING`, `VITE_API_BASE_URL`). Секреты в `VITE_*` класть нельзя.
- `KiberOneYii2/.env.example` — локальная конфигурация backend.
- `scripts/shared-hosting/backend.env.example` — production-конфигурация для хостинга.

## Локальная разработка

```sh
cd KiberOneYii2
composer install
cp .env.example .env
php yii migrate --interactive=0
cd ../KiberOne
npm install
npm run dev
```

Vue dev-сервер проксирует `/api` и `/uploads` на `VITE_DEV_API_TARGET` (по умолчанию `http://api.kiberone.local`).

## Проверки и сборка

```sh
npm --prefix KiberOne run lint
npm --prefix KiberOne run test
npm --prefix KiberOne run check
npm --prefix KiberOne run build
npm --prefix KiberOne run build:check-env
node scripts/build-shared-hosting.mjs
```

## Сборка для shared-хостинга (`build-shared-hosting.mjs`)

Скрипт собирает готовый пакет для обычного хостинга с Apache/PHP/MySQL — Node.js на сервере не нужен.

Что нужно на машине сборки:

- Node.js 20+ и установленные зависимости фронтенда (`cd KiberOne && npm install`);
- PHP 8.3 в `PATH` с `pdo_mysql`, Composer и `tar`;
- рабочая локальная БД и настроенный `KiberOneYii2/.env` (используется для экспорта `database.sql`).

Запуск из корня репозитория:

```sh
node scripts/build-shared-hosting.mjs
```

Что делает скрипт:

1. Проверяет production-переменные фронтенда (`KiberOne/scripts/validate-production-env.mjs`), игнорируя локальные `VITE_*`.
2. Собирает Vue-приложение в `public_html` (без sourcemap).
3. Копирует PHP-код `backend`, `common`, `console` и production-конфиги из `scripts/shared-hosting/config`, включая `yii`, `.htaccess`, `.env.example`, скрипты бэкапа и `DEPLOY.md`.
4. Устанавливает PHP-зависимости без dev (`composer install --no-dev --optimize-autoloader`).
5. Экспортирует БД в `database.sql`.
6. Упаковывает всё в `_bundles/kiberone-shared-*/KiberOne-shared-hosting.tar.gz` (архив содержит `KiberOneYii2/`, `public_html/`, `DEPLOY.md`); рядом лежит `database.sql`.

Полезно знать:

- `SKIP_DATABASE_EXPORT=1 node scripts/build-shared-hosting.mjs` — пропустить экспорт БД (например, если нужен только архив кода).
- Если в окружении заданы `VITE_*`, скрипт их очищает и собирает фронтенд с production-настройками.
- Готовый архив распаковывается **выше** `public_html`; затем скопируйте `KiberOneYii2/.env.example` в `.env`, заполните доступы к БД/SMTP/ключи, импортируйте `database.sql` и выполните на сервере `php yii migrate --interactive=0` и `php yii project/schema-check`.

Подробности деплоя — в `scripts/shared-hosting/DEPLOY.md`.
