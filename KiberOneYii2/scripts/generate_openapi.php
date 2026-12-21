<?php
/**
 * Generates OpenAPI 3.0.3 specification from backend URL rules.
 *
 * Usage: php KiberOneYii2/scripts/generate_openapi.php
 * Output: KiberOneYii2/backend/web/openapi.yaml
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$mainConfigPath = $root . '/backend/config/main.php';
$outputPath = $root . '/backend/web/openapi.yaml';

$main = file_get_contents($mainConfigPath);
if (!is_string($main)) {
    fwrite(STDERR, "Cannot read {$mainConfigPath}\n");
    exit(1);
}

preg_match_all(
    "/'((?:GET|POST|PUT|PATCH|DELETE|OPTIONS)\\s+api\\/v1\\/[^']*)'\\s*=>\\s*'([^']+)'/",
    $main,
    $matches,
    PREG_SET_ORDER
);

$operations = [];
foreach ($matches as $match) {
    [$method, $pattern] = preg_split('/\s+/', $match[1], 2);
    $method = strtoupper($method);
    if ($method === 'OPTIONS') {
        continue;
    }

    $path = preg_replace('#^api/v1#', '', $pattern);
    $path = preg_replace('/<([a-zA-Z_][a-zA-Z0-9_]*)(?::[^>]+)?>/', '{$1}', $path);
    if (str_contains($path, '{path}')) {
        continue;
    }

    $operations[] = [
        'method' => $method,
        'path' => $path,
        'pattern' => $pattern,
        'target' => $match[2],
    ];
}

usort($operations, static function (array $a, array $b): int {
    return [$a['path'], $a['method']] <=> [$b['path'], $b['method']];
});

$publicTargets = [
    'api/v1/health/index' => true,
    'api/v1/open-api/index' => true,
    'api/v1/auth/login' => true,
    'api/v1/auth/link-login' => true,
    'api/v1/auth/restore-password' => true,
    'api/v1/auth/confirm-password-reset' => true,
    'api/v1/parent/registration/captcha' => true,
    'api/v1/parent/registration/find-child' => true,
    'api/v1/parent/registration/register' => true,
    'api/v1/media/download' => true,
];

$adminOnlyTargets = [
    'api/v1/staff/groups/create' => true,
    'api/v1/staff/groups/update' => true,
    'api/v1/staff/groups/delete' => true,
    'api/v1/staff/modules/create' => true,
    'api/v1/staff/modules/update' => true,
    'api/v1/staff/modules/delete' => true,
    'api/v1/staff/users/delete' => true,
    'api/v1/staff/users/role' => true,
    'api/v1/staff/users/groups' => true,
    'api/v1/staff/users/update-staff' => true,
    'api/v1/staff/users/staff-list' => true,
    'api/v1/staff/users/delete-staff' => true,
    'api/v1/staff/users/reset-staff-password' => true,
    'api/v1/staff/users/reset-password' => true,
    'api/v1/staff/users/create-staff' => true,
    'api/v1/staff/users/student-login-link' => true,
    'api/v1/staff/audit-events/index' => true,
    'api/v1/staff/audit-events/view' => true,
    'api/v1/staff/bulk/import-students' => true,
    'api/v1/staff/bulk/import-groups' => true,
    'api/v1/staff/bulk/reset-passwords' => true,
    'api/v1/staff/parents/index' => true,
    'api/v1/staff/parents/view' => true,
    'api/v1/staff/parents/create' => true,
    'api/v1/staff/parents/update' => true,
    'api/v1/staff/parents/delete' => true,
    'api/v1/staff/parents/status' => true,
    'api/v1/staff/parents/students' => true,
    'api/v1/staff/parents/unlink-student' => true,
    'api/v1/staff/trainers/create' => true,
    'api/v1/staff/trainers/update' => true,
    'api/v1/staff/trainers/delete' => true,
];

$adminOrTutorTargets = [
    'api/v1/staff/users/create' => true,
    'api/v1/staff/users/update' => true,
    'api/v1/staff/users/transfer' => true,
    'api/v1/staff/users/generate-invite' => true,
    'api/v1/staff/groups/assign-students' => true,
    'api/v1/staff/groups/transfer-student' => true,
    'api/v1/staff/lessons/reschedule' => true,
    'api/v1/staff/lessons/cancel-batch' => true,
    'api/v1/staff/parent-invites/index' => true,
    'api/v1/staff/parent-invites/view' => true,
    'api/v1/staff/parent-invites/revoke' => true,
    'api/v1/staff/parent-invites/delete' => true,
];

$create201Targets = [
    'api/v1/chat/call/create' => true,
    'api/v1/parent/registration/register' => true,
    'api/v1/staff/group-modules/create-lesson' => true,
    'api/v1/staff/groups/create' => true,
    'api/v1/staff/groups/create-lesson' => true,
    'api/v1/staff/homework/create' => true,
    'api/v1/staff/lessons/create' => true,
    'api/v1/staff/modules/create' => true,
    'api/v1/staff/tasks/create' => true,
    'api/v1/staff/users/create' => true,
    'api/v1/staff/users/generate-invite' => true,
    'api/v1/staff/users/create-staff' => true,
    'api/v1/staff/users/student-login-link' => true,
    'api/v1/staff/parents/create' => true,
    'api/v1/staff/trainers/create' => true,
    'api/v1/staff/trainer-notes/create' => true,
];

/**
 * @return array{actor: string, roles: string[], scope: string, description: string}
 */
function accessMeta(string $target, string $path, string $method, array $publicTargets, array $adminOnlyTargets, array $adminOrTutorTargets): array
{
    if (isset($publicTargets[$target])) {
        return [
            'actor' => 'guest',
            'roles' => ['guest'],
            'scope' => 'public',
            'description' => 'Публичный endpoint, авторизация не требуется.',
        ];
    }

    if (str_starts_with($target, 'api/v1/staff/')) {
        if (isset($adminOnlyTargets[$target])) {
            return [
                'actor' => 'staff',
                'roles' => ['staff:superadmin', 'staff:admin'],
                'scope' => 'admin',
                'description' => 'Только суперадмин/администратор. Остальные роли сотрудников получают 403.',
            ];
        }
        if (isset($adminOrTutorTargets[$target])) {
            return [
                'actor' => 'staff',
                'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor'],
                'scope' => 'admin-or-tutor',
                'description' => 'Суперадмин/администратор — без ограничения; тьютор — только в рамках закреплённых групп; помощник получает 403.',
            ];
        }
        return [
            'actor' => 'staff',
            'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor', 'staff:assistant'],
            'scope' => 'staff',
            'description' => 'Доступно сотрудникам с доменной ролью (superadmin/admin/tutor/assistant). Для тьютора и помощника данные ограничены закреплёнными группами (admin_group).',
        ];
    }

    if (str_starts_with($target, 'api/v1/student/')) {
        return [
            'actor' => 'student',
            'roles' => ['student'],
            'scope' => 'self',
            'description' => 'Только ученик; доступ строго к собственным данным (actor_id из сессии).',
        ];
    }

    if (str_starts_with($target, 'api/v1/parent/')) {
        if (str_starts_with($target, 'api/v1/parent/registration/')) {
            return [
                'actor' => 'guest',
                'roles' => ['guest'],
                'scope' => 'public',
                'description' => 'Публичный endpoint регистрации родителя.',
            ];
        }
        return [
            'actor' => 'parent',
            'roles' => ['parent:approved'],
            'scope' => 'own-children',
            'description' => 'Только подтверждённый родитель (status=active/approved); доступ только к своим детям через parent_student.',
        ];
    }

    if (str_starts_with($target, 'api/v1/chat/')) {
        return [
            'actor' => 'authenticated',
            'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor', 'staff:assistant', 'student'],
            'scope' => 'chat-participant',
            'description' => 'Сотрудник или ученик в контексте чата; родитель не поддерживается (422 chat_context_required). Доступ ограничен участием в чате.',
        ];
    }

    if (str_starts_with($target, 'api/v1/mafia/')) {
        return [
            'actor' => 'authenticated',
            'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor', 'staff:assistant', 'student'],
            'scope' => 'group',
            'description' => 'Сотрудник в доступной ему группе или ученик в текущей группе. Управление партией доступно ведущему; роли и ночные решения фильтруются по актору.',
        ];
    }

    if (str_starts_with($target, 'api/v1/cps-results/')) {
        return [
            'actor' => 'authenticated',
            'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor', 'staff:assistant', 'student'],
            'scope' => 'self',
            'description' => 'История теста скорости кликов текущего ученика или сотрудника.',
        ];
    }

    if (str_starts_with($target, 'api/v1/auth/')) {
        return [
            'actor' => 'authenticated',
            'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor', 'staff:assistant', 'student', 'parent:approved'],
            'scope' => 'self',
            'description' => 'Требуется активная сессия; действия выполняются только для текущего актора.',
        ];
    }

    if (str_starts_with($target, 'api/v1/notifications/')
        || str_starts_with($target, 'api/v1/settings/')
        || str_starts_with($target, 'api/v1/media/')
    ) {
        return [
            'actor' => 'authenticated',
            'roles' => ['staff:superadmin', 'staff:admin', 'staff:tutor', 'staff:assistant', 'student', 'parent:approved'],
            'scope' => 'self',
            'description' => 'Требуется аутентификация; данные ограничены текущим актором.',
        ];
    }

    return [
        'actor' => 'authenticated',
        'roles' => ['authenticated'],
        'scope' => 'self',
        'description' => 'Требуется аутентификация.',
    ];
}

