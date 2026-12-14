# KiberOne на виртуальном хостинге

Пакет рассчитан на один HTTPS-домен. Vue открывается по `/`, админка Yii2 по `/backend/`, API по `/backend/api/v1/`.

## Требования

- Apache с `.htaccess` и `mod_rewrite`, HTTPS-сертификат, SSH или SFTP.
- PHP 8.3 с `pdo_mysql`, `mbstring`, `intl`, `openssl`, `fileinfo`, `gd`, `curl`, `zip`, `ctype`, `iconv`.
- MySQL 8.0, InnoDB, `utf8mb4`.
- SMTP-ящик для писем сброса пароля, кодов и приглашений.

## Размещение

Распакуйте архив **выше** `public_html`:

```text
каталог сайта/
├── public_html/        Vue и публичные файлы Yii2
│   └── backend/        вход в Yii2, css, js, assets, uploads
└── KiberOneYii2/       PHP-код, vendor, миграции, .env, приватные вложения
```

Скопируйте `KiberOneYii2/.env.example` в `KiberOneYii2/.env`, замените `example.com` на домен, заполните доступы к БД, SMTP и секреты. Права на запись: `public_html/backend/{assets,uploads}` и `KiberOneYii2/{backend,console}/runtime`.

Команды на сервере:

```sh
cd ~/example.com/KiberOneYii2
php yii migrate --interactive=0
php yii project/schema-check
```

## База и файлы

Импортируйте `database.sql` из пакета в новую базу через phpMyAdmin. В файле есть персональные данные и хеши паролей — храните его вне `public_html`.

Закрытые файлы из `KiberOneYii2/backend/runtime/private-media` перенесите в одноимённый каталог рядом с кодом Yii2. Если в БД есть ссылки `uploads/chat/…`, перенесите файлы в `KiberOneYii2/backend/web/uploads/chat`, сохранив структуру подпапок. Сделайте резервную копию размещения и БД.

## Чат без Node.js

Чат работает через обычные HTTP-запросы Yii2: новые сообщения опрашиваются примерно раз в 6 секунд, список чатов обновляется раз в 30 секунд, скрытая вкладка запросы останавливает. Presence обновляется через `POST /api/v1/presence/last-visit`. Node.js, Socket.IO, Redis, LiveKit, KiberOneStorage и KiberOneAgent не требуются.

## Сборка

```sh
npm ci --prefix KiberOne
node scripts/build-shared-hosting.mjs
```

Для установленного пакета нужны Node.js 24, PHP 8.3, Composer 2 и `tar`. Для проверки сборки без MySQL задайте `SKIP_DATABASE_EXPORT=1`. Результат появляется в `_bundles/kiberone-shared-*`.
