<?php

namespace backend\queries;

use app\models\Attendance;
use yii\db\Query;

final class AttendanceRecordsQuery
{
    /**
     * Gets user typing records by trainer and user ID.
     *
     * @return array{records:array<int,array<string,mixed>>,global:array<string,mixed>|bool}
     */
    public function getRecordsForTrainerAndUser(string $trainerId, int $userId): array
    {
        $records = (new Query())
            ->select([
                'typing_records.typing_time',
                'MAX(CAST(typing_records.typing_speed AS UNSIGNED)) as max_speed',
                'MAX(CAST(typing_records.typing_accuracy AS UNSIGNED)) as max_accuracy',
                'MAX(CAST(typing_records.typing_typed AS UNSIGNED)) as max_typed',
                'MAX(CAST(typing_records.typed_word AS UNSIGNED)) as max_words',
            ])
            ->from('typing_records')
            ->innerJoin('attendance', 'attendance.id = typing_records.attendance_id')
            ->innerJoin('trainers', 'trainers.id = typing_records.trainer_id')
            ->where([
                'attendance.student_id' => $userId,
            ])
            ->andWhere(['or', ['trainers.id' => $trainerId], ['trainers.name' => $trainerId], ['trainers.value' => $trainerId]])
            ->andWhere(['is not', 'typing_records.typing_time', null])
            ->andWhere(['!=', 'typing_records.typing_time', ''])
            ->groupBy(['typing_records.typing_time'])
            ->all();

        $globalRecord = (new Query())
            ->select([
                'MAX(CAST(typing_records.typing_speed AS UNSIGNED)) as max_speed',
                'MAX(CAST(typing_records.typing_accuracy AS UNSIGNED)) as max_accuracy',
                'MAX(CAST(typing_records.typing_typed AS UNSIGNED)) as max_typed',
                'MAX(CAST(typing_records.typed_word AS UNSIGNED)) as max_words',
            ])
            ->from('typing_records')
            ->innerJoin('attendance', 'attendance.id = typing_records.attendance_id')
            ->innerJoin('trainers', 'trainers.id = typing_records.trainer_id')
            ->where([
                'attendance.student_id' => $userId,
            ])
            ->andWhere(['or', ['trainers.id' => $trainerId], ['trainers.name' => $trainerId], ['trainers.value' => $trainerId]])
            ->one();

        return [
            'records' => $records,
            'global' => $globalRecord,
        ];
    }

    /**
     * Gets all attendance records for a group on a date.
     *
     * @return Attendance[]
     */
    public function getRecordsForGroupAndDate(int $group_id, string $date): array
    {
        return Attendance::find()
            ->innerJoinWith('lesson.groupModule')
            ->where(['group_modules.group_id' => $group_id])
            ->andWhere(['like', 'lessons.starts_at', $date . '%', false])
            ->all();
    }
}
