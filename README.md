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
node scripts/update-shared-hosting.mjs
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
node scripts/update-shared-hosting.mjs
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

## Обновление shared-хостинга (`update-shared-hosting.mjs`)

Скрипт собирает архив обновления для уже развёрнутого сайта:

```sh
node scripts/update-shared-hosting.mjs
```

1. Собирает обновлённый Vue-фронтенд и копирует изменённый PHP-код `backend`, `common`, `console`, публичные ассеты, миграции, `yii`, `.htaccess`, `.env.example` и скрипты бэкапа.
2. Не включает в архив `.env`, `config/main-local.php`, `config/params-local.php`, `runtime/`, `uploads/`, `private-media/`, `backups/` — существующие ключи, локальные конфиги и пользовательские данные на сервере не затираются.
3. Устанавливает production-зависимости (`composer install --no-dev --optimize-autoloader`).
4. Экспортирует `database-update.sql` (если не задан `SKIP_DATABASE_EXPORT=1`) и кладёт его рядом с архивом и в корень архива. Этот SQL безопасно импортировать в существующую БД: `CREATE TABLE IF NOT EXISTS`, добавление недостающих колонок/индексов/внешних ключей и `INSERT IGNORE` — существующие строки не изменяются и не удаляются.
5. Проверяет архив и SQL: защищённые файлы и каталоги данных не должны попасть в архив, а в SQL не должно быть `DROP`, `TRUNCATE`, `DELETE`, `REPLACE`, `UPDATE` и обычных `INSERT INTO`.
6. Результат — `_bundles/kiberone-update-*/KiberOne-shared-hosting-update.tar.gz`. Распакуйте его поверх корня существующего сайта (выше `public_html`), при необходимости импортируйте `database-update.sql` в текущую БД через phpMyAdmin (добавятся только отсутствующие таблицы, колонки, индексы и строки; текущие данные сохранятся), затем выполните на сервере `cd KiberOneYii2 && php yii migrate --interactive=0 && php yii project/schema-check`.

Подробности деплоя — в `scripts/shared-hosting/DEPLOY.md`.
