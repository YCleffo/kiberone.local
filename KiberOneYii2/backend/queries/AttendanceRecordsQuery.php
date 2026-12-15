<?php

namespace backend\queries;

use app\models\Attendance;
use yii\db\Query;

final class AttendanceRecordsQuery
{
    private const NUMERIC_PATTERN = '^[0-9]+([.,][0-9]+)?$';

    /**
     * Gets user typing records by trainer and user ID.
     *
     * @return array{records:array<int,array<string,mixed>>,global:array<string,mixed>|bool}
     */
    public function getRecordsForTrainerAndUser(string $trainerId, int $userId): array
    {
        $globalRecord = (new Query())
            ->select([
                'min_time' => $this->minMetricExpression('typing_time'),
                'max_speed' => $this->maxMetricExpression('typing_speed'),
                'max_accuracy' => $this->maxMetricExpression('typing_accuracy'),
                'max_typed' => $this->maxMetricExpression('typing_typed'),
                'max_words' => $this->maxMetricExpression('typed_word'),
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
            'records' => [],
            'global' => $globalRecord ?: [],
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

    private function minMetricExpression(string $column): string
    {
        $numericValue = $this->numericExpression($column);

        return "MIN(CASE WHEN {$numericValue} > 0 THEN {$numericValue} END)";
    }

    private function maxMetricExpression(string $column): string
    {
        $numericValue = $this->numericExpression($column);

        return "MAX(CASE WHEN {$numericValue} IS NOT NULL THEN {$numericValue} END)";
    }

    private function numericExpression(string $column): string
    {
        $trimmed = "TRIM(COALESCE(typing_records.{$column}, ''))";
        $normalized = "REPLACE({$trimmed}, ',', '.')";
        $decimal = "CAST({$normalized} AS DECIMAL(12,2))";
        $numeric = "CASE WHEN {$normalized} REGEXP '" . self::NUMERIC_PATTERN . "' THEN {$decimal} END";

        if ($column === 'typing_time') {
            $colonTime = "CASE WHEN {$trimmed} REGEXP '^[0-9]+:[0-5]?[0-9]$' THEN CAST(SUBSTRING_INDEX({$trimmed}, ':', 1) AS DECIMAL(12,2)) * 60 + CAST(SUBSTRING_INDEX({$trimmed}, ':', -1) AS DECIMAL(12,2)) END";
            return "CASE WHEN {$colonTime} IS NOT NULL THEN {$colonTime} ELSE {$numeric} END";
        }

        return $numeric;
    }
}
