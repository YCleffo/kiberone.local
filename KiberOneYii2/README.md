# KiberOne Yii2 Backend

PHP 8.3, Yii2, MySQL 8 / MariaDB. Настройки читаются из `KiberOneYii2/.env`.

## Запуск из корня проекта

```powershell
php -S 127.0.0.1:8080 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
```

## Проверки и миграции

```powershell
php KiberOneYii2/vendor/bin/phpunit --configuration KiberOneYii2/phpunit.xml
php KiberOneYii2/yii migrate/new all
php KiberOneYii2/yii project/schema-check
php KiberOneYii2/yii migrate --interactive=0
```

- Админка — http://127.0.0.1:8080/pages/login
- API — http://127.0.0.1:8080/api/v1/health
- Миграции — http://127.0.0.1:8080/migrations

Описание миграций — [console/migrations/README.md](console/migrations/README.md).