function tagFor(string $target, string $path): string
{
    if (str_starts_with($target, 'api/v1/auth/')) return 'Auth';
    if (str_starts_with($target, 'api/v1/health/')) return 'Health';
    if (str_starts_with($target, 'api/v1/student/')) return 'Student';
    if (str_starts_with($target, 'api/v1/parent/')) return 'Parent';
    if (str_starts_with($target, 'api/v1/settings/')) return 'Settings';
    if (str_starts_with($target, 'api/v1/notifications/')) return 'Notifications';
    if (str_starts_with($target, 'api/v1/media/')) return 'Media';
    if (str_starts_with($target, 'api/v1/mafia/')) return 'Mafia';
    if (str_starts_with($target, 'api/v1/cps-results/')) return 'CPS';
    if (str_starts_with($target, 'api/v1/chat/') || str_starts_with($path, '/chats') || str_starts_with($path, '/chat-users') || str_starts_with($path, '/chat-') || str_starts_with($path, '/presence')) return 'Chat';

    if (str_starts_with($target, 'api/v1/staff/')) {
        $rest = substr($target, strlen('api/v1/staff/'));
        $resource = explode('/', $rest)[0];
        return match ($resource) {
            'groups' => 'Staff: Groups',
            'group-modules' => 'Staff: Group Modules',
            'modules' => 'Staff: Modules',
            'lessons' => 'Staff: Lessons',
            'users' => 'Staff: Users',
            'tasks' => 'Staff: Tasks',
            'attendance' => 'Staff: Attendance',
            'homework' => 'Staff: Homework',
            'profile' => 'Staff: Profile',
            'two-factor' => 'Staff: Two-Factor',
            'notifications' => 'Staff: Notifications',
            'reports' => 'Staff: Reports',
            'bulk' => 'Staff: Bulk',
            'audit-events' => 'Staff: Audit',
            'search' => 'Staff: Search',
            default => 'Staff: General',
        };
    }

    return 'API';
}

function makeOperationId(string $method, string $path, array &$used): string
{
    $parts = preg_split('#[/{}]+#', trim($path, '/'));
    $parts = array_values(array_filter($parts, static fn(string $p): bool => $p !== ''));
    $camel = '';
    foreach ($parts as $part) {
        $words = preg_split('/[^a-zA-Z0-9]+/', $part, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            $camel .= ucfirst(strtolower($word));
        }
    }
    $methodPart = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $method));
    $id = $methodPart . ($camel !== '' ? $camel : 'Root');
    $id = preg_replace('/[^a-zA-Z0-9_]/', '', $id);
    if ($id === '' || !preg_match('/^[a-zA-Z]/', $id)) {
        $id = 'op' . ucfirst($id);
    }
    $base = $id;
    $i = 2;
    while (isset($used[$id])) {
        $id = $base . '_' . $i++;
    }
    $used[$id] = true;
    return $id;
}

function humanizeTarget(string $target): string
{
    $target = preg_replace('#^api/v1/#', '', $target);
    $parts = explode('/', $target);
    $action = array_pop($parts);
    $resource = implode('/', $parts);
    return "{$resource}: {$action}";
}

