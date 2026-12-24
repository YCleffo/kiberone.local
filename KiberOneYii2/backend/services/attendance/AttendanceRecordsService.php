<?php

namespace backend\services\attendance;

use yii\db\Query;

final class AttendanceRecordsService
{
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
}