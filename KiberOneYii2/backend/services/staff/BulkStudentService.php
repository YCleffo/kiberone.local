<?php

namespace backend\services\staff;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Groups;
use app\models\Parents;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\components\validators\PasswordStrengthValidator;
use backend\services\audit\AuditService;
use backend\services\auth\SessionService;
use backend\services\csv\CsvValueSanitizer;
use DateTimeImmutable;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\Query;

final class BulkStudentService
{
    private const MAX_ROWS = 1000;
    private const MAX_BATCH_STUDENTS = 1000;
    private const STUDENT_EXPORT_COLUMNS = [
        'id',
        'first_name',
        'last_name',
        'birthdate',
        'email',
        'phone_number',
        'group_id',
        'group_name',
        'contract',
        'status',
    ];
    private const GROUP_EXPORT_COLUMNS = [
        'id',
        'name',
        'day',
        'time',
        'description',
        'student_count',
    ];

    public function exportStudents(Admins $actor, array $filters = []): array
    {
        $formatResult = $this->resolveExportFormat($filters);
        if (!empty($formatResult['error'])) {
            return $this->fail($formatResult['error'], 422, 'validation_error', ['format' => [$formatResult['error']]]);
        }
        $format = $formatResult['format'];

        $groupId = $this->parseIdFilter($filters['group_id'] ?? $filters['groupId'] ?? null, 'group_id');
        if (!empty($groupId['error'])) {
            return $this->fail($groupId['error'], 422, 'validation_error', ['group_id' => [$groupId['error']]]);
        }
        $filterGroupId = $groupId['value'];
        $allowedGroupIds = $this->allowedGroupIds($actor);
        if ($filterGroupId !== null) {
            if (!Groups::find()->where(['id' => $filterGroupId])->exists()) {
                return $this->fail('Группа не найдена.', 404, 'not_found');
            }
            if ($allowedGroupIds !== null && !in_array($filterGroupId, $allowedGroupIds, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $query = (new Query())
            ->select([
                'id' => 'u.id',
                'first_name' => 'u.first_name',
                'last_name' => 'u.last_name',
                'birthdate' => 'u.birthdate',
                'email' => 'u.email',
                'phone_number' => 'u.phone_number',
                'group_id' => 'sgm.group_id',
                'group_name' => 'g.name',
                'contract' => 'u.contract',
                'status' => 'u.status',
            ])
            ->from(['u' => Users::tableName()])
            ->leftJoin(
                ['sgm' => StudentGroupMembership::tableName()],
                "sgm.student_id = u.id AND sgm.status = 'active' AND sgm.left_at IS NULL"
            )
            ->leftJoin(['g' => Groups::tableName()], 'g.id = sgm.group_id')
            ->orderBy(['u.last_name' => SORT_ASC, 'u.first_name' => SORT_ASC, 'u.id' => SORT_ASC]);

        if ($filterGroupId !== null) {
            $query->andWhere(['sgm.group_id' => $filterGroupId]);
        } elseif ($allowedGroupIds !== null) {
            if ($allowedGroupIds === []) {
                $query->andWhere('1 = 0');
            } else {
                $query->andWhere(['sgm.group_id' => $allowedGroupIds]);
            }
        }

        $rows = $query->all();
        $csvRows = [];
        foreach ($rows as $row) {
            $csvRows[] = [
                $row['id'],
                $row['first_name'],
                $row['last_name'],
                $row['birthdate'],
                $row['email'],
                $row['phone_number'],
                $row['group_id'],
                $row['group_name'],
                $row['contract'],
                $row['status'],
            ];
        }

        $content = $format === 'xlsx'
            ? (new XlsxService())->build(self::STUDENT_EXPORT_COLUMNS, $csvRows)
            : $this->buildCsv(self::STUDENT_EXPORT_COLUMNS, $csvRows);
        $filename = 'students-' . date('Ymd-His') . '.' . $format;

        (new AuditService())->record('bulk.students.export', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'student_batch',
            'summary' => sprintf('Экспорт учеников в %s: %d', strtoupper($format), count($csvRows)),
            'metadata' => [
                'group_id' => $filterGroupId,
                'count' => count($csvRows),
                'format' => $format,
            ],
        ]);

        return [
            'success' => true,
            'content' => $content,
            'filename' => $filename,
            'count' => count($csvRows),
            'format' => $format,
        ];
    }

    public function exportGroups(Admins $actor, array $filters = []): array
    {
        $formatResult = $this->resolveExportFormat($filters);
        if (!empty($formatResult['error'])) {
            return $this->fail($formatResult['error'], 422, 'validation_error', ['format' => [$formatResult['error']]]);
        }
        $format = $formatResult['format'];

        $groupId = $this->parseIdFilter($filters['group_id'] ?? $filters['groupId'] ?? null, 'group_id');
        if (!empty($groupId['error'])) {
            return $this->fail($groupId['error'], 422, 'validation_error', ['group_id' => [$groupId['error']]]);
        }
        $filterGroupId = $groupId['value'];
        $allowedGroupIds = $this->allowedGroupIds($actor);
        if ($filterGroupId !== null) {
            if (!Groups::find()->where(['id' => $filterGroupId])->exists()) {
                return $this->fail('Группа не найдена.', 404, 'not_found');
            }
            if ($allowedGroupIds !== null && !in_array($filterGroupId, $allowedGroupIds, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $schema = Yii::$app->db->getTableSchema(Groups::tableName(), true);
        $hasDescription = $schema !== null && $schema->getColumn('description') !== null;

        $select = [
            'id' => 'g.id',
            'name' => 'g.name',
            'day' => 'g.day',
            'time' => 'g.time',
        ];
        if ($hasDescription) {
            $select['description'] = 'g.description';
        }

        $query = (new Query())
            ->select($select)
            ->from(['g' => Groups::tableName()])
            ->orderBy(['g.name' => SORT_ASC, 'g.id' => SORT_ASC]);

        if ($filterGroupId !== null) {
            $query->andWhere(['g.id' => $filterGroupId]);
        }
        if ($allowedGroupIds !== null) {
            if ($allowedGroupIds === []) {
                $query->andWhere('1 = 0');
            } else {
                $query->andWhere(['g.id' => $allowedGroupIds]);
            }
        }

        $groups = $query->all();
        $groupIds = array_map(static fn(array $row): int => (int)$row['id'], $groups);
        $counts = [];
        if ($groupIds !== []) {
            $countRows = (new Query())
                ->select([
                    'group_id',
                    'cnt' => new \yii\db\Expression('COUNT(*)'),
                ])
                ->from(['sgm' => StudentGroupMembership::tableName()])
                ->where([
                    'sgm.group_id' => $groupIds,
                    'sgm.status' => StudentGroupMembership::STATUS_ACTIVE,
                    'sgm.left_at' => null,
                ])
                ->groupBy(['sgm.group_id'])
                ->all();
            foreach ($countRows as $countRow) {
                $counts[(int)$countRow['group_id']] = (int)$countRow['cnt'];
            }
        }

        $csvRows = [];
        foreach ($groups as $group) {
            $gid = (int)$group['id'];
            $csvRows[] = [
                $gid,
                $group['name'],
                $group['day'],
                $group['time'],
                $hasDescription ? ($group['description'] ?? null) : null,
                $counts[$gid] ?? 0,
            ];
        }

        $content = $format === 'xlsx'
            ? (new XlsxService())->build(self::GROUP_EXPORT_COLUMNS, $csvRows)
            : $this->buildCsv(self::GROUP_EXPORT_COLUMNS, $csvRows);
        $filename = 'groups-' . date('Ymd-His') . '.' . $format;

        (new AuditService())->record('bulk.groups.export', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'group_batch',
            'summary' => sprintf('Экспорт групп в %s: %d', strtoupper($format), count($csvRows)),
            'metadata' => [
                'group_id' => $filterGroupId,
                'count' => count($csvRows),
                'format' => $format,
            ],
        ]);

        return [
            'success' => true,
            'content' => $content,
            'filename' => $filename,
            'count' => count($csvRows),
            'format' => $format,
        ];
    }

    public function importStudents(Admins $actor, array $input = [], ?string $csvContent = null, ?string $filename = null): array
    {
        if (!$this->isAdmin($actor)) {
            return $this->fail('Требуется роль администратора.', 403, 'forbidden');
        }

        $dryRun = $this->toBool($input['dry_run'] ?? $input['dryRun'] ?? false);
        if ($csvContent === null && isset($input['csv']) && is_string($input['csv'])) {
            $csvContent = $input['csv'];
        }

        $parsedRows = [];
        if ($csvContent !== null) {
            $parsed = $this->parseContent($csvContent, $input, $filename);
            if (empty($parsed['success'])) {
                return $parsed;
            }
            $sourceLabel = ($parsed['format'] ?? 'csv') === 'xlsx' ? 'XLSX' : 'CSV';
            $missingHeaders = array_values(array_diff(['first_name', 'last_name'], $parsed['headers']));
            if ($missingHeaders !== []) {
                return $this->fail(
                    'В ' . $sourceLabel . ' отсутствуют обязательные колонки: ' . implode(', ', $missingHeaders) . '.',
                    422,
                    'validation_error',
                    ['headers' => $missingHeaders]
                );
            }
            $parsedRows = $parsed['rows'];
        } else {
            $rawRows = $this->extractRows($input);
            if ($rawRows === []) {
                return $this->fail('Требуется CSV-файл или непустой массив rows.', 422, 'validation_error');
            }
            foreach ($rawRows as $index => $row) {
                $parsedRows[] = [
                    'row' => $index + 1,
                    'data' => is_array($row) ? $this->normalizeRow($row) : [],
                ];
            }
        }

        if (count($parsedRows) > self::MAX_ROWS) {
            return $this->fail(
                'Слишком много строк для импорта (максимум ' . self::MAX_ROWS . ').',
                422,
                'validation_error'
            );
        }

        $candidateEmails = [];
        $candidateIds = [];
        foreach ($parsedRows as $row) {
            $data = $row['data'];
            $email = mb_strtolower(trim((string)($data['email'] ?? '')), 'UTF-8');
            if ($email !== '') {
                $candidateEmails[$email] = $email;
            }
            $idRaw = $this->normalizeIntegerValue((string)($data['id'] ?? ''));
            if ($idRaw !== '' && ctype_digit($idRaw) && (int)$idRaw > 0) {
                $candidateIds[(int)$idRaw] = (int)$idRaw;
            }
        }

        $groups = Groups::find()->all();
        $groupsById = [];
        $groupsByName = [];
        foreach ($groups as $group) {
            $gid = (int)$group->id;
            $gname = (string)$group->name;
            $groupsById[$gid] = ['id' => $gid, 'name' => $gname];
            $groupsByName[mb_strtolower(trim($gname), 'UTF-8')] = $gid;
        }

        $existingUsers = [];
        if ($candidateIds !== []) {
            $existingUsers = Users::find()
                ->where(['id' => array_values($candidateIds)])
                ->indexBy('id')
                ->all();
        }

        $emailOwners = $this->loadEmailOwners(array_values($candidateEmails));

        $context = [
            'groups_by_id' => $groupsById,
            'groups_by_name' => $groupsByName,
            'existing_users' => $existingUsers,
            'email_owners' => $emailOwners,
        ];

        $items = [];
        $errors = [];
        $skipped = 0;
        $seenEmails = [];

        foreach ($parsedRows as $row) {
            $data = $this->normalizeRow($row['data']);
            if ($this->isEmptyRow($data)) {
                $skipped++;
                continue;
            }
            $item = $this->validateStudentRow((int)$row['row'], $data, $context, $seenEmails, $errors);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        $wouldCreate = 0;
        $wouldUpdate = 0;
        foreach ($items as $item) {
            if ($item['action'] === 'create') {
                $wouldCreate++;
            } else {
                $wouldUpdate++;
            }
        }

        if ($dryRun) {
            return [
                'success' => true,
                'dry_run' => true,
                'summary' => [
                    'total' => count($parsedRows),
                    'created' => 0,
                    'updated' => 0,
                    'skipped' => $skipped,
                    'failed' => count($errors),
                    'would_create' => $wouldCreate,
                    'would_update' => $wouldUpdate,
                    'errors' => $errors,
                ],
                'credentials' => [],
            ];
        }

        $created = 0;
        $updated = 0;
        $credentials = [];
        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach ($items as $item) {
                $now = date('Y-m-d H:i:s');
                if ($item['action'] === 'create') {
                    $student = new Users();
                    $this->assignStudentFields($student, $item['fields']);
                    $plainPassword = $item['password'];
                    $generatedPassword = null;
                    if ($plainPassword === null) {
                        $plainPassword = $this->generateStrongPassword();
                        $generatedPassword = $plainPassword;
                    }
                    $student->password = Yii::$app->security->generatePasswordHash($plainPassword);
                    if ($student->hasAttribute('must_change')) {
                        $student->must_change = $item['must_change'];
                    }
                    if (!$student->save()) {
                        throw new RuntimeException('Не удалось сохранить ученика в строке ' . $item['row'] . ': ' . $this->firstError($student));
                    }
                    if ($item['group_id'] !== null) {
                        $this->syncActiveMembership($student, (int)$item['group_id'], $now);
                    }
                    $created++;
                    if ($generatedPassword !== null) {
                        $credentials[] = [
                            'row' => $item['row'],
                            'student_id' => (int)$student->id,
                            'email' => (string)$student->email,
                            'full_name' => $student->getFullName(),
                            'group_id' => $item['group_id'],
                            'group_name' => $item['group_name'],
                            'tempPassword' => $generatedPassword,
                        ];
                    }
                } else {
                    $student = $item['user'];
                    $this->assignStudentFields($student, $item['fields']);
                    $plainPassword = $item['password'];
                    if ($plainPassword !== null) {
                        $student->password = Yii::$app->security->generatePasswordHash($plainPassword);
                        if ($student->hasAttribute('must_change')) {
                            $student->must_change = $item['must_change'];
                        }
                    }
                    if (!$student->save()) {
                        throw new RuntimeException('Не удалось сохранить ученика в строке ' . $item['row'] . ': ' . $this->firstError($student));
                    }
                    if ($item['group_id'] !== null) {
                        $this->syncActiveMembership($student, (int)$item['group_id'], $now);
                    }
                    $updated++;
                }
            }
            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        (new AuditService())->record('bulk.students.import', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'student_batch',
            'summary' => sprintf('Импорт учеников: создано %d, обновлено %d, ошибок %d', $created, $updated, count($errors)),
            'metadata' => [
                'total' => count($parsedRows),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => count($errors),
            ],
        ]);

        return [
            'success' => true,
            'dry_run' => false,
            'summary' => [
                'total' => count($parsedRows),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => count($errors),
                'errors' => $errors,
            ],
            'credentials' => $credentials,
        ];
    }

    public function importGroups(Admins $actor, array $input = [], ?string $csvContent = null, ?string $filename = null): array
    {
        if (!$this->isAdmin($actor)) {
            return $this->fail('Требуется роль администратора.', 403, 'forbidden');
        }

        $dryRun = $this->toBool($input['dry_run'] ?? $input['dryRun'] ?? false);
        if ($csvContent === null && isset($input['csv']) && is_string($input['csv'])) {
            $csvContent = $input['csv'];
        }

        $parsedRows = [];
        if ($csvContent !== null) {
            $parsed = $this->parseContent($csvContent, $input, $filename);
            if (empty($parsed['success'])) {
                return $parsed;
            }
            $sourceLabel = ($parsed['format'] ?? 'csv') === 'xlsx' ? 'XLSX' : 'CSV';
            $missingHeaders = array_values(array_diff(['day', 'time'], $parsed['headers']));
            if ($missingHeaders !== []) {
                return $this->fail(
                    'В ' . $sourceLabel . ' отсутствуют обязательные колонки: ' . implode(', ', $missingHeaders) . '.',
                    422,
                    'validation_error',
                    ['headers' => $missingHeaders]
                );
            }
            $parsedRows = $parsed['rows'];
        } else {
            $rawRows = $this->extractRows($input);
            if ($rawRows === []) {
                return $this->fail('Требуется CSV-файл или непустой массив rows.', 422, 'validation_error');
            }
            foreach ($rawRows as $index => $row) {
                $parsedRows[] = [
                    'row' => $index + 1,
                    'data' => is_array($row) ? $this->normalizeRow($row) : [],
                ];
            }
        }

        if (count($parsedRows) > self::MAX_ROWS) {
            return $this->fail(
                'Слишком много строк для импорта (максимум ' . self::MAX_ROWS . ').',
                422,
                'validation_error'
            );
        }

        $schema = Yii::$app->db->getTableSchema(Groups::tableName(), true);
        $hasDescription = $schema !== null && $schema->getColumn('description') !== null;

        $existingModels = Groups::find()->all();
        $groupsById = [];
        $groupsByName = [];
        $groupsByDayTime = [];
        foreach ($existingModels as $group) {
            $gid = (int)$group->id;
            $groupsById[$gid] = $group;
            $nameKey = mb_strtolower(trim((string)$group->name), 'UTF-8');
            if ($nameKey !== '' && !isset($groupsByName[$nameKey])) {
                $groupsByName[$nameKey] = $gid;
            }
            $dtKey = mb_strtolower(trim((string)$group->day . ' ' . (string)$group->time), 'UTF-8');
            if ($dtKey !== '' && !isset($groupsByDayTime[$dtKey])) {
                $groupsByDayTime[$dtKey] = $gid;
            }
        }

        $items = [];
        $errors = [];
        $skipped = 0;
        $seenKeys = [];

        foreach ($parsedRows as $row) {
            $data = $this->normalizeRow($row['data']);
            $rowNo = (int)$row['row'];
            if ($this->isEmptyRow($data)) {
                $skipped++;
                continue;
            }

            $rowErrors = [];
            $fieldErrors = [];
            $addError = function (string $field, string $message) use (&$rowErrors, &$fieldErrors): void {
                $rowErrors[] = $message;
                $fieldErrors[$field][] = $message;
            };

            $idRaw = $this->normalizeIntegerValue((string)($data['id'] ?? ''));
            $id = 0;
            if ($idRaw !== '') {
                if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
                    $addError('id', 'Некорректный идентификатор группы.');
                } else {
                    $id = (int)$idRaw;
                }
            }
            $name = trim((string)($data['name'] ?? ''));
            $day = trim((string)($data['day'] ?? ''));
            $time = trim((string)($data['time'] ?? ''));

            if ($day === '') {
                $addError('day', 'Укажите день занятий.');
            } elseif (mb_strlen($day, 'UTF-8') > 100) {
                $addError('day', 'День занятий не должен превышать 100 символов.');
            }
            if ($time === '') {
                $addError('time', 'Укажите время занятий.');
            } elseif (mb_strlen($time, 'UTF-8') > 100) {
                $addError('time', 'Время занятий не должно превышать 100 символов.');
            }
            if ($name !== '' && mb_strlen($name, 'UTF-8') > 100) {
                $addError('name', 'Название группы не должно превышать 100 символов.');
            }

            $existing = null;
            if ($id > 0) {
                $existing = $groupsById[$id] ?? null;
                if ($existing === null) {
                    $addError('id', 'Группа с id ' . $id . ' не найдена.');
                }
            }
            $lookupName = $name !== '' ? $name : trim($day . ' ' . $time);
            if ($existing === null && $id === 0 && $rowErrors === []) {
                $nameKey = mb_strtolower($lookupName, 'UTF-8');
                $dtKey = mb_strtolower(trim($day . ' ' . $time), 'UTF-8');
                $foundId = $groupsByName[$nameKey] ?? $groupsByDayTime[$dtKey] ?? null;
                if ($foundId !== null) {
                    $existing = $groupsById[$foundId] ?? null;
                }
            }

            $action = $existing !== null ? 'update' : 'create';
            $dedupeKey = $action === 'update' && $existing !== null
                ? 'id:' . (int)$existing->id
                : 'name:' . mb_strtolower($lookupName, 'UTF-8');
            if ($rowErrors === []) {
                if (isset($seenKeys[$dedupeKey])) {
                    $addError('name', 'Группа уже встречается в строке ' . $seenKeys[$dedupeKey] . '.');
                } else {
                    $seenKeys[$dedupeKey] = $rowNo;
                }
            }

            if ($rowErrors !== []) {
                $errors[] = [
                    'row' => $rowNo,
                    'message' => implode(' ', $rowErrors),
                    'fields' => $fieldErrors,
                ];
                continue;
            }

            $items[] = [
                'action' => $action,
                'row' => $rowNo,
                'user_id' => $existing !== null ? (int)$existing->id : null,
                'model' => $existing,
                'fields' => [
                    'name' => $lookupName,
                    'day' => $day,
                    'time' => $time,
                ],
                'description' => $hasDescription && array_key_exists('description', $data)
                    ? (trim((string)$data['description']) !== '' ? trim((string)$data['description']) : null)
                    : null,
                'has_description' => $hasDescription && array_key_exists('description', $data),
            ];
        }

        $wouldCreate = 0;
        $wouldUpdate = 0;
        foreach ($items as $item) {
            if ($item['action'] === 'create') {
                $wouldCreate++;
            } else {
                $wouldUpdate++;
            }
        }

        if ($dryRun) {
            return [
                'success' => true,
                'dry_run' => true,
                'summary' => [
                    'total' => count($parsedRows),
                    'created' => 0,
                    'updated' => 0,
                    'skipped' => $skipped,
                    'failed' => count($errors),
                    'would_create' => $wouldCreate,
                    'would_update' => $wouldUpdate,
                    'errors' => $errors,
                ],
            ];
        }

        $created = 0;
        $updated = 0;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach ($items as $item) {
                if ($item['action'] === 'update' && $item['model'] instanceof Groups) {
                    $group = $item['model'];
                    $updated++;
                } else {
                    $group = new Groups();
                    $created++;
                }
                $group->name = $item['fields']['name'];
                $group->day = $item['fields']['day'];
                $group->time = $item['fields']['time'];
                if ($item['has_description'] && $group->hasAttribute('description')) {
                    $group->setAttribute('description', $item['description']);
                }
                if (!$group->save()) {
                    throw new RuntimeException('Не удалось сохранить группу в строке ' . $item['row'] . ': ' . $this->firstError($group));
                }
            }
            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        (new AuditService())->record('bulk.groups.import', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'group_batch',
            'summary' => sprintf('Импорт групп: создано %d, обновлено %d, ошибок %d', $created, $updated, count($errors)),
            'metadata' => [
                'total' => count($parsedRows),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => count($errors),
            ],
        ]);

        return [
            'success' => true,
            'dry_run' => false,
            'summary' => [
                'total' => count($parsedRows),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => count($errors),
                'errors' => $errors,
            ],
        ];
    }

    public function batchResetPasswords(Admins $actor, array $payload): array
    {
        if (!$this->isAdmin($actor)) {
            return $this->fail('Требуется роль администратора.', 403, 'forbidden');
        }

        $actorType = mb_strtolower(trim((string)($payload['actor_type'] ?? $payload['actorType'] ?? PrincipalResolver::ACTOR_STUDENT)), 'UTF-8');
        if ($actorType === '') {
            $actorType = PrincipalResolver::ACTOR_STUDENT;
        }
        if ($actorType !== PrincipalResolver::ACTOR_STUDENT) {
            return $this->fail('Поддерживается только сброс паролей учеников.', 422, 'validation_error');
        }

        $rawIds = $payload['student_ids'] ?? $payload['studentIds'] ?? [];
        if (is_string($rawIds)) {
            $rawIds = $rawIds === '' ? [] : array_map('trim', explode(',', $rawIds));
        }
        if (!is_array($rawIds)) {
            return $this->fail('student_ids должен быть массивом идентификаторов.', 422, 'validation_error');
        }
        $studentIds = [];
        foreach ($rawIds as $rawId) {
            if (is_int($rawId) && $rawId > 0) {
                $studentIds[] = $rawId;
                continue;
            }
            $trimmed = is_scalar($rawId) ? trim((string)$rawId) : '';
            if ($trimmed === '') {
                continue;
            }
            if (!ctype_digit($trimmed) || (int)$trimmed <= 0) {
                return $this->fail('Некорректный идентификатор ученика.', 422, 'validation_error');
            }
            $studentIds[] = (int)$trimmed;
        }
        $studentIds = array_values(array_unique($studentIds));

        $groupIdRaw = $payload['group_id'] ?? $payload['groupId'] ?? null;
        $groupId = 0;
        if ($groupIdRaw !== null && trim((string)$groupIdRaw) !== '' && (string)$groupIdRaw !== '0') {
            if (!ctype_digit(trim((string)$groupIdRaw)) || (int)$groupIdRaw <= 0) {
                return $this->fail('Некорректный group_id.', 422, 'validation_error');
            }
            $groupId = (int)$groupIdRaw;
        }
        if ($groupId > 0 && !Groups::find()->where(['id' => $groupId])->exists()) {
            return $this->fail('Группа не найдена.', 404, 'not_found');
        }
        if ($studentIds === [] && $groupId === 0) {
            return $this->fail('Укажите student_ids или group_id.', 422, 'validation_error');
        }

        $groupStudentIds = [];
        if ($groupId > 0) {
            $groupStudentIds = array_values(array_unique(array_map(
                'intval',
                StudentGroupMembership::find()
                    ->select('student_id')
                    ->where([
                        'group_id' => $groupId,
                        'status' => StudentGroupMembership::STATUS_ACTIVE,
                        'left_at' => null,
                    ])
                    ->column()
            )));
        }
        $targetIds = array_values(array_unique(array_merge($studentIds, $groupStudentIds)));
        if (count($targetIds) > self::MAX_BATCH_STUDENTS) {
            return $this->fail(
                'Слишком много учеников за один запрос (максимум ' . self::MAX_BATCH_STUDENTS . ').',
                422,
                'validation_error'
            );
        }
        if ($targetIds === []) {
            return [
                'success' => true,
                'rows' => [],
                'count' => 0,
                'message' => 'Ученики не найдены.',
            ];
        }

        $users = Users::find()
            ->where(['id' => $targetIds])
            ->indexBy('id')
            ->all();
        $missingIds = array_values(array_diff($targetIds, array_map('intval', array_keys($users))));
        if ($missingIds !== []) {
            return $this->fail(
                'Не найдены ученики: ' . implode(', ', $missingIds) . '.',
                404,
                'not_found',
                ['student_ids' => $missingIds]
            );
        }

        $groupMap = [];
        $membershipRows = (new Query())
            ->select([
                'student_id' => 'sgm.student_id',
                'group_id' => 'sgm.group_id',
                'group_name' => 'g.name',
            ])
            ->from(['sgm' => StudentGroupMembership::tableName()])
            ->innerJoin(['g' => Groups::tableName()], 'g.id = sgm.group_id')
            ->where([
                'sgm.student_id' => $targetIds,
                'sgm.status' => StudentGroupMembership::STATUS_ACTIVE,
                'sgm.left_at' => null,
            ])
            ->all();
        foreach ($membershipRows as $membershipRow) {
            $sid = (int)$membershipRow['student_id'];
            if (!isset($groupMap[$sid])) {
                $groupMap[$sid] = [
                    'id' => (int)$membershipRow['group_id'],
                    'name' => (string)$membershipRow['group_name'],
                ];
            }
        }

        $rows = [];
        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach ($targetIds as $studentId) {
                $student = $users[$studentId];
                $tempPassword = $this->generateStrongPassword();
                $attributes = [
                    'password' => Yii::$app->security->generatePasswordHash($tempPassword),
                ];
                if ($student->hasAttribute('must_change')) {
                    $attributes['must_change'] = 1;
                }
                $student->setAttributes($attributes, false);
                if (!$student->save(false, array_keys($attributes))) {
                    throw new RuntimeException('Не удалось обновить пароль ученика.');
                }
                try {
                    (new SessionService())->revokeAll(PrincipalResolver::ACTOR_STUDENT, $studentId);
                } catch (Throwable $exception) {
                    Yii::warning(['event' => 'batch_password_session_revoke_failed', 'student_id' => $studentId], __METHOD__);
                }
                $group = $groupMap[$studentId] ?? null;
                $rows[] = [
                    'id' => (int)$student->id,
                    'email' => (string)$student->email,
                    'full_name' => $student->getFullName(),
                    'group' => $group['name'] ?? null,
                    'group_id' => $group['id'] ?? null,
                    'tempPassword' => $tempPassword,
                ];
            }
            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        (new AuditService())->record('bulk.students.reset_passwords', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'student_batch',
            'summary' => sprintf('Сброшены пароли учеников: %d', count($rows)),
            'metadata' => [
                'student_ids' => $targetIds,
                'count' => count($rows),
                'group_id' => $groupId > 0 ? $groupId : null,
            ],
        ]);

        return [
            'success' => true,
            'rows' => $rows,
            'count' => count($rows),
            'message' => 'Пароли сброшены.',
        ];
    }

    private function validateStudentRow(
        int $rowNo,
        array $data,
        array $context,
        array &$seenEmails,
        array &$errors
    ): ?array {
        $rowErrors = [];
        $fieldErrors = [];
        $addError = function (string $field, string $message) use (&$rowErrors, &$fieldErrors): void {
            $rowErrors[] = $message;
            $fieldErrors[$field][] = $message;
        };

        $idRaw = $this->normalizeIntegerValue((string)($data['id'] ?? ''));
        $studentId = 0;
        if ($idRaw !== '') {
            if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
                $addError('id', 'Некорректный идентификатор ученика.');
            } else {
                $studentId = (int)$idRaw;
            }
        }

        $existing = null;
        $action = 'create';
        if ($studentId > 0) {
            $existing = $context['existing_users'][$studentId] ?? null;
            if (!$existing instanceof Users) {
                $addError('id', 'Ученик с id ' . $studentId . ' не найден.');
            } else {
                $action = 'update';
            }
        }

        $firstName = trim((string)($data['first_name'] ?? ''));
        $lastName = trim((string)($data['last_name'] ?? ''));
        if ($firstName === '') {
            $addError('first_name', 'Укажите имя.');
        } elseif (mb_strlen($firstName, 'UTF-8') > 50) {
            $addError('first_name', 'Имя не должно превышать 50 символов.');
        }
        if ($lastName === '') {
            $addError('last_name', 'Укажите фамилию.');
        } elseif (mb_strlen($lastName, 'UTF-8') > 50) {
            $addError('last_name', 'Фамилия не должна превышать 50 символов.');
        }

        $email = mb_strtolower(trim((string)($data['email'] ?? '')), 'UTF-8');
        if ($email === '' && $existing instanceof Users) {
            $email = mb_strtolower(trim((string)$existing->email), 'UTF-8');
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 255)) {
            $addError('email', 'Некорректный email.');
        } elseif ($email !== '') {
            if (isset($seenEmails[$email])) {
                $addError('email', 'Email уже встречается в строке ' . $seenEmails[$email] . '.');
            } else {
                $seenEmails[$email] = $rowNo;
            }
            $owners = $context['email_owners'];
            if (isset($owners['admins'][$email])) {
                $addError('email', 'Email уже используется сотрудником.');
            }
            if (isset($owners['parents'][$email])) {
                $addError('email', 'Email уже используется родителем.');
            }
            if (isset($owners['users'][$email]) && (int)$owners['users'][$email] !== $studentId) {
                $addError('email', 'Email уже используется другим учеником.');
            }
        }