$summaries = [
    'GET /health' => 'Проверка работоспособности API и БД',
    'GET /openapi.yaml' => 'Спецификация OpenAPI 3.0.3 (YAML)',
    'POST /auth/login' => 'Вход в систему (staff/student/parent)',
    'POST /auth/link-login' => 'Вход ученика по одноразовой ссылке',
    'POST /auth/logout' => 'Выход из текущей сессии',
    'POST /auth/logout-all' => 'Завершить все сессии аккаунта',
    'GET /auth/me' => 'Профиль текущего аккаунта и роли',
    'GET /mafia' => 'Состояние игры Мафия в текущей учебной группе',
    'POST /mafia/action' => 'Создать лобби, подтвердить готовность, голосовать или управлять фазой игры',
    'GET /cps-results' => 'История попыток и личные рекорды CPS',
    'POST /cps-results' => 'Сохранить результат теста скорости кликов',
    'DELETE /cps-results/{id}' => 'Удалить собственный результат CPS',
    'DELETE /cps-results' => 'Очистить собственную историю CPS',
    'GET /auth/sessions' => 'Список активных сессий',
    'DELETE /auth/sessions/{id}' => 'Отозвать сессию по ID',
    'POST /auth/sessions/revoke-others' => 'Отозвать все сессии кроме текущей',
    'POST /auth/restore-password' => 'Запрос восстановления пароля',
    'POST /auth/password-reset/confirm' => 'Подтверждение восстановления пароля',
    'POST /staff/tasks/birthdays' => 'Дни рождения учеников за диапазон дат',
    'GET /staff/tasks/birthdays' => 'Дни рождения учеников за диапазон дат',
    'GET /staff/tasks' => 'Загрузить задачи и заметки сотрудника',
    'POST /staff/tasks/load' => 'Загрузить задачи и заметки сотрудника',
    'POST /staff/tasks' => 'Создать задачу или заметку',
    'POST /staff/tasks/update' => 'Обновить задачу или заметку',
    'POST /staff/tasks/{id}/update' => 'Обновить задачу или заметку',
    'PATCH /staff/tasks/{id}' => 'Обновить задачу или заметку',
    'DELETE /staff/tasks/delete' => 'Удалить задачу или заметку',
    'DELETE /staff/tasks/{id}' => 'Удалить задачу или заметку',
    'GET /staff/groups' => 'Список групп (с учётом области видимости)',
    'POST /staff/groups' => 'Создать группу',
    'PATCH /staff/groups/{id}' => 'Обновить группу',
    'POST /staff/groups/{id}/update' => 'Обновить группу',
    'DELETE /staff/groups/{id}' => 'Удалить группу',
    'POST /staff/groups/assign-students' => 'Назначить учеников в группу',
    'POST /staff/groups/transfer-student' => 'Перевести ученика в другую группу',
    'GET /staff/groups/{id}/modules' => 'Модули группы',
    'POST /staff/groups/{id}/modules' => 'Назначить модуль группе',
    'GET /staff/groups/{id}/lessons' => 'Занятия группы',
    'POST /staff/groups/{id}/lessons' => 'Создать занятие для группы',
    'GET /staff/students' => 'Алиас списка учеников',
    'GET /staff/users' => 'Список учеников',
    'POST /staff/students' => 'Создать ученика',
    'POST /staff/users' => 'Создать ученика',
    'POST /staff/students/update' => 'Обновить ученика',
    'POST /staff/students/{id}/update' => 'Обновить ученика',
    'PATCH /staff/students/{id}' => 'Обновить ученика',
    'POST /staff/users/update' => 'Обновить ученика',
    'DELETE /staff/students/{id}' => 'Удалить ученика',
    'DELETE /staff/students/delete' => 'Удалить ученика',
    'POST /staff/students/transfer' => 'Перевести ученика',
    'POST /staff/students/{id}/transfer' => 'Перевести ученика',
    'POST /staff/students/generate-invite' => 'Сгенерировать приглашение для родителя',
    'POST /staff/students/login-link' => 'Сгенерировать одноразовую ссылку входа ученика (суперадмин)',
    'POST /staff/users/groups' => 'Обновить группы сотрудника',
    'POST /staff/users/role' => 'Изменить роль сотрудника',
    'GET /staff/users/staff-list' => 'Список сотрудников',
    'GET /staff/users/{id}/profile' => 'Профиль сотрудника',
    'POST /staff/users/update-staff' => 'Обновить сотрудника',
    'DELETE /staff/users/delete-staff' => 'Удалить сотрудника',
    'DELETE /staff/users/{id}' => 'Удалить сотрудника',
    'POST /staff/users/reset-staff-password' => 'Сбросить пароль сотрудника',
    'POST /staff/users/reset-password' => 'Сбросить пароль аккаунта (staff/student/parent)',
    'POST /staff/users/create-staff' => 'Создать сотрудника',
    'GET /staff/parents' => 'Список родителей',
    'POST /staff/parents' => 'Создать родителя',
    'POST /staff/parents/delete' => 'Удалить родителя',
    'GET /staff/parents/{id}' => 'Профиль родителя',
    'PATCH /staff/parents/{id}' => 'Обновить родителя',
    'POST /staff/parents/{id}/update' => 'Обновить родителя',
    'DELETE /staff/parents/{id}' => 'Удалить родителя',
    'POST /staff/parents/{id}/delete' => 'Удалить родителя',
    'POST /staff/parents/{id}/status' => 'Изменить статус родителя',
    'POST /staff/parents/{id}/students' => 'Привязать ученика к родителю',
    'DELETE /staff/parents/{id}/students/{studentId}' => 'Отвязать ученика от родителя',
    'POST /staff/parents/{id}/students/{studentId}/delete' => 'Отвязать ученика от родителя',
    'GET /staff/parent-invites' => 'Список приглашений родителей',
    'GET /staff/parent-invites/{id}' => 'Приглашение родителя',
    'POST /staff/parent-invites/{id}/revoke' => 'Отозвать приглашение родителя',
    'DELETE /staff/parent-invites/{id}' => 'Удалить приглашение родителя',
    'POST /staff/parent-invites/delete' => 'Удалить приглашение родителя',
    'GET /staff/trainers/{id}' => 'Тренажёр по ID',
    'POST /staff/trainers' => 'Создать тренажёр',
    'PATCH /staff/trainers/{id}' => 'Обновить тренажёр',
    'POST /staff/trainers/{id}/update' => 'Обновить тренажёр',
    'DELETE /staff/trainers/{id}' => 'Удалить тренажёр',
    'POST /staff/trainers/delete' => 'Удалить тренажёр',
    'GET /staff/trainer-notes' => 'Список заметок тьютора',
    'POST /staff/trainer-notes' => 'Создать заметку тьютора',
    'PATCH /staff/trainer-notes/{id}' => 'Обновить заметку тьютора',
    'POST /staff/trainer-notes/{id}/update' => 'Обновить заметку тьютора',
    'DELETE /staff/trainer-notes/{id}' => 'Удалить заметку тьютора',
    'POST /staff/trainer-notes/delete' => 'Удалить заметку тьютора',
    'GET /staff/homeworks/{id}' => 'Детали домашнего задания',
    'PATCH /staff/homeworks/{id}' => 'Обновить домашнее задание',
    'POST /staff/homeworks/{id}/update' => 'Обновить домашнее задание',
    'DELETE /staff/homework-submissions/{id}' => 'Удалить ответ на домашнее задание',
    'POST /staff/homework-submissions/{id}/delete' => 'Удалить ответ на домашнее задание',
    'POST /staff/homework-submissions/delete' => 'Удалить ответ на домашнее задание',
    'DELETE /staff/group-modules/{id}' => 'Удалить модуль группы',
    'POST /staff/group-modules/{id}/delete' => 'Удалить модуль группы',
    'POST /staff/group-modules/delete' => 'Удалить модуль группы',
    'DELETE /staff/attendance/{id}' => 'Удалить запись посещаемости',
    'POST /staff/attendance/delete' => 'Удалить запись посещаемости',
    'GET /staff/modules' => 'Список модулей',
    'POST /staff/modules' => 'Создать модуль',
    'POST /staff/modules/update' => 'Обновить модуль',
    'POST /staff/modules/{id}/update' => 'Обновить модуль',
    'PATCH /staff/modules/{id}' => 'Обновить модуль',
    'DELETE /staff/modules/{id}' => 'Удалить модуль',
    'POST /staff/modules/delete' => 'Удалить модуль',
    'GET /staff/lessons' => 'Список занятий',
    'POST /staff/lessons' => 'Создать занятие',
    'GET /staff/lessons/{id}' => 'Детали занятия',
    'PATCH /staff/lessons/{id}' => 'Обновить занятие',
    'POST /staff/lessons/{id}/update' => 'Обновить занятие',
    'DELETE /staff/lessons/{id}' => 'Удалить занятие',
    'GET /staff/lessons/{id}/attendance' => 'Посещаемость занятия',
    'POST /staff/lessons/{id}/attendance' => 'Сохранить посещаемость занятия',
    'PUT /staff/lessons/{id}/attendance' => 'Сохранить посещаемость занятия',
    'POST /staff/lessons/{id}/reschedule' => 'Перенести занятие',
    'PATCH /staff/lessons/{id}/reschedule' => 'Перенести занятие',
    'POST /staff/lessons/reschedule' => 'Перенести занятие',
    'POST /staff/lessons/cancel-batch' => 'Отменить занятия пакетно',
    'GET /staff/attendance' => 'Посещаемость (с учётом области видимости)',
    'POST /staff/attendance' => 'Сохранить посещаемость',
    'GET /staff/attendance/by-date' => 'Посещаемость на дату',
    'POST /staff/attendance/restorative' => 'Сохранить восстановительные отметки',
    'POST /staff/attendance/records' => 'Записи посещаемости группы на дату',
    'POST /staff/attendance/records/select' => 'Записи тренажёра ученика',
    'POST /staff/admin-groups' => 'Связи сотрудник-группа',
    'GET /staff/trainers' => 'Список тренажёров',
    'GET /staff/search' => 'Поиск по данным (с учётом области видимости)',
    'GET /staff/reports' => 'Отчёты (с учётом области видимости)',
    'GET /staff/bulk/students/export' => 'Экспорт учеников (CSV/XLSX)',
    'GET /staff/bulk/groups/export' => 'Экспорт групп (CSV/XLSX)',
    'POST /staff/bulk/students/import' => 'Импорт учеников',
    'POST /staff/bulk/groups/import' => 'Импорт групп',
    'POST /staff/bulk/reset-passwords' => 'Массовый сброс паролей',
    'GET /staff/homeworks' => 'Список домашних заданий',
    'GET /staff/homework' => 'Список домашних заданий',
    'POST /staff/homeworks' => 'Создать домашнее задание',
    'POST /staff/homework' => 'Создать домашнее задание',
    'POST /staff/homeworks/create' => 'Создать домашнее задание',
    'POST /staff/homework/create' => 'Создать домашнее задание',
    'POST /staff/lessons/{id}/homeworks' => 'Создать домашнее задание для занятия',
    'DELETE /staff/homeworks/{id}' => 'Удалить домашнее задание',
    'DELETE /staff/homeworks' => 'Удалить домашнее задание',
    'DELETE /staff/homework/{id}' => 'Удалить домашнее задание',
    'DELETE /staff/homework' => 'Удалить домашнее задание',
    'DELETE /staff/homeworks/delete' => 'Удалить домашнее задание',
    'DELETE /staff/homework/delete' => 'Удалить домашнее задание',
    'POST /staff/homeworks/delete' => 'Удалить домашнее задание',
    'POST /staff/homework/delete' => 'Удалить домашнее задание',
    'GET /staff/homeworks/{id}/submissions' => 'Решения домашнего задания',
    'GET /staff/homework/{id}/submissions' => 'Решения домашнего задания',
    'GET /staff/homeworks/submissions' => 'Решения домашнего задания',
    'GET /staff/homework/submissions' => 'Решения домашнего задания',
    'POST /staff/homeworks/submissions/grade' => 'Оценить решение',
    'POST /staff/homework/submissions/grade' => 'Оценить решение',
    'POST /staff/homeworks/grade' => 'Оценить решение',
    'POST /staff/homework/grade' => 'Оценить решение',
    'POST /staff/homework-submissions/{id}/grade' => 'Оценить решение',
    'PATCH /staff/homework-submissions/{id}' => 'Оценить решение',
    'POST /staff/homework-submissions/{id}' => 'Оценить решение',
    'GET /staff/notifications' => 'Уведомления сотрудника',
    'POST /staff/notifications/read' => 'Отметить уведомления прочитанными',
    'GET /staff/audit-events' => 'Журнал аудита',
    'GET /staff/audit-events/{id}' => 'Событие журнала аудита',
    'POST /staff/me/update' => 'Обновить свой профиль сотрудника',
    'POST /staff/me/avatar' => 'Обновить аватар сотрудника',
    'POST /staff/me/password' => 'Сменить свой пароль сотрудника',
    'POST /staff/me/email-confirmation' => 'Запросить код смены email',
    'POST /staff/me/email' => 'Подтвердить смену email',
    'GET /staff/me/settings' => 'Получить настройки сотрудника',
    'POST /staff/me/settings' => 'Сохранить настройки сотрудника',
    'GET /me/settings' => 'Получить настройки текущего аккаунта',
    'POST /me/settings' => 'Сохранить настройки текущего аккаунта',
    'GET /staff/me/2fa/status' => 'Статус 2FA',
    'POST /staff/me/2fa/setup' => 'Настроить 2FA',
    'POST /staff/me/2fa/confirm' => 'Подтвердить 2FA',
    'POST /staff/me/2fa/disable' => 'Отключить 2FA',
    'POST /parents/register' => 'Регистрация родителя',
    'POST /parents/find-child' => 'Поиск ребёнка при регистрации родителя',
    'GET /parents/captcha' => 'Получить капчу для регистрации родителя',
    'GET /parents/me' => 'Профиль родителя',
    'POST /parents/me/update' => 'Обновить собственный профиль родителя',
    'POST /parents/me/avatar' => 'Обновить аватар родителя',
    'POST /parents/me/password' => 'Сменить пароль родителя',
    'POST /parents/me/email-confirmation' => 'Запросить код смены email родителя',
    'POST /parents/me/email' => 'Подтвердить смену email родителя',
    'GET /parents/me/children' => 'Список детей родителя',
    'POST /parents/me/children/attendance' => 'Посещаемость ребёнка',
    'POST /parents/me/children/notes' => 'Заметки тьютора о ребёнке',
    'GET /parents/me/children/homeworks' => 'Домашние задания ребёнка',
    'GET /parents/me/children/{studentId}/homeworks' => 'Домашние задания ребёнка',
    'GET /parents/me/children/progress' => 'Прогресс ребёнка',
    'GET /parents/me/children/{studentId}/progress' => 'Прогресс ребёнка',
    'GET /students/me/homeworks' => 'Домашние задания ученика',
    'POST /students/me/homeworks/submit' => 'Отправить решение домашнего задания',
    'POST /students/me/homework-assignments/{id}/submission' => 'Отправить решение домашнего задания',
    'GET /students/me/progress' => 'Прогресс ученика',
    'GET /students/me/typing-results' => 'Результаты тренажёра печати',
    'POST /students/me/typing-results' => 'Сохранить результат тренажёра печати',
    'DELETE /students/me/typing-results/{id}' => 'Удалить один результат тренажёра печати',
    'DELETE /students/me/typing-results' => 'Очистить результаты тренажёра печати',
    'PATCH /chats/messages/{id}' => 'Редактировать сообщение чата',
    'GET /chats/calls' => 'Получить состояние звонка и сигналы WebRTC',
    'POST /chats/calls' => 'Начать аудио- или видеозвонок',
    'POST /chats/calls/action' => 'Ответить, отклонить, завершить звонок или передать сигнал WebRTC',
    'POST /chats/messages/update' => 'Редактировать сообщение чата',
    'PATCH /chats/{id}' => 'Обновить групповой чат',
    'POST /chats/update' => 'Обновить групповой чат',
    'POST /students/me/update' => 'Обновить профиль ученика',
    'POST /students/me/avatar' => 'Обновить аватар ученика',
    'POST /students/me/password' => 'Сменить пароль ученика',
    'POST /students/me/attendance' => 'Посещаемость ученика',
    'POST /students/me/settings' => 'Сохранить настройки ученика',
    'GET /students/me/settings' => 'Получить настройки ученика',
    'POST /students/me/email-confirmation' => 'Запросить код смены email ученика',
    'POST /students/me/email' => 'Подтвердить смену email ученика',
    'GET /notifications' => 'Уведомления текущего аккаунта',
    'POST /notifications/read' => 'Отметить уведомления прочитанными',
    'GET /media/assets/{id}/download' => 'Скачать медиафайл',
];

