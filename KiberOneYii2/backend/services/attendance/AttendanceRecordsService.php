<?php

namespace backend\services\attendance;

use backend\services\students\CyberonRecalibrationService;
use yii\db\Query;

final class AttendanceRecordsService
{
    /**
     * Compute attendance metrics for multiple users efficiently.
     *
     * Кибероны считаются только по записям с весом (counts_in_balance = 1):
     * после переписи прежние записи остаются в истории, но баланса не меняют,
     * а базой служит последняя перепись.
     *
     * @param int[] $userIds
     * @return array<int,array<string,int>>
     */
    public static function metricsForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        // Один снимок данных для базы и начислений, даже при одновременной переписи.
        $rows = (new Query())
            ->select([
                'student_id' => 'u.id',
                'cyberon_recalibration_id' => 'COALESCE(r.id, 0)',
                'cyberons' => 'COALESCE(r.cyberon, 0) + SUM(CASE WHEN a.counts_in_balance = 1 THEN a.cyberon ELSE 0 END)',
                'additional_cyberons' => 'COALESCE(SUM(a.additional_cyberon), 0)',
                'penalties' => 'COALESCE(SUM(a.penalty), 0)',
                'visits' => "SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END)",
                'passes' => "SUM(CASE WHEN a.status IN ('absent', 'excused') THEN 1 ELSE 0 END)",
            ])
            ->from(['u' => '{{%users}}'])
            ->leftJoin(['r' => CyberonRecalibrationService::latestForUsers($userIds)], 'r.student_id = u.id')
            ->leftJoin(['a' => '{{%attendance}}'], 'a.student_id = u.id')
            ->where(['u.id' => $userIds])
            ->groupBy(['u.id', 'r.id', 'r.cyberon'])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $studentId = (int)$row['student_id'];
            unset($row['student_id']);
            $result[$studentId] = array_map('intval', $row);
        }

        return $result;
    }
}