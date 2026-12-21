# KiberOne на виртуальном хостинге

Пакет рассчитан на один HTTPS-домен. Vue открывается по `/`, админка Yii2 по `/backend/`, API по `/backend/api/v1/`.

## Требования

- Apache с `.htaccess`, `mod_rewrite`, `mod_headers`, HTTPS-сертификат, SSH или SFTP.
- PHP 8.3 с `pdo_mysql`, `mbstring`, `intl`, `openssl`, `fileinfo`, `gd`, `curl`, `zip`, `ctype`, `iconv`.
- MySQL 8.0, InnoDB, `utf8mb4`.
- SMTP-ящик для писем сброса пароля, кодов и приглашений.

## Размещение

Распакуйте архив **выше** `public_html`:

```text
каталог сайта/
├── public_html/        Vue и публичные файлы Yii2
│   └── backend/        вход в Yii2, css, js, assets, uploads
└── KiberOneYii2/       PHP-код, vendor, миграции, .env, приватные вложения, scripts/
```

Скопируйте `KiberOneYii2/.env.example` в `KiberOneYii2/.env`, замените `example.com` на домен, заполните доступы к БД, SMTP и секреты. Права на запись: `public_html/backend/{assets,uploads}` и `KiberOneYii2/{backend,console}/runtime`. Каталог `KiberOneYii2/backups` должен находиться вне `public_html` и быть доступен только владельцу сайта.

Команды на сервере:

```sh
cd ~/example.com/KiberOneYii2
php yii migrate --interactive=0
php yii project/schema-check
```

## База и файлы

Импортируйте `database.sql` из пакета в новую базу через phpMyAdmin. В файле есть персональные данные и хеши паролей — храните его вне `public_html`.

Закрытые файлы из `KiberOneYii2/backend/runtime/private-media` перенесите в одноимённый каталог рядом с кодом Yii2. Если в БД есть ссылки `uploads/chat/…`, перенесите файлы в `KiberOneYii2/backend/web/uploads/chat`, сохранив структуру подпапок. Сделайте резервную копию размещения и БД.

## HTTPS и заголовки безопасности

Правила находятся в `public_html/.htaccess` (шаблон `scripts/shared-hosting/.htaccess`):

- HTTP-запросы перенаправляются на HTTPS (`301`). Редирект учитывает заголовок `X-Forwarded-Proto`, поэтому работает за reverse proxy хостинга.
- Проверка Let's Encrypt `/.well-known/acme-challenge/...` разрешена по HTTP и не попадает под редирект.
- `Strict-Transport-Security` отправляется только для HTTPS-запросов (с учётом `X-Forwarded-Proto`).
- Добавлены `Content-Security-Policy` (совместим с Vue SPA, инлайн-стилями/скриптами админки и blob/data media), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Cross-Origin-Opener-Policy: same-origin`.
- `Permissions-Policy` блокирует камеру, геолокацию, оплату и USB, но разрешает микрофон для голосовых сообщений в чате (`microphone=(self)`).

Корневой `KiberOneYii2/.htaccess` закрывает листинг каталогов (`Options -Indexes`) и содержит только HTTPS-редирект для случая прямого обращения; код Yii2 должен оставаться вне `public_html`.

После изменения `.htaccess` проверьте ответы:

```sh
curl -I http://example.com/
curl -I https://example.com/
curl -I https://example.com/backend/api/v1/health
```

## Health-check и мониторинг

Публичный endpoint для внешнего мониторинга:

```text
GET https://example.com/backend/api/v1/health
```

Для этого маршрута требуется правило `GET api/v1/health` → `api/v1/health/index`. Успешный ответ: HTTP `200` и JSON `{"success":true,"data":{"status":"ok","db":"ok","time":"..."}}`. При недоступности БД возвращается HTTP `503` со статусом `degraded` без деталей ошибки и секретов.

Локальная проверка на сервере:

```sh
cd ~/example.com/KiberOneYii2
php yii maintenance/health-check
```

Настройте внешний uptime-сервис (например, UptimeRobot, Better Stack или Healthchecks.io) на URL `/backend/api/v1/health`: ожидаемый статус `200`, проверка каждые 5–10 минут, уведомление на почту/Telegram при `503` или таймауте. Не публикуйте в мониторинге параметры БД и не добавляйте `/backend/index.php` в URL.

## Резервное копирование и восстановление

Резервные копии создаются вне `public_html`: по умолчанию в `KiberOneYii2/backups` (переопределяется переменной `BACKUP_DIR` в `.env` или окружении). Срок хранения задаётся `BACKUP_RETENTION_DAYS` (по умолчанию 14 дней).

Два способа запуска:

```sh
cd ~/example.com/KiberOneYii2
php yii maintenance/backup