$queryParams = [
    'GET /chats/calls' => [
        ['name' => 'client', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$']],
        ['name' => 'call_id', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 0, 'default' => 0], 'description' => '0 — текущий или входящий звонок.'],
        ['name' => 'after', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 0, 'default' => 0], 'description' => 'ID последнего полученного сигнала.'],
    ],
    'GET /staff/tasks/birthdays' => [
        ['name' => 'start_date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Начало диапазона (YYYY-MM-DD или DD.MM.YYYY)'],
        ['name' => 'end_date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Конец диапазона (YYYY-MM-DD или DD.MM.YYYY)'],
    ],
    'GET /staff/attendance/by-date' => [
        ['name' => 'date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Дата занятия'],
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer'], 'description' => 'ID группы'],
    ],
    'GET /staff/lessons' => [
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ['name' => 'group_module_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /staff/search' => [
        ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
        ['name' => 'full', 'in' => 'query', 'schema' => ['type' => 'integer', 'enum' => [0, 1]]],
    ],
    'GET /staff/bulk/students/export' => [
        ['name' => 'format', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['csv', 'xlsx'], 'default' => 'csv']],
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /staff/bulk/groups/export' => [
        ['name' => 'format', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['csv', 'xlsx'], 'default' => 'csv']],
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /staff/audit-events' => [
        ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
        ['name' => 'pageSize', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20]],
        ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string']],
    ],
    'GET /staff/homeworks' => [
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ['name' => 'lesson_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /staff/homework' => [
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ['name' => 'lesson_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /students/me/typing-results' => [
        ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 60]],
    ],
    'GET /mafia' => [
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1], 'description' => 'Группа сотрудника. Для ученика группа определяется по текущему членству.'],
        ['name' => 'list_only', 'in' => 'query', 'schema' => ['type' => 'integer', 'enum' => [0, 1]], 'description' => 'Получить список доступных сотруднику групп.'],
    ],
    'GET /parents/me/children/homeworks' => [
        ['name' => 'student_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /parents/me/children/progress' => [
        ['name' => 'student_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
    ],
    'GET /me/settings' => [
        ['name' => 'scope', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['webapp', 'admin_panel', 'audio_eq', 'notifications', 'privacy'], 'default' => 'webapp']],
    ],
    'GET /students/me/settings' => [
        ['name' => 'scope', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['webapp', 'admin_panel', 'audio_eq', 'notifications', 'privacy'], 'default' => 'webapp']],
    ],
    'GET /staff/me/settings' => [
        ['name' => 'scope', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['webapp', 'admin_panel', 'audio_eq', 'notifications', 'privacy'], 'default' => 'webapp']],
    ],
    'GET /staff/parents' => [
        ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string']],
        ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['pending', 'active', 'blocked', 'rejected']]],
        ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
        ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50]],
    ],
    'GET /staff/parent-invites' => [
        ['name' => 'student_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['active', 'used', 'expired', 'revoked']]],
        ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
        ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50]],
    ],
    'GET /staff/trainer-notes' => [
        ['name' => 'student_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ['name' => 'group_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
        ['name' => 'date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date']],
    ],
];

$requestSchemas = [
    'POST /auth/login' => ['#/components/schemas/LoginRequest', true],
    'POST /auth/link-login' => ['#/components/schemas/LoginLinkRequest', true],
    'POST /staff/students/login-link' => ['#/components/schemas/StudentLoginLinkRequest', true],
    'POST /auth/restore-password' => ['#/components/schemas/RestorePasswordRequest', true],
    'POST /auth/password-reset/confirm' => ['#/components/schemas/PasswordResetConfirmRequest', true],
    'POST /parents/find-child' => ['#/components/schemas/FindChildRequest', true],
    'POST /parents/register' => ['#/components/schemas/ParentRegistrationRequest', true],
    'POST /staff/tasks' => ['#/components/schemas/TaskUpsertRequest', true],
    'POST /staff/tasks/update' => ['#/components/schemas/TaskUpsertRequest', false],
    'PATCH /staff/tasks/{id}' => ['#/components/schemas/TaskUpsertRequest', false],
    'POST /staff/tasks/{id}/update' => ['#/components/schemas/TaskUpsertRequest', false],
    'POST /staff/attendance' => ['#/components/schemas/AttendanceSaveRequest', true],
    'PUT /staff/lessons/{id}/attendance' => ['#/components/schemas/AttendanceSaveRequest', true],
    'POST /staff/lessons/{id}/attendance' => ['#/components/schemas/AttendanceSaveRequest', true],
    'POST /staff/attendance/restorative' => ['#/components/schemas/AttendanceSaveRequest', true],
    'POST /staff/students' => ['#/components/schemas/StudentWriteRequest', true],
    'POST /staff/users' => ['#/components/schemas/StudentWriteRequest', true],
    'POST /staff/students/update' => ['#/components/schemas/StudentWriteRequest', false],
    'POST /staff/students/{id}/update' => ['#/components/schemas/StudentWriteRequest', false],
    'PATCH /staff/students/{id}' => ['#/components/schemas/StudentWriteRequest', false],
    'POST /staff/users/update' => ['#/components/schemas/StudentWriteRequest', false],
    'POST /staff/groups' => ['#/components/schemas/GroupWriteRequest', true],
    'PATCH /staff/groups/{id}' => ['#/components/schemas/GroupWriteRequest', false],
    'POST /staff/groups/{id}/update' => ['#/components/schemas/GroupWriteRequest', false],
    'POST /staff/groups/update' => ['#/components/schemas/GroupWriteRequest', false],
    'POST /students/me/homeworks/submit' => ['#/components/schemas/HomeworkSubmitRequest', true],
    'POST /students/me/homework-assignments/{id}/submission' => ['#/components/schemas/HomeworkSubmitRequest', false],
    'POST /students/me/typing-results' => ['#/components/schemas/TypingResultRequest', true],
    'POST /mafia/action' => ['#/components/schemas/MafiaActionRequest', true],
    'POST /cps-results' => ['#/components/schemas/CpsResultRequest', true],
    'POST /me/settings' => ['#/components/schemas/SettingsSaveRequest', true],
    'POST /students/me/settings' => ['#/components/schemas/SettingsSaveRequest', true],
    'POST /staff/me/settings' => ['#/components/schemas/SettingsSaveRequest', true],
    'POST /staff/users/create-staff' => ['#/components/schemas/StaffCreateRequest', true],
    'PATCH /staff/homeworks/{id}' => ['#/components/schemas/HomeworkUpdateRequest', false],
    'POST /staff/homeworks/{id}/update' => ['#/components/schemas/HomeworkUpdateRequest', false],
    'POST /staff/parents' => ['#/components/schemas/ParentCreateRequest', true],
    'PATCH /staff/parents/{id}' => ['#/components/schemas/ParentUpdateRequest', false],
    'POST /staff/parents/{id}/update' => ['#/components/schemas/ParentUpdateRequest', false],
    'POST /staff/parents/{id}/status' => ['#/components/schemas/ParentStatusRequest', true],
    'POST /staff/parents/{id}/students' => ['#/components/schemas/ParentLinkStudentRequest', true],
    'POST /staff/trainers' => ['#/components/schemas/TrainerWriteRequest', true],
    'PATCH /staff/trainers/{id}' => ['#/components/schemas/TrainerWriteRequest', false],
    'POST /staff/trainers/{id}/update' => ['#/components/schemas/TrainerWriteRequest', false],
    'POST /staff/trainer-notes' => ['#/components/schemas/TrainerNoteWriteRequest', true],
    'PATCH /staff/trainer-notes/{id}' => ['#/components/schemas/TrainerNoteWriteRequest', false],
    'POST /staff/trainer-notes/{id}/update' => ['#/components/schemas/TrainerNoteWriteRequest', false],
    'PATCH /chats/messages/{id}' => ['#/components/schemas/MessageUpdateRequest', true],
    'POST /chats/calls' => ['#/components/schemas/CallStartRequest', true],
    'POST /chats/calls/action' => ['#/components/schemas/CallActionRequest', true],
    'POST /chats/messages/update' => ['#/components/schemas/MessageUpdateRequest', true],
    'PATCH /chats/{id}' => ['#/components/schemas/ChatUpdateRequest', false],
    'POST /chats/update' => ['#/components/schemas/ChatUpdateRequest', false],
];

