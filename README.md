# KiberOne

Vue 3 + Yii2. Все команды выполняются из корня проекта.

## Локальный запуск

В первом терминале:

```powershell
php -S 127.0.0.1:8080 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
```

Во втором терминале:

```powershell
npm run dev
```

- Сайт — http://localhost:5180
- Админка — http://127.0.0.1:8080/pages/login
- API — http://127.0.0.1:8080/api/v1/health
- Миграции — http://127.0.0.1:8080/migrations
- База данных — http://127.0.0.1:8080/database

## Обновление сайта

```powershell
npm run host
```

Собирает проект и обновляет файлы на сервере.

## Зависимости

```powershell
npm --prefix KiberOne install
composer --working-dir=KiberOneYii2 install
```

## Проверки и обслуживание

```powershell
npm run lint
npm run test
npm run check
npm run check:z-index
npm run build
php KiberOneYii2/vendor/bin/phpunit --configuration KiberOneYii2/phpunit.xml
php KiberOneYii2/yii project/schema-check
php KiberOneYii2/scripts/db_schema_smoke.php --fresh
php KiberOneYii2/yii migrate --interactive=0
```

PHPUnit и проверка чистой установки используют отдельные временные базы и удаляют их после завершения. Данные рабочей базы в тесты не копируются.

## Нагрузочный тест

```powershell
php KiberOneYii2/backend/tests/load.php --users=400 --mixed=300 --workers=12 --rounds=1
```

Тест создаёт временную локальную базу с синтетическими аккаунтами. Проверяет доставку и повторы сообщений, одновременное сохранение настроек, результаты печати, онлайн и приватность. Выводит число ошибок и задержки p95/p99. Временная база удаляется по завершении.

## Повторная обработка событий

Операции с inbox сохраняют подтверждение повторной отправки. Outbox фиксирует события в транзакции с изменением данных, а PHP API повторяет доставку при последующих запросах. Для ручной обработки ожидающих событий выполните команду.

```powershell
php KiberOneYii2/yii maintenance/outbox
```

## Аудио- и видеозвонки

Звонки в личных чатах используют WebRTC в браузере и PHP API для сигнализации. На хостинге необходим HTTPS. Для соединений через сети, блокирующие прямое соединение, подключите внешний TURN-сервер с временными учётными данными (например, Coturn с `use-auth-secret`). В существующем `KiberOneYii2/.env` задаются `WEBRTC_TURN_URLS` (адреса `turn:` или `turns:` через запятую) и `WEBRTC_TURN_SECRET` (общий секрет TURN-сервера). STUN для прямых соединений доступен по умолчанию. Node.js для выполнения звонков на сервере не требуется.