# POSIX sh-скрипт для cron (mysqldump + tar private-media):
/bin/sh scripts/backup.sh
```

`maintenance/backup` делает дамп MySQL через `mysqldump` (с fallback на PHP-дамп, если `mysqldump` недоступен), упаковывает `KiberOneYii2/backend/runtime/private-media` в `zip`/`tar.gz` и удаляет копии старше срока хранения. Пароль БД не выводится в лог и передаётся `mysqldump` через временный файл настроек. Команда возвращает JSON-сводку с именами файлов, размерами и списком удалённых старых копий.

`scripts/backup.sh` читает `KiberOneYii2/.env` (или переменные окружения), делает `mysqldump` в `kiberone-db-YYYYmmdd-HHMMSS.sql.gz` и `tar.gz` приватных медиафайлов, применяет тот же срок хранения и пишет понятный лог для cron. Пути к утилитам можно задать через `MYSQLDUMP_PATH` и `TAR_PATH`.

Восстановление БД:

```sh
cd ~/example.com/KiberOneYii2
gunzip -c backups/kiberone-db-YYYYmmdd-HHMMSS.sql.gz > /tmp/restore.sql
mysql -u DB_USER -p DB_NAME < /tmp/restore.sql
```

Если дамп без сжатия — импортируйте `backups/kiberone-db-*.sql` через `mysql` или phpMyAdmin. Восстановление приватных медиа:

```sh
cd ~/example.com/KiberOneYii2
mkdir -p backend/runtime/private-media
unzip -o backups/kiberone-private-media-YYYYmmdd-HHMMSS.zip -d backend/runtime/private-media
# или для tar.gz:
tar -xzf backups/kiberone-private-media-YYYYmmdd-HHMMSS.tar.gz -C backend/runtime
```

После восстановления проверьте права на `backend/runtime` и `public_html/backend/uploads`, затем откройте health-check. Резервные копии содержат персональные данные и хеши паролей — ограничивайте доступ (`chmod 600` на файлы, каталог `backups` вне webroot) и копируйте их на отдельное хранилище. Удаление старых строк и `maintenance/cleanup` не уменьшают размер БД на диске — для возврата места используйте `php yii maintenance/optimize`.

## Cron и очистка

Пример расписания — в `scripts/shared-hosting/cron.example` (в пакете лежит как `KiberOneYii2/scripts/cron.example`):

```cron
# Ежедневный бэкап в 03:30
30 3 * * * cd /home/USER/example.com/KiberOneYii2 && /bin/sh scripts/backup.sh >> backend/runtime/logs/backup.log 2>&1

# Ежечасная очистка истекших записей
15 * * * * cd /home/USER/example.com/KiberOneYii2 && php yii maintenance/cleanup >> backend/runtime/logs/maintenance.log 2>&1

# Еженедельная оптимизация InnoDB-таблиц аудита (воскресенье, 04:15)
15 4 * * 0 cd /home/USER/example.com/KiberOneYii2 && php yii maintenance/optimize >> backend/runtime/logs/maintenance.log 2>&1

# Локальная проверка БД каждые 10 минут
*/10 * * * * cd /home/USER/example.com/KiberOneYii2 && php yii maintenance/health-check >> backend/runtime/logs/health.log 2>&1