$successSchemas = [
    'GET /health' => 'HealthResponse',
    'POST /auth/login' => 'LoginResponse',
    'POST /auth/link-login' => 'LoginResponse',
    'GET /auth/me' => 'MeResponse',
    'GET /staff/tasks/birthdays' => 'BirthdayListResponse',
    'GET /staff/tasks' => 'TasksResponse',
    'POST /staff/tasks/load' => 'TasksResponse',
    'GET /staff/groups' => 'GroupsResponse',
    'GET /staff/users' => 'StudentsResponse',
    'GET /staff/students' => 'StudentsResponse',
    'GET /staff/attendance' => 'AttendanceListResponse',
    'GET /staff/attendance/by-date' => 'AttendanceListResponse',
    'GET /students/me/homeworks' => 'HomeworksResponse',
    'GET /students/me/progress' => 'ProgressResponse',
    'GET /parents/me/children/progress' => 'ProgressResponse',
    'GET /parents/me/children/{studentId}/progress' => 'ProgressResponse',
    'GET /staff/lessons/{id}/attendance' => 'LessonAttendanceDetailResponse',
    'GET /staff/audit-events/{id}' => 'AuditEventViewResponse',
    'POST /staff/users/create-staff' => 'StaffCreateResponse',
    'GET /staff/homeworks/{id}' => 'HomeworkDetailResponse',
    'PATCH /staff/homeworks/{id}' => 'HomeworkDetailResponse',
    'POST /staff/homeworks/{id}/update' => 'HomeworkDetailResponse',
    'GET /staff/parents' => 'ParentsListResponse',
    'GET /staff/parents/{id}' => 'ParentDetailResponse',
    'POST /staff/parents' => 'ParentWriteResponse',
    'PATCH /staff/parents/{id}' => 'ParentWriteResponse',
    'POST /staff/parents/{id}/update' => 'ParentWriteResponse',
    'POST /staff/parents/{id}/status' => 'ParentWriteResponse',
    'POST /staff/parents/{id}/students' => 'ParentWriteResponse',
    'GET /staff/parent-invites' => 'ParentInvitesListResponse',
    'GET /staff/parent-invites/{id}' => 'ParentInviteResponse',
    'POST /staff/parent-invites/{id}/revoke' => 'ParentInviteResponse',
    'GET /staff/trainers/{id}' => 'TrainerResponse',
    'POST /staff/trainers' => 'TrainerResponse',
    'PATCH /staff/trainers/{id}' => 'TrainerResponse',
    'POST /staff/trainers/{id}/update' => 'TrainerResponse',
    'GET /staff/trainer-notes' => 'TrainerNotesListResponse',
    'POST /staff/trainer-notes' => 'TrainerNoteResponse',
    'PATCH /staff/trainer-notes/{id}' => 'TrainerNoteResponse',
    'POST /staff/trainer-notes/{id}/update' => 'TrainerNoteResponse',
    'PATCH /chats/messages/{id}' => 'GenericSuccess',
    'GET /chats/calls' => 'CallResponse',
    'POST /chats/calls' => 'CallResponse',
    'POST /chats/calls/action' => 'CallResponse',
    'POST /chats/messages/update' => 'GenericSuccess',
    'PATCH /chats/{id}' => 'GenericSuccess',
    'POST /chats/update' => 'GenericSuccess',
    'GET /cps-results' => 'CpsResultsResponse',
    'POST /cps-results' => 'CpsResultsResponse',
    'DELETE /cps-results/{id}' => 'CpsResultsResponse',
    'DELETE /cps-results' => 'CpsResultsResponse',
];

