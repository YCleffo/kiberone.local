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

Подробности деплоя — в `scripts/shared-hosting/DEPLOY.md`.