        $fields = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email !== '' ? $email : null,
        ];

        if (array_key_exists('birthdate', $data)) {
            $birthdateRaw = trim((string)$data['birthdate']);
            if ($birthdateRaw === '') {
                $fields['birthdate'] = null;
            } else {
                $birthdate = $this->parseBirthdate($birthdateRaw);
                if ($birthdate === null) {
                    $addError('birthdate', 'Неверный формат даты рождения (ожидается ДД.ММ.ГГГГ или ГГГГ-ММ-ДД).');
                } else {
                    $fields['birthdate'] = $birthdate;
                }
            }
        } elseif ($action === 'create') {
            $fields['birthdate'] = null;
        }

        if (array_key_exists('phone_number', $data)) {
            $phone = trim((string)$data['phone_number']);
            if (mb_strlen($phone, 'UTF-8') > 255) {
                $addError('phone_number', 'Телефон не должен превышать 255 символов.');
            } else {
                $fields['phone_number'] = $phone !== '' ? $phone : null;
            }
        } elseif ($action === 'create') {
            $fields['phone_number'] = null;
        }

        if (array_key_exists('contract', $data)) {
            $contract = trim((string)$data['contract']);
            if (mb_strlen($contract, 'UTF-8') > 255) {
                $addError('contract', 'Договор не должен превышать 255 символов.');
            } elseif ($contract !== '' || $action === 'create') {
                $fields['contract'] = $contract !== '' ? $contract : Users::DEFAULT_CONTRACT;
            }
        } elseif ($action === 'create') {
            $fields['contract'] = Users::DEFAULT_CONTRACT;
        }

        if (array_key_exists('status', $data)) {
            $status = trim((string)$data['status']);
            if (mb_strlen($status, 'UTF-8') > 255) {
                $addError('status', 'Статус не должен превышать 255 символов.');
            } elseif ($status !== '' || $action === 'create') {
                $fields['status'] = $status !== '' ? $status : Users::DEFAULT_STATUS;
            }
        } elseif ($action === 'create') {
            $fields['status'] = Users::DEFAULT_STATUS;
        }

        if (array_key_exists('full_name_of_parents', $data)) {
            $fullNameOfParents = trim((string)$data['full_name_of_parents']);
            if (mb_strlen($fullNameOfParents, 'UTF-8') > 255) {
                $addError('full_name_of_parents', 'ФИО родителей не должно превышать 255 символов.');
            } else {
                $fields['full_name_of_parents'] = $fullNameOfParents !== '' ? $fullNameOfParents : null;
            }
        }

        $rawGroupId = $this->normalizeIntegerValue((string)($data['group_id'] ?? ''));
        $rawGroupName = trim((string)($data['group_name'] ?? ''));
        $resolvedGroupId = null;
        $resolvedGroupName = null;
        if ($rawGroupId !== '' && (!ctype_digit($rawGroupId) || (int)$rawGroupId < 0)) {
            $addError('group_id', 'Некорректный идентификатор группы.');
        } elseif ($rawGroupId !== '' && (int)$rawGroupId > 0) {
            $gid = (int)$rawGroupId;
            if (!isset($context['groups_by_id'][$gid])) {
                $addError('group_id', 'Группа с id ' . $gid . ' не найдена.');
            } else {
                $resolvedGroupId = $gid;
                $resolvedGroupName = $context['groups_by_id'][$gid]['name'];
                if ($rawGroupName !== '') {
                    $nameKey = mb_strtolower($rawGroupName, 'UTF-8');
                    $nameId = $context['groups_by_name'][$nameKey] ?? null;
                    if ($nameId === null) {
                        $addError('group_name', 'Группа «' . $rawGroupName . '» не найдена.');
                    } elseif ((int)$nameId !== $gid) {
                        $addError('group_name', 'group_id и group_name указывают на разные группы.');
                    }
                }
            }
        } elseif ($rawGroupName !== '') {
            $nameKey = mb_strtolower($rawGroupName, 'UTF-8');
            $nameId = $context['groups_by_name'][$nameKey] ?? null;
            if ($nameId === null) {
                $addError('group_name', 'Группа «' . $rawGroupName . '» не найдена.');
            } else {
                $resolvedGroupId = (int)$nameId;
                $resolvedGroupName = $context['groups_by_id'][$resolvedGroupId]['name'] ?? $rawGroupName;
            }
        }

        $providedPassword = (string)($data['password'] ?? '');
        $generatePassword = false;
        $mustChange = 0;
        if ($providedPassword !== '') {
            // Единая политика пароля (PasswordStrengthValidator): длина и буквы с цифрами.
            $passwordError = null;
            if (!(new PasswordStrengthValidator())->validate($providedPassword, $passwordError)) {
                $addError('password', (string)$passwordError);
            }
            if (array_key_exists('must_change', $data)) {
                $mustChange = $this->toBool($data['must_change']) ? 1 : 0;
            }
        } elseif ($action === 'create') {
            $generatePassword = true;
            $mustChange = array_key_exists('must_change', $data)
                ? ($this->toBool($data['must_change']) ? 1 : 0)
                : 1;
        }

        if ($rowErrors !== []) {
            $errors[] = [
                'row' => $rowNo,
                'message' => implode(' ', $rowErrors),
                'fields' => $fieldErrors,
            ];
            return null;
        }

        return [
            'action' => $action,
            'row' => $rowNo,
            'user' => $existing,
            'user_id' => $existing instanceof Users ? (int)$existing->id : null,
            'fields' => $fields,
            'group_id' => $resolvedGroupId,
            'group_name' => $resolvedGroupName,
            'password' => $providedPassword !== '' ? $providedPassword : null,
            'generate_password' => $generatePassword,
            'must_change' => $mustChange,
        ];
    }

    private function assignStudentFields(Users $student, array $fields): void
    {
        foreach (['first_name', 'last_name', 'email', 'birthdate', 'phone_number', 'contract', 'status', 'full_name_of_parents'] as $field) {
            if (array_key_exists($field, $fields)) {
                $student->setAttribute($field, $fields[$field]);
            }
        }
    }

    private function syncActiveMembership(Users $student, int $groupId, string $now): void
    {
        $activeMemberships = StudentGroupMembership::find()
            ->where([
                'student_id' => (int)$student->id,
                'status' => StudentGroupMembership::STATUS_ACTIVE,
                'left_at' => null,
            ])
            ->all();
        foreach ($activeMemberships as $membership) {
            if ((int)$membership->group_id === $groupId) {
                return;
            }
        }
        foreach ($activeMemberships as $membership) {
            $membership->status = StudentGroupMembership::STATUS_TRANSFERRED;
            $membership->left_at = $now;
            if (!$membership->save(false)) {
                throw new RuntimeException('Не удалось завершить предыдущее членство ученика.');
            }
        }
        $membership = new StudentGroupMembership([
            'student_id' => (int)$student->id,
            'group_id' => $groupId,
            'joined_at' => $now,
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        if (!$membership->save()) {
            throw new RuntimeException('Не удалось назначить ученика в группу: ' . $this->firstError($membership));
        }
    }

    private function loadEmailOwners(array $emails): array
    {
        $owners = [
            'users' => [],
            'admins' => [],
            'parents' => [],
        ];
        if ($emails === []) {
            return $owners;
        }

        $sources = [
            'users' => Users::tableName(),
            'admins' => Admins::tableName(),
            'parents' => Parents::tableName(),
        ];
        foreach ($sources as $key => $table) {
            $rows = (new Query())
                ->select(['id', 'email', 'email_normalized'])
                ->from($table)
                ->where(['or', ['email' => $emails], ['email_normalized' => $emails]])
                ->all();
            foreach ($rows as $row) {
                foreach (['email', 'email_normalized'] as $column) {
                    $value = mb_strtolower(trim((string)($row[$column] ?? '')), 'UTF-8');
                    if ($value !== '') {
                        $owners[$key][$value] = (int)$row['id'];
                    }
                }
            }
        }

        return $owners;
    }

    private function resolveExportFormat(array $filters): array
    {
        $raw = $filters['format'] ?? $filters['fmt'] ?? 'csv';
        $format = is_scalar($raw) ? mb_strtolower(trim((string)$raw), 'UTF-8') : '';
        if ($format === '') {
            $format = 'csv';
        }
        if (!in_array($format, ['csv', 'xlsx'], true)) {
            return [
                'format' => null,
                'error' => 'Неподдерживаемый формат экспорта. Допустимо: csv, xlsx.',
            ];
        }

        return ['format' => $format, 'error' => null];
    }

    private function parseContent(string $content, array $input = [], ?string $filename = null): array
    {
        if ($this->looksLikeXlsx($content, $input, $filename)) {
            return $this->parseXlsx($content);
        }

        return $this->parseCsv($content);
    }

    private function looksLikeXlsx(string $content, array $input, ?string $filename): bool
    {
        $formatRaw = $input['format'] ?? $input['fmt'] ?? $input['file_format'] ?? '';
        $format = is_scalar($formatRaw) ? mb_strtolower(trim((string)$formatRaw), 'UTF-8') : '';
        if (in_array($format, ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], true)) {
            return true;
        }
        $nameRaw = $input['filename'] ?? $input['file_name'] ?? $input['original_filename'] ?? $filename ?? '';
        $name = is_scalar($nameRaw) ? trim((string)$nameRaw) : '';
        if ($name !== '' && preg_match('/\.xlsx$/i', $name)) {
            return true;
        }

        return strncmp($content, "PK\x03\x04", 4) === 0;
    }

    private function parseXlsx(string $content): array
    {
        try {
            $parsed = (new XlsxService())->parseWithHeaders($content);
        } catch (RuntimeException $exception) {
            return $this->fail($exception->getMessage(), 422, 'validation_error');
        }

        $headers = [];
        $columnMap = [];
        foreach ($parsed['headers'] as $rawHeader) {
            $rawHeader = (string)$rawHeader;
            $header = $this->normalizeHeader($rawHeader);
            if ($header === '') {
                continue;
            }
            if (in_array($header, $headers, true)) {
                return $this->fail('Повторяющийся заголовок колонки: ' . $header . '.', 422, 'validation_error');
            }
            $headers[] = $header;
            $columnMap[$rawHeader] = $header;
        }
        if ($headers === []) {
            return $this->fail('XLSX-файл не содержит корректных заголовков.', 422, 'validation_error');
        }

        $rows = [];
        foreach ($parsed['rows'] as $index => $rawRow) {
            $data = [];
            $hasValue = false;
            foreach ($columnMap as $rawHeader => $header) {
                $value = array_key_exists($rawHeader, $rawRow) ? trim((string)($rawRow[$rawHeader] ?? '')) : '';
                $data[$header] = $value;
                if ($value !== '') {
                    $hasValue = true;
                }
            }
            if (!$hasValue) {
                continue;
            }
            $rows[] = [
                'row' => $index + 2,
                'data' => $data,
            ];
        }

        return [
            'success' => true,
            'headers' => $headers,
            'rows' => $rows,
            'format' => 'xlsx',
        ];
    }

    private function normalizeIntegerValue(string $value): string
    {
        $value = trim($value);
        if ($value !== '' && preg_match('/^([0-9]+)\.0+$/', $value, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    private function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (trim($content) === '') {
            return $this->fail('CSV-файл пуст.', 422, 'validation_error');
        }
        $lines = preg_split('/\r\n|\n|\r/', $content);
        $firstLine = is_array($lines) ? (string)($lines[0] ?? '') : '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return $this->fail('Не удалось прочитать CSV-файл.', 422, 'validation_error');
        }
        fwrite($stream, $content);
        rewind($stream);

        $headerRow = fgetcsv($stream, 0, $delimiter, '"', '');
        if ($headerRow === false || $headerRow === [null]) {
            fclose($stream);
            return $this->fail('CSV-файл не содержит заголовки.', 422, 'validation_error');
        }

        $headersByIndex = [];
        $headers = [];
        foreach ($headerRow as $index => $header) {
            $normalized = $this->normalizeHeader((string)$header);
            if ($normalized === '') {
                continue;
            }
            if (in_array($normalized, $headers, true)) {
                fclose($stream);
                return $this->fail('Повторяющийся заголовок колонки: ' . $normalized . '.', 422, 'validation_error');
            }
            $headersByIndex[(int)$index] = $normalized;
            $headers[] = $normalized;
        }
        if ($headers === []) {
            fclose($stream);
            return $this->fail('CSV-файл не содержит корректных заголовков.', 422, 'validation_error');
        }

        $rows = [];
        $lineNo = 1;
        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $lineNo++;
            $data = [];
            $hasValue = false;
            foreach ($headersByIndex as $index => $header) {
                $value = isset($cells[$index]) ? trim((string)$cells[$index]) : '';
                $data[$header] = $value;
                if ($value !== '') {
                    $hasValue = true;
                }
            }
            if (!$hasValue) {
                continue;
            }
            $rows[] = [
                'row' => $lineNo,
                'data' => $data,
            ];
        }
        fclose($stream);

        return [
            'success' => true,
            'headers' => $headers,
            'rows' => $rows,
            'format' => 'csv',
        ];
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $header = mb_strtolower(trim($header), 'UTF-8');
        $header = str_replace([' ', '-'], '_', $header);
        $map = [
            'firstname' => 'first_name',
            'lastname' => 'last_name',
            'first' => 'first_name',
            'last' => 'last_name',
            'имя' => 'first_name',
            'фамилия' => 'last_name',
            'birthday' => 'birthdate',
            'birth_date' => 'birthdate',
            'дата_рождения' => 'birthdate',
            'день_рождения' => 'birthdate',
            'phone' => 'phone_number',
            'телефон' => 'phone_number',
            'group' => 'group_name',
            'группа' => 'group_name',
            'договор' => 'contract',
            'статус' => 'status',
            'почта' => 'email',
            'эл_почта' => 'email',
            'название' => 'name',
            'название_группы' => 'name',
        ];

        return $map[$header] ?? $header;
    }

    private function normalizeRow(array $row): array
    {
        $normalized = [];
        foreach ($row as $key => $value) {
            if (!is_string($key) && !is_int($key)) {
                continue;
            }
            $header = $this->normalizeHeader((string)$key);
            if ($header === '' || is_array($value) || is_object($value)) {
                continue;
            }
            $normalized[$header] = trim((string)($value ?? ''));
        }

        return $normalized;
    }

    private function extractRows(array $input): array
    {
        foreach (['rows', 'students', 'groups', 'items'] as $key) {
            if (isset($input[$key]) && is_array($input[$key])) {
                return array_values($input[$key]);
            }
        }
        if ($input !== [] && array_is_list($input)) {
            return $input;
        }

        return [];
    }

    private function isEmptyRow(array $data): bool
    {
        foreach ($data as $value) {
            if (trim((string)$value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseBirthdate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $formats = ['!Y-m-d', '!d.m.Y', '!d/m/Y', '!Y/m/d', '!d-m-Y', '!m/d/Y', '!Ymd'];
        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            $hasErrors = is_array($errors)
                && ((int)($errors['warning_count'] ?? 0) > 0 || (int)($errors['error_count'] ?? 0) > 0);
            if ($date instanceof DateTimeImmutable && !$hasErrors) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function parseIdFilter(mixed $value, string $field): array
    {
        if ($value === null || trim((string)$value) === '' || (string)$value === '0') {
            return ['value' => null, 'error' => null];
        }
        $trimmed = trim((string)$value);
        if (!ctype_digit($trimmed) || (int)$trimmed <= 0) {
            return ['value' => null, 'error' => 'Некорректный параметр ' . $field . '.'];
        }

        return ['value' => (int)$trimmed, 'error' => null];
    }

    private function allowedGroupIds(Admins $actor): ?array
    {
        if ($actor->isAdmin()) {
            return null;
        }

        // Единый хелпер скоупинга групп — AdminGroup::groupIdsForAdmin (без inline-дубля).
        return AdminGroup::groupIdsForAdmin((int)$actor->id);
    }

    private function isAdmin(Admins $actor): bool
    {
        return $actor->isAdmin();
    }

    private function generateStrongPassword(): string
    {
        $class = 'backend\\services\\auth\\PasswordGenerator';
        if (class_exists($class)) {
            try {
                $reflection = new \ReflectionClass($class);
                foreach (['generate', 'generatePassword', 'strong'] as $method) {
                    if (!$reflection->hasMethod($method)) {
                        continue;
                    }
                    $methodReflection = $reflection->getMethod($method);
                    if (!$methodReflection->isPublic() || $methodReflection->getNumberOfRequiredParameters() > 0) {
                        continue;
                    }
                    $candidate = null;
                    if ($methodReflection->isStatic()) {
                        $candidate = $class::$method();
                    } else {
                        $constructor = $reflection->getConstructor();
                        if ($constructor === null || $constructor->getNumberOfRequiredParameters() === 0) {
                            $candidate = (new $class())->$method();
                        }
                    }
                    if (is_string($candidate) && strlen($candidate) >= 8) {
                        return $candidate;
                    }
                }
            } catch (Throwable $exception) {
            }
        }

        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $all = $lower . $upper . $digits . '-_';
        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];
        for ($i = 0; $i < 12; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return 'Kb1-' . implode('', $chars);
    }

    private function buildCsv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Не удалось сформировать CSV.');
        }
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $row) {
            // Имена учеников задаёт сам ученик: экранируем формулы для Excel/Sheets.
            fputcsv($stream, array_map([CsvValueSanitizer::class, 'sanitize'], $row), ',', '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF" . ($csv === false ? '' : $csv);
    }

    private function firstError(\yii\base\Model $model): string
    {
        $errors = $model->getErrors();
        foreach ($errors as $messages) {
            if (is_array($messages) && isset($messages[0])) {
                return (string)$messages[0];
            }
        }

        return 'проверьте данные.';
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value === 1;
        }

        return in_array(mb_strtolower(trim((string)$value), 'UTF-8'), ['1', 'true', 'yes', 'on'], true);
    }

    private function fail(string $message, int $status = 422, string $code = 'validation_error', array $errors = []): array
    {
        $result = [
            'success' => false,
            'status' => $status,
            'code' => $code,
            'message' => $message,
        ];
        if ($errors !== []) {
            $result['errors'] = $errors;
        }

        return $result;
    }
}