$rawResponses = [
    'GET /openapi.yaml' => ['application/yaml' => 'Спецификация OpenAPI 3.0.3 в формате YAML'],
    'GET /staff/bulk/students/export' => ['text/csv' => 'CSV-файл экспорта учеников', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX-файл экспорта учеников'],
    'GET /staff/bulk/groups/export' => ['text/csv' => 'CSV-файл экспорта групп', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX-файл экспорта групп'],
    'GET /media/assets/{id}/download' => ['application/octet-stream' => 'Бинарное содержимое медиафайла'],
];

$tagsDescription = [
    'Auth' => 'Аутентификация, сессии и профиль текущего аккаунта',
    'Health' => 'Проверка доступности',
    'Staff: Groups' => 'Группы и состав групп',
    'Staff: Group Modules' => 'Модули, назначенные группам, и их статусы',
    'Staff: Modules' => 'Справочник модулей',
    'Staff: Lessons' => 'Расписание занятий и посещаемость занятий',
    'Staff: Users' => 'Ученики и сотрудники',
    'Staff: Tasks' => 'Задачи, заметки и дни рождения',
    'Staff: Attendance' => 'Посещаемость и восстановительные отметки',
    'Staff: Homework' => 'Домашние задания и решения',
    'Staff: Profile' => 'Собственный профиль сотрудника',
    'Staff: Two-Factor' => 'Двухфакторная аутентификация сотрудника',
    'Staff: Notifications' => 'Уведомления сотрудника',
    'Staff: Reports' => 'Отчёты',
    'Staff: Bulk' => 'Массовые операции (импорт/экспорт/сброс паролей)',
    'Staff: Audit' => 'Журнал аудита',
    'Staff: Search' => 'Глобальный поиск для сотрудников',
    'Staff: General' => 'Прочие staff-эндпоинты',
    'Student' => 'Кабинет ученика',
    'Parent' => 'Кабинет родителя',
    'Chat' => 'Чаты, сообщения, участники, медиа и присутствие',
    'Notifications' => 'Уведомления текущего аккаунта',
    'Settings' => 'Настройки текущего аккаунта',
    'Media' => 'Медиафайлы',
    'CPS' => 'Тест скорости кликов и личные рекорды',
    'API' => 'Документация API',
];

$schemas = [
    'GenericSuccess' => [
        'type' => 'object',
        'required' => ['success', 'data'],
        'properties' => [
            'success' => ['type' => 'boolean', 'enum' => [true]],
            'data' => [
                'description' => 'Полезная нагрузка ответа; структура зависит от endpoint (объект, массив или вложенный data для serviceResult-ответов).',
            ],
        ],
        'additionalProperties' => true,
        'description' => 'Канонический успешный ответ API. Поля из data также дублируются в корне ответа для обратной совместимости.',
    ],
    'ErrorResponse' => [
        'type' => 'object',
        'required' => ['success', 'error'],
        'properties' => [
            'success' => ['type' => 'boolean', 'enum' => [false]],
            'error' => [
                'type' => 'object',
                'required' => ['code', 'message'],
                'properties' => [
                    'code' => ['type' => 'string', 'example' => 'validation_error'],
                    'message' => ['type' => 'string'],
                    'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                    'request_id' => ['type' => 'string', 'nullable' => true],
                ],
            ],
        ],
    ],
    'GenericRequest' => [
        'type' => 'object',
        'additionalProperties' => true,
    ],
    'LoginRequest' => [
        'type' => 'object',
        'required' => ['email', 'password'],
        'properties' => [
            'email' => ['type' => 'string', 'format' => 'email'],
            'password' => ['type' => 'string', 'format' => 'password'],
            'account_type' => ['type' => 'string', 'enum' => ['auto', 'staff', 'student', 'parent'], 'default' => 'auto', 'description' => 'Необязательно; по умолчанию auto.'],
            'totp_code' => ['type' => 'string', 'nullable' => true, 'description' => 'Код 2FA (алиасы: two_factor_code, code, recovery_code).'],
            'two_factor_code' => ['type' => 'string', 'nullable' => true],
            'code' => ['type' => 'string', 'nullable' => true],
            'recovery_code' => ['type' => 'string', 'nullable' => true],
            'challenge_token' => ['type' => 'string', 'nullable' => true, 'description' => 'Токен 2FA-челленджа (алиасы: challengeToken, two_factor_token).'],
            'challengeToken' => ['type' => 'string', 'nullable' => true],
            'two_factor_token' => ['type' => 'string', 'nullable' => true],
            'device_snapshot' => ['type' => 'object', 'nullable' => true, 'additionalProperties' => true],
        ],
    ],
    'LoginLinkRequest' => [
        'type' => 'object',
        'required' => ['token'],
        'properties' => [
            'token' => ['type' => 'string', 'description' => 'Одноразовый токен из ссылки /login-link?token=...'],
            'device_snapshot' => ['type' => 'object', 'nullable' => true, 'additionalProperties' => true],
        ],
    ],
    'StudentLoginLinkRequest' => [
        'type' => 'object',
        'required' => ['student_id'],
        'properties' => [
            'student_id' => ['type' => 'integer', 'minimum' => 1],
        ],
    ],
    'LoginResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'token_type' => ['type' => 'string', 'enum' => ['Bearer']],
                            'token' => ['type' => 'string', 'description' => 'Присутствует при bearer-транспорте'],
                            'expires_at' => ['type' => 'string', 'format' => 'date-time'],
                            'auth_transport' => ['type' => 'string', 'enum' => ['bearer', 'cookie']],
                            'account' => ['$ref' => '#/components/schemas/Account'],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'MeResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'account' => ['$ref' => '#/components/schemas/Account'],
                            'roles' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'subjectStudentId' => ['type' => 'integer', 'nullable' => true],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'Account' => [
        'type' => 'object',
        'required' => ['id', 'email', 'actor_type'],
        'properties' => [
            'id' => ['type' => 'integer'],
            'actor_type' => ['type' => 'string', 'enum' => ['staff', 'student', 'parent']],
            'role' => ['type' => 'string', 'nullable' => true],
            'isSuperAdmin' => ['type' => 'boolean'],
            'first_name' => ['type' => 'string', 'nullable' => true],
            'last_name' => ['type' => 'string', 'nullable' => true],
            'email' => ['type' => 'string', 'format' => 'email'],
            'avatar' => ['type' => 'string', 'nullable' => true],
            'status' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'RestorePasswordRequest' => [
        'type' => 'object',
        'required' => ['email'],
        'properties' => [
            'email' => ['type' => 'string', 'format' => 'email'],
            'account_type' => ['type' => 'string', 'enum' => ['auto', 'staff', 'student', 'parent']],
        ],
    ],
    'PasswordResetConfirmRequest' => [
        'type' => 'object',
        'required' => ['token', 'new_password'],
        'properties' => [
            'token' => ['type' => 'string'],
            'new_password' => ['type' => 'string', 'format' => 'password'],
        ],
    ],
    'FindChildRequest' => [
        'type' => 'object',
        'required' => ['query', 'captcha_token', 'captcha_answer'],
        'properties' => [
            'query' => ['type' => 'string'],
            'captcha_token' => ['type' => 'string', 'description' => 'Токен капчи (алиасы: captchaToken, captcha).'],
            'captchaToken' => ['type' => 'string'],
            'captcha' => ['type' => 'string'],
            'captcha_answer' => ['type' => 'string', 'description' => 'Ответ капчи (алиас: captchaAnswer).'],
            'captchaAnswer' => ['type' => 'string'],
            'website' => ['type' => 'string', 'nullable' => true, 'description' => 'Honeypot-поле; должно быть пустым (алиас: honeypot).'],
            'honeypot' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'ParentRegistrationRequest' => [
        'type' => 'object',
        'required' => ['first_name', 'last_name', 'email', 'password', 'captcha_token', 'captcha_answer'],
        'properties' => [
            'first_name' => ['type' => 'string'],
            'last_name' => ['type' => 'string'],
            'email' => ['type' => 'string', 'format' => 'email'],
            'password' => ['type' => 'string', 'format' => 'password'],
            'phone' => ['type' => 'string', 'nullable' => true],
            'inviteCode' => ['type' => 'string', 'nullable' => true, 'description' => 'Код приглашения (алиас: invite_code).'],
            'invite_code' => ['type' => 'string', 'nullable' => true],
            'childNameHint' => ['type' => 'string', 'nullable' => true, 'description' => 'Подсказка ФИО ребёнка (алиас: child_name_hint).'],
            'child_name_hint' => ['type' => 'string', 'nullable' => true],
            'captcha_token' => ['type' => 'string', 'description' => 'Токен капчи (алиасы: captchaToken, captcha).'],
            'captchaToken' => ['type' => 'string'],
            'captcha' => ['type' => 'string'],
            'captcha_answer' => ['type' => 'string', 'description' => 'Ответ капчи (алиас: captchaAnswer).'],
            'captchaAnswer' => ['type' => 'string'],
            'website' => ['type' => 'string', 'nullable' => true, 'description' => 'Honeypot-поле; должно быть пустым (алиас: honeypot).'],
            'honeypot' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'StaffCreateRequest' => [
        'type' => 'object',
        'required' => ['first_name', 'last_name', 'email', 'role'],
        'properties' => [
            'first_name' => ['type' => 'string'],
            'last_name' => ['type' => 'string'],
            'email' => ['type' => 'string', 'format' => 'email'],
            'role' => ['type' => 'string', 'enum' => ['admin', 'tutor', 'assistant', 'superadmin'], 'description' => 'superadmin только для суперадминистратора.'],
            'password' => ['type' => 'string', 'format' => 'password', 'nullable' => true, 'description' => 'Если не передан, генерируется временный пароль (tempPassword) и must_change=1.'],
            'group_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'nullable' => true],
            'groups' => ['type' => 'array', 'items' => ['type' => 'integer'], 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'HomeworkUpdateRequest' => [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'description' => ['type' => 'string', 'nullable' => true],
            'deadline_at' => ['type' => 'string', 'nullable' => true],
            'lesson_id' => ['type' => 'integer', 'description' => 'Изменение запрещено; допускается только текущее значение.'],
            'attachments' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary']],
            'files' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary']],
        ],
        'additionalProperties' => true,
    ],
    'ParentCreateRequest' => [
        'type' => 'object',
        'required' => ['first_name', 'last_name', 'email'],
        'properties' => [
            'first_name' => ['type' => 'string'],
            'last_name' => ['type' => 'string'],
            'email' => ['type' => 'string', 'format' => 'email'],
            'phone' => ['type' => 'string', 'nullable' => true],
            'password' => ['type' => 'string', 'format' => 'password', 'nullable' => true],
            'status' => ['type' => 'string', 'enum' => ['pending', 'active', 'blocked', 'rejected'], 'default' => 'active'],
        ],
        'additionalProperties' => true,
    ],
    'ParentUpdateRequest' => [
        'type' => 'object',
        'properties' => [
            'first_name' => ['type' => 'string'],
            'last_name' => ['type' => 'string'],
            'email' => ['type' => 'string', 'format' => 'email'],
            'phone' => ['type' => 'string', 'nullable' => true],
            'status' => ['type' => 'string', 'enum' => ['pending', 'active', 'blocked', 'rejected']],
            'password' => ['type' => 'string', 'format' => 'password', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'ParentStatusRequest' => [
        'type' => 'object',
        'properties' => [
            'status' => ['type' => 'string', 'enum' => ['pending', 'active', 'blocked', 'rejected']],
            'approve' => ['type' => 'boolean', 'description' => 'Если true, устанавливает статус active.'],
        ],
        'additionalProperties' => true,
    ],
    'ParentLinkStudentRequest' => [
        'type' => 'object',
        'required' => ['student_id'],
        'properties' => [
            'student_id' => ['type' => 'integer'],
            'relation' => ['type' => 'string', 'enum' => ['мама', 'папа', 'бабушка', 'дедушка', 'опекун']],
        ],
        'additionalProperties' => true,
    ],
    'TrainerWriteRequest' => [
        'type' => 'object',
        'required' => ['name', 'value'],
        'properties' => [
            'name' => ['type' => 'string'],
            'value' => ['type' => 'string'],
            'url' => ['type' => 'string', 'nullable' => true],
            'is_active' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 1],
        ],
        'additionalProperties' => true,
    ],
    'TrainerNoteWriteRequest' => [
        'type' => 'object',
        'required' => ['student_id', 'group_id', 'date'],
        'properties' => [
            'student_id' => ['type' => 'integer'],
            'group_id' => ['type' => 'integer'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'note' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'MessageUpdateRequest' => [
        'type' => 'object',
        'properties' => [
            'content' => ['type' => 'string', 'description' => 'Новый текст/шифротекст сообщения (алиасы: text, encrypted_text).'],
            'text' => ['type' => 'string'],
            'encrypted_text' => ['type' => 'string'],
        ],
        'additionalProperties' => true,
    ],
    'ChatUpdateRequest' => [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string', 'description' => 'Заголовок группового чата (алиас: name).'],
            'name' => ['type' => 'string'],
            'icon' => ['type' => 'string', 'nullable' => true, 'description' => 'URL загруженной иконки или пустая строка для сброса.'],
            'icon_asset_id' => ['type' => 'integer', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'CallStartRequest' => [
        'type' => 'object',
        'required' => ['chat_id', 'kind', 'client'],
        'properties' => [
            'chat_id' => ['type' => 'integer', 'minimum' => 1],
            'kind' => ['type' => 'string', 'enum' => ['audio', 'video']],
            'client' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'],
        ],
    ],
    'CallActionRequest' => [
        'type' => 'object',
        'required' => ['call_id', 'client', 'operation'],
        'properties' => [
            'call_id' => ['type' => 'integer', 'minimum' => 1],
            'client' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'],
            'operation' => ['type' => 'string', 'enum' => ['accept', 'decline', 'end', 'signal']],
            'signal_key' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$', 'description' => 'Обязателен для signal.'],
            'kind' => ['type' => 'string', 'enum' => ['offer', 'answer', 'candidate'], 'description' => 'Обязателен для signal.'],
            'payload' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Обязательный для signal объект SDP или ICE candidate.'],
        ],
    ],
    'CallResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            ['type' => 'object', 'properties' => ['data' => [
                'type' => 'object',
                'required' => ['call', 'signals'],
                'properties' => [
                    'call' => ['type' => 'object', 'nullable' => true, 'properties' => [
                        'id' => ['type' => 'integer'],
                        'chat_id' => ['type' => 'integer'],
                        'peer_id' => ['type' => 'integer'],
                        'direction' => ['type' => 'string', 'enum' => ['incoming', 'outgoing']],
                        'kind' => ['type' => 'string', 'enum' => ['audio', 'video']],
                        'state' => ['type' => 'string', 'enum' => ['ringing', 'accepted', 'declined', 'ended', 'missed']],
                        'owned' => ['type' => 'boolean'],
                    ]],
                    'signals' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => 'integer'],
                        'kind' => ['type' => 'string', 'enum' => ['offer', 'answer', 'candidate']],
                        'payload' => ['type' => 'object', 'additionalProperties' => true],
                    ]]],
                    'ice_servers' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                ],
            ]]],
        ],
    ],
    'TaskUpsertRequest' => [
        'type' => 'object',
        'properties' => [
            'direction' => ['type' => 'string', 'enum' => ['task', 'note', 'happy']],
            'title' => ['type' => 'string'],
            'description' => ['type' => 'string', 'nullable' => true],
            'date' => ['type' => 'string', 'example' => '2026-12-15'],
            'time' => ['type' => 'string', 'nullable' => true, 'example' => '10:00'],
            'deadline' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'Task' => [
        'type' => 'object',
        'properties' => [
            'id' => ['type' => 'integer'],
            'direction' => ['type' => 'string'],
            'title' => ['type' => 'string', 'nullable' => true],
            'description' => ['type' => 'string', 'nullable' => true],
            'date' => ['type' => 'string', 'nullable' => true],
            'time' => ['type' => 'string', 'nullable' => true],
            'deadline' => ['type' => 'string', 'nullable' => true],
            'admin_id' => ['type' => 'integer'],
        ],
        'additionalProperties' => true,
    ],
    'TasksResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Task']],
                            'tasks' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Task']],
                        ],
                    ],
                    'tasks' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Task']],
                ],
            ],
        ],
    ],
    'BirthdayTask' => [
        'type' => 'object',
        'required' => ['direction', 'title', 'description', 'date'],
        'properties' => [
            'direction' => ['type' => 'string', 'enum' => ['happy']],
            'title' => ['type' => 'string', 'enum' => ['happy']],
            'description' => ['type' => 'string', 'description' => 'Имя и фамилия ученика'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'time' => ['type' => 'string', 'nullable' => true],
            'group_name' => ['type' => 'string', 'nullable' => true],
            'user_id' => ['type' => 'integer'],
            'age' => ['type' => 'integer', 'description' => 'Возраст в год события'],
        ],
    ],
    'BirthdayListResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'properties' => ['tasks' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/BirthdayTask']]]],
                    'tasks' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/BirthdayTask']],
                ],
            ],
        ],
    ],
    'Group' => [
        'type' => 'object',
        'properties' => [
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'day' => ['type' => 'string', 'nullable' => true],
            'time' => ['type' => 'string', 'nullable' => true],
            'description' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'GroupsResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Group']],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'StudentWriteRequest' => [
        'type' => 'object',
        'properties' => [
            'first_name' => ['type' => 'string'],
            'last_name' => ['type' => 'string'],
            'email' => ['type' => 'string', 'format' => 'email', 'nullable' => true],
            'password' => ['type' => 'string', 'format' => 'password', 'nullable' => true],
            'birthdate' => ['type' => 'string', 'nullable' => true],
            'phone_number' => ['type' => 'string', 'nullable' => true],
            'group_id' => ['type' => 'integer', 'nullable' => true],
            'contract' => ['type' => 'string', 'nullable' => true],
            'full_name_of_parents' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'StudentsResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'students' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                            'pagination' => ['type' => 'object', 'additionalProperties' => true],
                        ],
                    ],
                    'students' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                    'pagination' => ['type' => 'object', 'additionalProperties' => true],
                ],
            ],
        ],
    ],
    'GroupWriteRequest' => [
        'type' => 'object',
        'required' => ['name'],
        'properties' => [
            'name' => ['type' => 'string'],
            'day' => ['type' => 'string', 'nullable' => true],
            'time' => ['type' => 'string', 'nullable' => true],
            'description' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'AttendanceRecordInput' => [
        'type' => 'object',
        'required' => ['student_id', 'lesson_id', 'status'],
        'properties' => [
            'student_id' => ['type' => 'integer'],
            'lesson_id' => ['type' => 'integer'],
            'status' => ['type' => 'string'],
            'additional_cyberon' => ['type' => 'integer'],
            'penalty' => ['type' => 'integer'],
            'penalty_count' => ['type' => 'integer'],
            'cyberon' => ['type' => 'integer'],
            'restorative' => ['type' => 'integer'],
            'comment' => ['type' => 'string', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'AttendanceSaveRequest' => [
        'oneOf' => [
            ['$ref' => '#/components/schemas/AttendanceRecordInput'],
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/AttendanceRecordInput']],
        ],
    ],
    'AttendanceRecord' => [
        'type' => 'object',
        'properties' => [
            'id' => ['type' => 'integer'],
            'lesson_id' => ['type' => 'integer'],
            'student_id' => ['type' => 'integer'],
            'status' => ['type' => 'string'],
            'restorative' => ['type' => 'integer'],
        ],
        'additionalProperties' => true,
    ],
    'AttendanceListResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/AttendanceRecord']],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'HomeworkSubmitRequest' => [
        'type' => 'object',
        'properties' => [
            'homework_assignment_id' => ['type' => 'integer'],
            'homework_id' => ['type' => 'integer'],
            'content' => ['type' => 'string', 'nullable' => true, 'description' => 'Текст решения (требуется, если не загружен файл).'],
            'file' => ['type' => 'string', 'format' => 'binary', 'nullable' => true],
        ],
        'additionalProperties' => true,
    ],
    'HomeworksResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'homeworks' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                            'student_id' => ['type' => 'integer'],
                        ],
                    ],
                    'homeworks' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                ],
            ],
        ],
    ],
    'ProgressResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                ],
            ],
        ],
    ],
    'MafiaActionRequest' => [
        'type' => 'object',
        'required' => ['action'],
        'properties' => [
            'action' => ['type' => 'string', 'enum' => ['create', 'ready', 'start', 'vote', 'advance', 'cancel']],
            'group_id' => ['type' => 'integer', 'minimum' => 1],
            'game_key' => ['type' => 'string', 'description' => 'Ключ текущей партии, обязателен для действий в существующей игре.'],
            'step' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Номер фазы, защита от устаревших действий.'],
            'ready' => ['type' => 'boolean'],
            'target_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'ID цели, 0 — пропуск хода.'],
        ],
    ],
    'CpsResultRequest' => [
        'type' => 'object',
        'required' => ['attempt_id', 'mode', 'target', 'clicks', 'elapsed_ms'],
        'properties' => [
            'attempt_id' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$', 'description' => 'Уникальный ключ попытки для повторной отправки.'],
            'mode' => ['type' => 'string', 'enum' => ['time', 'clicks']],
            'target' => ['type' => 'integer', 'enum' => [1, 5, 10, 15, 20, 25, 30, 45, 50, 60, 100, 200], 'description' => 'В режиме time длительность в секундах (1, 5, 10, 15, 20, 30, 45, 60). В режиме clicks число кликов (10, 25, 50, 100, 200).'],
            'clicks' => ['type' => 'integer', 'minimum' => 1],
            'elapsed_ms' => ['type' => 'integer', 'minimum' => 1],
        ],
    ],
    'CpsResult' => [
        'type' => 'object',
        'required' => ['mode', 'target', 'clicks', 'elapsed_ms', 'cps'],
        'properties' => [
            'id' => ['type' => 'integer', 'description' => 'Присутствует у отдельной попытки.'],
            'attempt_id' => ['type' => 'string'],
            'mode' => ['type' => 'string', 'enum' => ['time', 'clicks']],
            'target' => ['type' => 'integer'],
            'clicks' => ['type' => 'integer'],
            'elapsed_ms' => ['type' => 'integer'],
            'cps' => ['type' => 'number'],
            'created_at' => ['type' => 'string'],
        ],
    ],
    'CpsResultsResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'required' => ['records', 'best'],
                        'properties' => [
                            'record' => ['$ref' => '#/components/schemas/CpsResult'],
                            'records' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/CpsResult']],
                            'best' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/CpsResult']],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'TypingResultRequest' => [
        'type' => 'object',
        'properties' => [
            'wpm' => ['type' => 'number'],
            'raw_wpm' => ['type' => 'number', 'description' => 'Алиас: rawWpm.'],
            'rawWpm' => ['type' => 'number'],
            'accuracy' => ['type' => 'number'],
            'consistency' => ['type' => 'number'],
            'errors' => ['type' => 'integer'],
            'corrections' => ['type' => 'integer'],
            'elapsed_ms' => ['type' => 'integer', 'description' => 'Алиас: elapsedMs.'],
            'elapsedMs' => ['type' => 'integer'],
            'mode' => ['type' => 'string', 'enum' => ['time', 'words', 'quote', 'zen', 'keys', 'python', 'js', 'custom'], 'default' => 'time', 'description' => 'Алиас: submode.'],
            'language' => ['type' => 'string', 'enum' => ['en', 'ru'], 'default' => 'en'],
            'words' => ['type' => 'integer'],
            'chars' => ['type' => 'integer', 'description' => 'Алиас: totalTypedChars.'],
            'wpm_samples' => ['type' => 'array', 'items' => ['type' => 'number'], 'description' => 'Алиас: wpmSamples.'],
        ],
        'additionalProperties' => true,
    ],
    'SettingsSaveRequest' => [
        'type' => 'object',
        'properties' => [
            'scope' => ['type' => 'string', 'enum' => ['webapp', 'admin_panel', 'audio_eq', 'notifications', 'privacy'], 'default' => 'webapp'],
            'settings' => ['type' => 'object', 'additionalProperties' => true],
            'payload' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Алиас для settings.'],
        ],
        'additionalProperties' => true,
    ],
    'HealthResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => ['ok', 'degraded']],
                            'db' => ['type' => 'string', 'enum' => ['ok', 'error']],
                            'time' => ['type' => 'string', 'format' => 'date-time'],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'LessonAttendanceDetailResponse' => [
        'type' => 'object',
        'required' => ['success', 'lesson', 'attendance'],
        'properties' => [
            'success' => ['type' => 'boolean', 'enum' => [true]],
            'lesson' => ['type' => 'object', 'additionalProperties' => true],
            'attendance' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
        ],
        'additionalProperties' => true,
        'description' => 'Текущий формат GET /staff/lessons/{id}/attendance: success, lesson и attendance в корне ответа.',
    ],
    'AuditEventViewResponse' => [
        'type' => 'object',
        'required' => ['success', 'item'],
        'properties' => [
            'success' => ['type' => 'boolean', 'enum' => [true]],
            'item' => ['type' => 'object', 'additionalProperties' => true],
        ],
        'additionalProperties' => true,
        'description' => 'Текущий формат GET /staff/audit-events/{id}: success и item в корне ответа.',
    ],
    'StaffCreateResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'staff' => ['type' => 'object', 'additionalProperties' => true],
                    'tempPassword' => ['type' => 'string', 'nullable' => true],
                ],
            ],
        ],
    ],
    'HomeworkDetailResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'homework' => ['type' => 'object', 'additionalProperties' => true],
                ],
            ],
        ],
    ],
    'ParentsListResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'parents' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                    'pagination' => ['type' => 'object', 'additionalProperties' => true],
                ],
            ],
        ],
    ],
    'ParentDetailResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'parent' => ['type' => 'object', 'additionalProperties' => true],
                    'children' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                    'invites' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                ],
            ],
        ],
    ],
    'ParentWriteResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'parent' => ['type' => 'object', 'nullable' => true, 'additionalProperties' => true],
                    'children' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                    'link' => ['type' => 'object', 'nullable' => true, 'additionalProperties' => true],
                    'tempPassword' => ['type' => 'string', 'nullable' => true],
                ],
            ],
        ],
    ],
    'ParentInvitesListResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'invites' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                    'pagination' => ['type' => 'object', 'additionalProperties' => true],
                ],
            ],
        ],
    ],
    'ParentInviteResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'invite' => ['type' => 'object', 'additionalProperties' => true],
                    'message' => ['type' => 'string'],
                ],
            ],
        ],
    ],
    'TrainerResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'trainer' => ['type' => 'object', 'additionalProperties' => true],
                ],
            ],
        ],
    ],
    'TrainerNotesListResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'notes' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                    'trainer_notes' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                ],
            ],
        ],
    ],
    'TrainerNoteResponse' => [
        'allOf' => [
            ['$ref' => '#/components/schemas/GenericSuccess'],
            [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'object', 'additionalProperties' => true],
                    'note' => ['type' => 'object', 'additionalProperties' => true],
                    'message' => ['type' => 'string'],
                ],
            ],
        ],
    ],
];

