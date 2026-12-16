# KiberOne Frontend

Vue 3 + Vite + Pinia SPA для учеников, родителей, тьюторов и администраторов.

## Запуск

Бэкенд локально запускается отдельно из корня проекта (`php -S 127.0.0.1:8080 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php`), подробности — в корневом `README.md`. Затем во втором терминале:

```powershell
npm install
$env:VITE_DEV_API_TARGET='http://127.0.0.1:8080'
npm run dev
```

Dev-сервер: `http://localhost:5180`. Без `VITE_DEV_API_TARGET` прокси идёт на `http://api.kiberone.local`, которого локально нет (`ENOTFOUND`). Публичные настройки — в `.env.example`: `VITE_SHARED_HOSTING=true` для работы через `/backend` на том же домене, иначе `VITE_API_BASE_URL` (в dev пусто, запросы идут через Vite proxy на `VITE_DEV_API_TARGET`). Секреты в `VITE_*` запрещены — это проверяет `npm run build:check-env`.

## Скрипты

- `npm run dev` — Vite dev-сервер.
- `npm run build` — production-сборка в `KiberOne/dist`.
- `npm run test` — Vitest.
- `npm run lint` — ESLint.
- `npm run check:styles` — проверка CSS-переменных, тем, контраста и рамок (CSS + Vue `<style>`).
- `npm run check:components`, `check:imports`, `check:forms` — структурные проверки.

## Темы и стили

Темы `light` (синий), `darkPurple` (красный) и `dark` заданы в `src/shared/styles/tokens.css`. Синий и красный основные цвета не менять. Все цвета, отступы и анимации берутся из токенов; формы и таблицы — из `src/shared/styles/forms.css` и `tables.css`. Общие компоненты: `AppInput`, `AppSelect`, `AppDropdown`, `AppTable`, `AppButton`.
