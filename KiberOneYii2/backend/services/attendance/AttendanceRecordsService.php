<?php

namespace backend\services\attendance;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Users;
use backend\forms\GroupDateRecordForm;
use backend\forms\TrainerUserRecordForm;
use backend\queries\AttendanceRecordsQuery;
use yii\db\Query;

final class AttendanceRecordsService
{
    private $query;

    public function __construct()
    {
        $this->query = new AttendanceRecordsQuery();
    }

    /**
     * Compute attendance metrics for multiple users efficiently.
     *
     * @param int[] $userIds
     * @return array<int,array<string,int>>
     */
    public static function metricsForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = (new Query())
            ->select([
                'student_id',
                'SUM(cyberon) as cyberons',
                'SUM(additional_cyberon) as additional_cyberons',
                'SUM(penalty) as penalties',
                'SUM(CASE WHEN status IN ("present", "late") THEN 1 ELSE 0 END) as visits',
                'SUM(CASE WHEN status IN ("absent", "excused") THEN 1 ELSE 0 END) as passes',
            ])
            ->from('attendance')
            ->where(['student_id' => $userIds])
            ->groupBy(['student_id'])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['student_id']] = [
                'cyberons' => (int)($row['cyberons'] ?? 0),
                'additional_cyberons' => (int)($row['additional_cyberons'] ?? 0),
                'penalties' => (int)($row['penalties'] ?? 0),
                'visits' => (int)($row['visits'] ?? 0),
                'passes' => (int)($row['passes'] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Gets trainer-user typing speed records.
     *
     * @param Admins $actor
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function getTrainerUserRecords(Admins $actor, array $payload): array
    {
        $form = new TrainerUserRecordForm();
        $form->setAttributes($payload);

        if (!$form->validate()) {
            return [
                'success' => false,
                'message' => 'Недостаточно данных или неверный формат параметров.',
                'errors' => $form->getErrors(),
            ];
        }

        $userId = (int)$form->userId;
        $student = Users::findOne($userId);
        if (!$student) {
            return [
                'success' => false,
                'message' => 'Ученик не найден.',
            ];
        }

        if (!$actor->isAdmin()) {
            $activeM = $student->activeMembership;
            $student_group_id = $activeM ? (int)$activeM->group_id : 0;
            $allowed_group_ids = AdminGroup::find()
                ->select('group_id')
                ->where(['admin_id' => $actor->id])
                ->column();

            if ($student_group_id > 0 && !in_array($student_group_id, $allowed_group_ids, true)) {
                return [
                    'success' => false,
                    'message' => 'Доступ запрещен.',
                ];
            }
        }

        $result = $this->query->getRecordsForTrainerAndUser((string)$form->trainerId, $userId);
        $records = $result['records'];
        $globalRecord = $result['global'];

        if (empty($records) && !$this->hasTypingAggregate($globalRecord)) {
            return [
                'success' => false,
                'message' => 'Рекорды не найдены (пустая посещаемость)',
            ];
        }

        $indexedRecords = [];
        foreach ($records as $r) {
            $time = trim((string)$r['typing_time']);
            if ($time !== '') {
                $indexedRecords[$time] = [
                    'typing_time' => $time,
                    'typing_speed' => $r['max_speed'] ?? 0,
                    'typing_accuracy' => $r['max_accuracy'] ?? 0,
                    'typing_typed' => $r['max_typed'] ?? 0,
                    'typed_word' => $r['max_words'] ?? 0,
                ];
            }
        }

        $indexedRecords['all'] = [
            'typing_time' => 'all',
            'typing_speed' => $globalRecord['max_speed'] ?? 0,
            'typing_accuracy' => $globalRecord['max_accuracy'] ?? 0,
            'typing_typed' => $globalRecord['max_typed'] ?? 0,
            'typed_word' => $globalRecord['max_words'] ?? 0,
            'user_id' => $userId,
        ];

        return [
            'success' => true,
            'data' => $indexedRecords,
        ];
    }

    /**
     * @param array<string,mixed>|bool|null $record
     */
    private function hasTypingAggregate($record): bool
    {
        if (!is_array($record)) {
            return false;
        }

        foreach (['max_speed', 'max_accuracy', 'max_typed', 'max_words'] as $field) {
            if (!empty($record[$field])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gets all attendance records for a group on a date.
     *
     * @param Admins $actor
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function getGroupDateRecords(Admins $actor, array $payload): array
    {
        $form = new GroupDateRecordForm();
        $form->setAttributes($payload);

        if (!$form->validate()) {
            return [
                'success' => false,
                'message' => 'Недостаточно данных или неверный формат параметров.',
                'errors' => $form->getErrors(),
            ];
        }

        $group_id = (int)$form->group_id;
        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()
                ->select('group_id')
                ->where(['admin_id' => $actor->id])
                ->column();

            if (!in_array($group_id, $allowed_group_ids, true)) {
                return [
                    'success' => false,
                    'message' => 'Доступ запрещен.',
                ];
            }
        }

        $records = $this->query->getRecordsForGroupAndDate($group_id, (string)$form->date);

        return [
            'success' => true,
            'data' => \backend\serializers\StaffDomainSerializer::attendanceList($records),
        ];
    }
}
