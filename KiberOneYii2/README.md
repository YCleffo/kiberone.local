# KiberOne Yii2 Backend

Yii2 REST API, админ-панель и консольные команды KiberOne.

## Стек

- PHP 8.2+ (рекомендуется 8.3), Yii2 2.0.
- MySQL 8 / MariaDB, `utf8mb4`.
- Symfony Mailer для писем.

## Локальный запуск

```powershell
cd KiberOneYii2
composer install
Copy-Item .env.example .env
php yii migrate --interactive=0
php yii project/schema-check
# из корня проекта:
php -S 127.0.0.1:8080 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
```

- Админка: `http://127.0.0.1:8080/pages/login` (обзор — `/pages/index`, миграции — `/migrations` только для администратора).
- API: `http://127.0.0.1:8080/api/v1/...`, health-check — `/api/v1/health`.
- На хостинге админка и API доступны через `/backend` (например, `https://домен/backend/api/v1/health`).
- Конфигурация читается из `KiberOneYii2/.env`; production-шаблон — `scripts/shared-hosting/backend.env.example`.

Миграции: кнопки «Применить миграции» / «Откатить последнюю» в админке или `php yii migrate --interactive=0`. Непустые устаревшие таблицы архивируются как `*_backup_*`, существующие данные не затираются. Подробнее — `console/migrations/README.md`.

## Проверки

```powershell
php yii migrate/new all
php yii project/schema-check
vendor\bin\phpunit.bat             # Linux/macOS: vendor/bin/phpunit
```

Основной API: `/api/v1/auth/*`, `/api/v1/staff/*`, `/api/v1/students/*`, `/api/v1/parents/*`, `/api/v1/chats/*`, `/api/v1/chat-files`, `/api/v1/presence/last-visit`, `/api/v1/media/*`. Авторизация — HttpOnly cookie `api_session` и `ApiSessionResolver`.
