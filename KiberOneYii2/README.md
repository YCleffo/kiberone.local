# KiberOne Yii2 Backend

Yii2 REST API, админ-панель и консольные команды KiberOne.

## Стек

- PHP 8.2+ (рекомендуется 8.3) и Yii2 2.0.
- MySQL 8 / MariaDB, `utf8mb4`.
- Symfony Mailer для писем.

## Запуск

```sh
composer install
cp .env.example .env
php yii migrate --interactive=0
```

Конфигурация читается из `KiberOneYii2/.env`. В production на хостинге используется `scripts/shared-hosting/backend.env.example`.

## Проверки

```sh
php yii migrate/new all
php yii project/schema-check
vendor/bin/phpunit -c phpunit.xml
```

Основной API: `/api/v1/auth/*`, `/api/v1/staff/*`, `/api/v1/students/*`, `/api/v1/parents/*`, `/api/v1/chats/*`, `/api/v1/chat-files`, `/api/v1/presence/last-visit`, `/api/v1/media/*`. Авторизация — HttpOnly cookie `api_session` и `ApiSessionResolver`.
