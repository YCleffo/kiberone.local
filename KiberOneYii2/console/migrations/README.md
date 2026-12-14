# Миграции KiberOne

## Установка с нуля

Полная структура БД собрана в одном файле `console/schema/kiberone_baseline.sql`. Поднять чистую базу можно двумя способами:

1. Выполнить миграции (рекомендуется, создаст и историю миграций):

```sh
cd KiberOneYii2
php yii migrate --interactive=0
php yii project/schema-check
```

2. Импортировать `console/schema/kiberone_baseline.sql` через phpMyAdmin, затем при необходимости выполнить `php yii migrate --interactive=0`.

## Состав миграций

- `m260913_140000_create_current_database_baseline` — создаёт актуальную структуру из `console/schema/kiberone_baseline.sql` (аккаунты, группы, ученики, посещаемость, домашние задания, чат, уведомления, API-сессии, аудит и индексы).
- `m260918_230000_refactor_educational_domain` — переводит старую схему учебного домена на канонические таблицы (`modules`, `group_modules`, `lessons`, `student_group_memberships`), на чистой БД ничего не меняет.
- `m261214_160000_restore_profile_columns` — восстанавливает недостающие колонки профилей на существующих установках.
- `m261214_180000_drop_storage_device_calls` — удаляет остатки старых таблиц хранилища/устройств/звонков.
- `m261214_190000_cleanup_legacy_tables_and_indexes` — удаляет устаревшие таблицы (`kiberone_metrics`, `legacy_education_rows`, `outbox_event`, `notification_delivery`, `notifications`) и добавляет индексы для входа, поиска и уведомлений.
- `m261214_200000_remove_removed_feature_remnants` — удаляет неиспользуемую колонку привязки устройства из `api_session` и старые ключи звонков/демонстрации экрана из настроек приватности.
- `m261214_210000_remove_device_display_settings` — чистит оставшиеся настройки отображения устройств/ноутбуков (Veyon) из `account_settings`.

Пользовательские данные в baseline не входят. Новые изменения схемы оформляются отдельной миграцией с датой после baseline и после проверки на чистой БД и на копии рабочей БД.