$securitySchemes = [
    'bearerAuth' => [
        'type' => 'http',
        'scheme' => 'bearer',
        'description' => 'Сессионный токен из POST /auth/login (Authorization: Bearer <token>).',
    ],
    'apiSessionCookie' => [
        'type' => 'apiKey',
        'in' => 'cookie',
        'name' => 'kiberone_api_session',
        'description' => 'HttpOnly cookie с тем же токеном сессии для браузерных клиентов.',
    ],
];

$errorRef = static fn(string $name): array => ['$ref' => '#/components/responses/' . $name];

$paths = [];
$usedOperationIds = [];

foreach ($operations as $op) {
    $method = strtolower($op['method']);
    $path = $op['path'];
    $key = $op['method'] . ' ' . $path;
    $target = $op['target'];

    $meta = accessMeta($target, $path, $op['method'], $publicTargets, $adminOnlyTargets, $adminOrTutorTargets);
    $isPublic = $meta['scope'] === 'public';

    $operation = [
        'tags' => [tagFor($target, $path)],
        'summary' => $summaries[$key] ?? (strtoupper($op['method']) . ' ' . $path . ' — ' . humanizeTarget($target)),
        'description' => $meta['description'] . ' Контроллер: `' . $target . '`.',
        'operationId' => makeOperationId($op['method'], $path, $usedOperationIds),
        'x-required-roles' => $meta['roles'],
        'x-access-scope' => $meta['scope'],
        'x-controller-action' => $target,
        'security' => $isPublic ? [] : [['bearerAuth' => []], ['apiSessionCookie' => []]],
    ];

    if (isset($queryParams[$key])) {
        $operation['parameters'] = $queryParams[$key];
    }

    if (preg_match_all('/\{([^}]+)\}/', $path, $pathVars)) {
        $params = [];
        foreach ($pathVars[1] as $var) {
            $params[] = [
                'name' => $var,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'integer'],
                'description' => 'Числовой идентификатор (' . $var . ')',
            ];
        }
        $operation['parameters'] = array_merge($operation['parameters'] ?? [], $params);
    }

    if (in_array($op['method'], ['POST', 'PUT', 'PATCH'], true) && !str_ends_with($path, '/logout')
        && !str_ends_with($path, '/logout-all') && !str_ends_with($path, '/2fa/setup')
        && !str_ends_with($path, '/2fa/confirm') && !str_ends_with($path, '/2fa/disable')
    ) {
        if (isset($requestSchemas[$key])) {
            [$schemaRef, $required] = $requestSchemas[$key];
            $operation['requestBody'] = [
                'required' => $required,
                'content' => ['application/json' => ['schema' => ['$ref' => $schemaRef]]],
            ];
            if ($schemaRef === '#/components/schemas/HomeworkUpdateRequest') {
                $operation['requestBody']['content']['multipart/form-data'] = ['schema' => ['$ref' => $schemaRef]];
            }
        } else {
            $operation['requestBody'] = [
                'required' => false,
                'content' => [
                    'application/json' => ['schema' => ['$ref' => '#/components/schemas/GenericRequest']],
                    'multipart/form-data' => ['schema' => ['$ref' => '#/components/schemas/GenericRequest']],
                ],
            ];
        }
    }

    $successStatus = isset($create201Targets[$target]) ? '201' : '200';
    $responses = [];

    if (isset($rawResponses[$key])) {
        $content = [];
        foreach ($rawResponses[$key] as $mime => $description) {
            $content[$mime] = ['schema' => ['type' => 'string', 'format' => 'binary']];
        }
        $responses[$successStatus] = [
            'description' => $op['method'] === 'GET' ? 'Файл' : 'Успешный ответ',
            'content' => $content,
        ];
    } else {
        $schemaName = $successSchemas[$key] ?? 'GenericSuccess';
        $responses[$successStatus] = [
            'description' => $successStatus === '201' ? 'Ресурс создан' : 'Успешный ответ',
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/' . $schemaName],
                ],
            ],
        ];
    }

    if ($isPublic) {
        $responses['400'] = $errorRef('BadRequest');
        if (str_contains($target, 'login') || str_contains($target, 'register') || str_contains($target, 'restore-password')) {
            $responses['429'] = $errorRef('TooManyRequests');
        }
        if ($successStatus === '201' || in_array($op['method'], ['POST', 'PUT', 'PATCH'], true)) {
            $responses['422'] = $errorRef('ValidationError');
        }
        if ($target === 'api/v1/health/index') {
            $responses['503'] = $errorRef('ServiceUnavailable');
        }
    } else {
        $responses['400'] = $errorRef('BadRequest');
        $responses['401'] = $errorRef('Unauthorized');
        $responses['403'] = $errorRef('Forbidden');
        if (preg_match('/\{[^}]+\}/', $path)) {
            $responses['404'] = $errorRef('NotFound');
        }
        if (in_array($key, ['POST /cps-results', 'POST /chats/calls', 'POST /chats/calls/action'], true)) {
            $responses['409'] = $errorRef('Conflict');
        }
        if (in_array($op['method'], ['POST', 'PUT', 'PATCH'], true) || preg_match('/\{[^}]+\}/', $path) || $key === 'GET /chats/calls') {
            $responses['422'] = $errorRef('ValidationError');
        }
        if (str_contains($target, 'auth/login') || str_contains($target, 'restore-password') || str_contains($target, 'password-reset/confirm') || $key === 'POST /chats/calls') {
            $responses['429'] = $errorRef('TooManyRequests');
        }
    }
    $responses['500'] = $errorRef('InternalServerError');

    ksort($responses, SORT_NATURAL);
    $operation['responses'] = $responses;

    $paths[$path][$method] = $operation;
}

