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
    private AttendanceRecordsQuery $query;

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
        $globalRecord = $result['global'];

        if (!$this->hasTypingAggregate($globalRecord)) {
            return [
                'success' => true,
                'data' => [
                    'all' => [
                        'user_id' => $userId,
                        'typing_time' => '',
                        'typing_speed' => '',
                        'typing_accuracy' => '',
                        'typing_typed' => '',
                        'typed_word' => '',
                    ],
                ],
            ];
        }

        return [
            'success' => true,
            'data' => [
                'all' => [
                    'user_id' => $userId,
                    'typing_time' => $this->formatMetric($globalRecord['min_time'] ?? null),
                    'typing_speed' => $this->formatMetric($globalRecord['max_speed'] ?? null),
                    'typing_accuracy' => $this->formatMetric($globalRecord['max_accuracy'] ?? null),
                    'typing_typed' => $this->formatMetric($globalRecord['max_typed'] ?? null),
                    'typed_word' => $this->formatMetric($globalRecord['max_words'] ?? null),
                ],
            ],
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

        foreach (['min_time', 'max_speed', 'max_accuracy', 'max_typed', 'max_words'] as $field) {
            if (isset($record[$field]) && $record[$field] !== null && $record[$field] !== '') {
                return true;
            }
        }

        return false;
    }

    private function formatMetric(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $number = (float) $value;
        if (!is_finite($number)) {
            return '';
        }

        if (abs($number - round($number)) < 0.00001) {
            return (string) (int) round($number);
        }

        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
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
