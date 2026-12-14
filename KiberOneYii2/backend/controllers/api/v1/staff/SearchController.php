<?php

namespace backend\controllers\api\v1\staff;

use app\models\Users;
use app\models\Parents;
use app\models\AdminGroup;
use app\models\ParentStudent;
use app\models\Admins;
use app\models\Tasks;
use app\models\TrainerNotes;
use app\models\Groups;
use app\models\Module;
use app\models\Homework;

class SearchController extends BaseStaffApiController
{
    private const ROLE_LABELS = [
        'superadmin' => 'Суперадмин',
        'суперадмин' => 'Суперадмин',
        'admin' => 'Администратор',
        'администратор' => 'Администратор',
        'tutor' => 'Тьютор',
        'тьютор' => 'Тьютор',
        'assistant' => 'Помощник',
        'помощник' => 'Помощник',
    ];

    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
        ]);
    }

    /**
     * @param string $q
     * @param int|string $full
     * @return array
     */
    public function actionIndex($q = '', $full = 0)
    {
        $q = trim($q);
        if (empty($q) || mb_strlen($q) < 2) {
            return $this->success(['results' => [], 'totalCount' => 0]);
        }

        $actor = $this->getActor();
        $isAdmin = $actor->isAdmin();
        $allowed_group_ids = [];
        if (!$isAdmin) {
            $allowed_group_ids = AdminGroup::find()
                ->select('group_id')
                ->where(['admin_id' => $actor->id])
                ->column();
            
            if (empty($allowed_group_ids)) {
                $allowed_group_ids = [0];
            }
        }

        $results = [];
        $limitPerCategory = $full == 1 ? 500 : 5;
        $totalCount = 0;

        // Search Users (Students)
        $usersQuery = Users::find()
            ->where([
                'or',
                ['like', 'first_name', $q],
                ['like', 'last_name', $q],
                ['like', 'email', $q],
                ['like', 'phone_number', $q],
            ]);
        
        if (!$isAdmin) {
            $usersQuery->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id')
                ->andWhere(['sgm.group_id' => $allowed_group_ids, 'sgm.status' => 'active', 'sgm.left_at' => null]);
        }
        $totalCount += (int)$usersQuery->count();
        $users = $usersQuery->limit($limitPerCategory)->all();

        foreach ($users as $u) {
            $subtitle = [];
            if ($u->email) $subtitle[] = $u->email;
            if ($u->phone_number) $subtitle[] = $u->phone_number;

            $results[] = [
                'type' => 'student',
                'id' => $u->id,
                'title' => trim($u->first_name . ' ' . $u->last_name),
                'subtitle' => implode(' | ', $subtitle),
                'phone' => $u->phone_number,
                'email' => $u->email,
                'avatar' => null,
                'last_visit' => $u->last_visit,
                'is_online' => false,
            ];
        }

        // Search Parents
        $parentsQuery = Parents::find()
            ->where([
                'or',
                ['like', 'first_name', $q],
                ['like', 'last_name', $q],
                ['like', 'email', $q],
                ['like', 'phone', $q],
            ]);
            
        if (!$isAdmin) {
            $parentIds = ParentStudent::find()
                ->select('parent_id')
                ->innerJoin('student_group_memberships sgm', 'sgm.student_id = parent_student.student_id')
                ->where(['sgm.group_id' => $allowed_group_ids, 'sgm.status' => 'active'])
                ->column();
            $parentsQuery->andWhere(['id' => empty($parentIds) ? [0] : $parentIds]);
        }
        $totalCount += (int)$parentsQuery->count();
        $parents = $parentsQuery->limit($limitPerCategory)->all();

        foreach ($parents as $p) {
            $subtitle = [];
            if ($p->email) $subtitle[] = $p->email;
            if ($p->phone) $subtitle[] = $p->phone;

            $results[] = [
                'type' => 'parent',
                'id' => $p->id,
                'title' => trim($p->first_name . ' ' . $p->last_name),
                'subtitle' => implode(' | ', $subtitle),
                'phone' => $p->phone,
                'email' => $p->email,
                'avatar' => $p->avatar,
                'is_online' => false,
            ];
        }

        // Search Homeworks
        $homeworksQuery = Homework::find()
            ->where([
                'or',
                ['like', 'title', $q],
                ['like', 'description', $q],
            ]);
            
        if (!$isAdmin) {
            $homeworksQuery->innerJoin('lessons', 'lessons.id = homeworks.lesson_id')
                ->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                ->andWhere(['group_modules.group_id' => $allowed_group_ids]);
        }
        $totalCount += (int)$homeworksQuery->count();
        $homeworks = $homeworksQuery->limit($limitPerCategory)->all();

        foreach ($homeworks as $h) {
            $results[] = [
                'type' => 'homework',
                'id' => $h->id,
                'title' => $h->title,
                'subtitle' => mb_substr(strip_tags($h->description), 0, 50) . '...'
            ];
        }

        // Search Admins
        $adminsQuery = Admins::find()
            ->where([
                'or',
                ['like', 'first_name', $q],
                ['like', 'last_name', $q],
                ['like', 'email', $q],
            ]);
        $totalCount += (int)$adminsQuery->count();
        $admins = $adminsQuery->limit($limitPerCategory)->all();

        foreach ($admins as $a) {
            $role = mb_strtolower(trim((string)$a->role), 'UTF-8');
            $roleLabel = self::ROLE_LABELS[$role] ?? 'Сотрудник';
            
            $is_online = (int)$a->online === 1;

            $results[] = [
                'type' => 'admin',
                'id' => $a->id,
                'title' => trim($a->first_name . ' ' . $a->last_name),
                'subtitle' => $a->email ?: '',
                'phone' => $a->phone ?? null,
                'email' => $a->email,
                'avatar' => $a->avatar,
                'roleLabel' => $roleLabel,
                'last_visit' => $a->last_visit,
                'is_online' => $is_online,
            ];
        }

        // Search Tasks
        $tasksQuery = Tasks::find()
            ->where([
                'or',
                ['like', 'title', $q],
                ['like', 'description', $q],
            ])
            ->andWhere(['admin_id' => $actor->id]); // Tasks are strictly personal
            
        $totalCount += (int)$tasksQuery->count();
        $tasks = $tasksQuery->limit($limitPerCategory)->all();

        foreach ($tasks as $t) {
            $results[] = [
                'type' => 'task',
                'id' => $t->id,
                'title' => $t->title,
                'subtitle' => mb_substr(strip_tags($t->description), 0, 50) . '...'
            ];
        }

        // Search TrainerNotes
        $notesQuery = TrainerNotes::find()
            ->where(['like', 'note', $q]);
            
        if (!$isAdmin) {
            $notesQuery->andWhere(['group_id' => $allowed_group_ids]);
        }
        $totalCount += (int)$notesQuery->count();
        $notes = $notesQuery->limit($limitPerCategory)->all();

        foreach ($notes as $n) {
            $results[] = [
                'type' => 'note',
                'id' => $n->id,
                'title' => 'Заметка (' . $n->date . ')',
                'subtitle' => mb_substr(strip_tags($n->note), 0, 50) . '...'
            ];
        }

        // Search Groups
        $groupsQuery = Groups::find()
            ->where([
                'or',
                ['like', 'name', $q]
            ]);
            
        if (!$isAdmin) {
            $groupsQuery->andWhere(['id' => $allowed_group_ids]);
        }
        $totalCount += (int)$groupsQuery->count();
        $groups = $groupsQuery->limit($limitPerCategory)->all();

        foreach ($groups as $g) {
            $results[] = [
                'type' => 'group',
                'id' => $g->id,
                'title' => 'Группа ' . $g->name,
                'subtitle' => $g->day . ' ' . $g->time
            ];
        }

        // Search Modules
        $modulesQuery = Module::find()
            ->where([
                'or',
                ['like', 'name', $q],
                ['like', 'description', $q],
            ]);

        $totalCount += (int)$modulesQuery->count();
        $modules = $modulesQuery->limit($limitPerCategory)->all();

        foreach ($modules as $m) {
            $results[] = [
                'type' => 'module',
                'id' => $m->id,
                'title' => $m->name,
                'subtitle' => mb_substr(strip_tags((string)$m->description), 0, 50) . '...'
            ];
        }

        return $this->success(['results' => $results, 'totalCount' => $totalCount]);
    }
}
