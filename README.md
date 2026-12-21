# KiberOne

Vue 3 — `KiberOne/`, Yii2 — `KiberOneYii2/`. На сервере Node.js не нужен: сайт открывается на `/`, админка и API на `/backend/`.

## Как обновить сайт на Beget

Из корня проекта в PowerShell:

```powershell
npm run host
```

Это вся команда для обычного обновления. Скрипт проверяет SSH, собирает фронтенд и PHP-код в архив, отправляет архив на Beget через SCP/SFTP, сверяет SHA-256, создаёт резервную копию БД, распаковывает обновление и применяет миграции. В конце проверяет схему и состояние API. Серверные настройки, загруженные пользователями файлы и рабочая БД сохраняются.

### Команды

| Команда | Что произойдёт |
| --- | --- |
| `npm run host` | Полное обновление сайта из текущего кода |
| `npm run host -- -l` | Развернуть последнюю готовую сборку без повторной сборки |
| `npm run host -- -b` | Только собрать архив локально |
| `npm run host -- -t` | Проверить SSH и каталог сайта |
| `npm run host -- -n` | Проверить сборку без подключения к серверу |
| `npm run host -- -i -d` | Собрать установочный пакет для нового сайта с SQL |
| `npm run host -- -h` | Справка |

`-d` добавляет SQL к локальному пакету. Для обновления рабочего сайта БД меняется штатными миграциями. Если отправка прервётся, повтори `npm run host -- -l`.

### Настройка SSH (один раз)

Для Windows нужны PuTTY (`plink.exe`, `pscp.exe` в PATH), Node.js, PHP, Composer и tar. Файл `scripts/.env.ssh` уже настроен для текущего Beget и исключён из Git. В нём адрес сервера, логин, пароль, абсолютный SSH-путь сайта, отпечаток ключа сервера и команда PHP. При новой установке скопируй шаблон `scripts/.env.ssh.example`, заполни данные и проверь `npm run host -- -t`.

На Beget текущий абсолютный каталог `/home/s/s90417ca/kiber_one` содержит:

```text
kiber_one/
├── public_html/   готовый Vue, публичные файлы Yii2
├── KiberOneYii2/  PHP-код, vendor, миграции, серверная .env
└── update.tar.gz  последний архив обновления
```

Команда PHP на сервере — `php8.3`. Готовые архивы локально находятся в `_bundles/kiberone-update-*`. После сообщения «Обновление сайта завершено» новый код и миграции уже применены. Проверь `https://journal-kiber-one.ru/backend/api/v1/health` и изменённые разделы сайта.

### Новая установка

```powershell
npm run host -- -i -d
```

Эта команда создаёт локальный установочный архив и полный SQL-дамп. Распакуй архив выше `public_html`, создай серверный `KiberOneYii2/.env` из `.env.example`, заполни доступ к новой БД и импортируй `database.sql` в пустую базу. Дай права на запись в `public_html/backend/{assets,uploads}` и `KiberOneYii2/{backend,console}/runtime`, затем в `KiberOneYii2` запусти `php8.3 yii migrate --interactive=0` и `php8.3 yii project/schema-check`.
## Локальная разработка

Требуются PHP 8.3, Composer, MySQL 8 / MariaDB, Node.js 24+, tar и PuTTY для деплоя.

Первый запуск из корня проекта:

```powershell
cd KiberOneYii2
composer install
# Если .env ещё нет: Copy-Item .env.example .env
# Заполни подключения к БД и KIBERONE_ADMIN_BASE_URL=http://localhost:8080
php yii migrate --interactive=0
php yii project/schema-check
cd ..
npm --prefix KiberOne install
```

Обычный запуск в двух терминалах из корня проекта:

```powershell
# Терминал 1: PHP API и админка
php -S 127.0.0.1:8080 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
```

```powershell
# Терминал 2: Vue
$env:VITE_DEV_API_TARGET='http://127.0.0.1:8080'
npm run dev
```

- Сайт: `http://localhost:5180`
- Админка: `http://127.0.0.1:8080/pages/login`
- API: `http://127.0.0.1:8080/api/v1/health`
- Миграции: `http://127.0.0.1:8080/migrations`
- База данных: `http://127.0.0.1:8080/database`

## Проверки и обслуживание

```powershell
npm run lint
npm run test
npm run check
npm run build
cd KiberOneYii2
vendor\bin\phpunit.bat
php yii project/schema-check
```

Документация по серверному обслуживанию, конфигурации и установке — [DEPLOY.md](scripts/shared-hosting/DEPLOY.md). Миграции описаны в [README.md](KiberOneYii2/console/migrations/README.md).