# Напоминания о дедлайнах ДЗ ученикам и родителям каждые 15 минут
*/15 * * * * cd /home/USER/example.com/KiberOneYii2 && php yii notifications/homework-deadlines --hours=24 >> backend/runtime/logs/notifications.log 2>&1
```

`php yii maintenance/cleanup` безопасно пропускает отсутствующие таблицы и удаляет истёкшие записи из `api_session`, `auth_email_challenge`, `email_change_challenge`, `password_reset_token`, `rate_limit_bucket` (`expires_at < now`), а также выполняет purge аудита (`audit_event`, `security_event`) старше `AUDIT_RETENTION_DAYS` (по умолчанию 180 дней, минимум 30). Возвращает JSON-сводку с количеством удалённых строк.

`php yii maintenance/optimize` выполняет `OPTIMIZE TABLE` для таблиц аудита `audit_event` и `security_event` (отсутствующие таблицы пропускаются, ошибки по каждой таблице перехватываются) и печатает JSON-сводку со статусами и размерами `data_length`, `index_length`, `data_free`, `total_bytes` до и после из `information_schema.tables`. Запускайте его еженедельно по cron или вручную после массовых удалений/архивации.

Важно про InnoDB и размер таблиц: `DELETE`, `maintenance/cleanup` и `audit/purge` не возвращают место операционной системе и обычно не уменьшают файлы данных — освободившиеся страницы остаются внутри tablespace (`DATA_FREE`). `OPTIMIZE TABLE` перестраивает таблицу и возвращает свободное место (для InnoDB это фактически `ALTER TABLE ... FORCE`), поэтому размер файлов уменьшается только после оптимизации. В phpMyAdmin число строк (`TABLE_ROWS` из статистики InnoDB) и размер могут сильно расходиться с реальным `COUNT(*)` и занятым местом: после массовых удалений таблица с несколькими строками может занимать мегабайты, пока не выполнен `OPTIMIZE`. Во время оптимизации таблица блокируется для записи и требует свободного места на диске примерно в размере таблицы — планируйте запуск на ночное время.

В MySQL 8 статистика таблиц (`information_schema.tables`) кэшируется: параметр `information_schema_stats_expiry` по умолчанию равен `86400` секундам (сутки), поэтому phpMyAdmin может показывать устаревшие размеры и число строк после `OPTIMIZE`/`purge`, хотя физический размер файлов уже уменьшился. Чтобы видеть актуальные значения, при наличии привилегий выполните `SET PERSIST information_schema_stats_expiry = 0;` (или задайте сессионную переменную `SET SESSION information_schema_stats_expiry = 0;`). Пространство InnoDB освобождает `php yii maintenance/optimize`.

`php yii notifications/homework-deadlines --hours=24` создаёт уведомления `homework_deadline` для учеников и связанных родителей по назначениям с дедлайном в ближайшие 24 часа (без дублей за сутки и без уже принятых работ) и печатает JSON-сводку. Напоминания не отправляются по email — они появляются в центре уведомлений SPA; письма-заглушки `@kiberone.local` не используются.

## Чат без Node.js

Чат работает через обычные HTTP-запросы Yii2: новые сообщения опрашиваются примерно раз в 6 секунд, список чатов обновляется раз в 30 секунд, скрытая вкладка запросы останавливает. Presence обновляется через `POST /api/v1/presence/last-visit`. Node.js, Socket.IO, Redis, LiveKit, KiberOneStorage и KiberOneAgent не требуются.

## Обновление существующего размещения

```powershell
npm run host
```

Скрипт собирает архив, передаёт его через SCP/SFTP, сверяет SHA-256, создаёт резервную копию БД, распаковывает обновление и применяет миграции по SSH. Проверьте конфигурацию `scripts/.env.ssh` командой `npm run host -- -t`. Шаблон настроек — `scripts/.env.ssh.example`, нужны PuTTY `pscp` и `plink`.

Для повторной отправки готового пакета используйте `npm run host -- -l`. Для локальной сборки без развёртывания используйте `npm run host -- -b`. Флаг `-d` собирает локальный пакет с `database-update.sql`; импортируется отдельно при необходимости. Обычное обновление сохраняет серверные конфиги, `.env`, рабочие каталоги и пользовательские данные.
## Сборка

```sh
npm ci --prefix KiberOne
npm run host -- -i -d
```

Для установленного пакета нужны Node.js 24, PHP 8.3, Composer 2 и `tar`. Для обновления хостинга нужны PuTTY `pscp` и `plink`. Для сборки без MySQL достаточно `npm run host -- -i`. Результат появляется в `_bundles/kiberone-shared-*`. В пакет автоматически попадают контроллеры `console/controllers` (включая `MaintenanceController`), шаблоны `.htaccess`, `backend-index.php`, `.env.example`, `DEPLOY.md`, а также `KiberOneYii2/scripts/backup.sh` и `cron.example`, а с флагом `-d` файл `database.sql` экспортируется из локальной БД (для экспорта нужен `mysqldump` в `PATH`).