$spec = [
    'openapi' => '3.0.3',
    'info' => [
        'title' => 'KiberOne API',
        'version' => '1.0.0',
        'description' => "REST API платформы KiberOne (Yii2, /api/v1).\n\n"
            . "Формат ответа:\n"
            . "- Успех: `{ \"success\": true, \"data\": { ... } }` (ключи data также дублируются в корне ответа).\n"
            . "- Ошибка: `{ \"success\": false, \"error\": { \"code\", \"message\", \"fields\", \"request_id\" } }`.\n\n"
            . "Роли и ограничения:\n"
            . "- guest — публичные endpoints (health, login, восстановление пароля, регистрация родителя, download медиа).\n"
            . "- staff — superadmin, admin, tutor (тьютор), assistant (помощник).\n"
            . "- Тьютор и помощник видят только закреплённые за ними группы (admin_group); администратор — все.\n"
            . "- Изменения групп, модулей, сотрудников, импорт/сброс паролей, аудит — только администратор/суперадмин.\n"
            . "- Создание/обновление учеников и перенос/приглашения — администратор или тьютор (помощник получает 403).\n"
            . "- student — только собственные данные; parent — только подтверждённый статус и только свои дети.\n"
            . "- Родитель не может использовать staff/student/chat endpoints (403/422); межролевой доступ запрещён.",
        'contact' => ['name' => 'KiberOne API'],
    ],
    'servers' => [
        ['url' => 'http://api.kiberone.local/api/v1', 'description' => 'Локальная среда (OSPanel)'],
        ['url' => '/api/v1', 'description' => 'Относительный путь текущего хоста'],
    ],
    'tags' => array_map(
        static fn(string $name, string $description): array => ['name' => $name, 'description' => $description],
        array_keys($tagsDescription),
        array_values($tagsDescription)
    ),
    'paths' => $paths,
    'components' => [
        'securitySchemes' => $securitySchemes,
        'responses' => [
            'BadRequest' => [
                'description' => 'Некорректный запрос (400)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'Unauthorized' => [
                'description' => 'Требуется авторизация (401)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'Forbidden' => [
                'description' => 'Доступ запрещён (403): роль, тип актора или область видимости',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'NotFound' => [
                'description' => 'Ресурс не найден (404)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'Conflict' => [
                'description' => 'Конфликт с существующей записью (409)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'ValidationError' => [
                'description' => 'Ошибка валидации (422)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'TooManyRequests' => [
                'description' => 'Слишком много запросов (429)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'InternalServerError' => [
                'description' => 'Внутренняя ошибка сервера (500)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
            'ServiceUnavailable' => [
                'description' => 'Сервис временно недоступен (503)',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
            ],
        ],
        'schemas' => $schemas,
    ],
];

$yaml = yaml_emit($spec, YAML_UTF8_ENCODING, YAML_ANY_BREAK);
if (!is_string($yaml)) {
    fwrite(STDERR, "Failed to emit YAML\n");
    exit(1);
}

if (file_put_contents($outputPath, $yaml) === false) {
    fwrite(STDERR, "Cannot write {$outputPath}\n");
    exit(1);
}

echo 'Generated ' . $outputPath . ' with ' . count($operations) . ' operations across ' . count($paths) . " paths\n";
