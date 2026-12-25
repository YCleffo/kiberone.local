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

        $recalibrations = CyberonRecalibrationService::latestBalancesForUsers($userIds);
        $result = [];
        foreach ($userIds as $userId) {
            $userId = (int)$userId;
            $result[$userId] = [
                'cyberons' => $recalibrations[$userId] ?? 0,
                'additional_cyberons' => 0,
                'penalties' => 0,
                'visits' => 0,
                'passes' => 0,
            ];
        }

        $rows = (new Query())
            ->select([
                'student_id',
                'SUM(CASE WHEN counts_in_balance = 1 THEN cyberon ELSE 0 END) as cyberons',
                'SUM(additional_cyberon) as additional_cyberons',
                'SUM(penalty) as penalties',
                'SUM(CASE WHEN status IN ("present", "late") THEN 1 ELSE 0 END) as visits',
                'SUM(CASE WHEN status IN ("absent", "excused") THEN 1 ELSE 0 END) as passes',
            ])
            ->from('attendance')
            ->where(['student_id' => $userIds])
            ->groupBy(['student_id'])
            ->all();

        foreach ($rows as $row) {
            $userId = (int)$row['student_id'];
            if (!isset($result[$userId])) {
                continue;
            }
            $result[$userId]['cyberons'] += (int)($row['cyberons'] ?? 0);
            $result[$userId]['additional_cyberons'] += (int)($row['additional_cyberons'] ?? 0);
            $result[$userId]['penalties'] += (int)($row['penalties'] ?? 0);
            $result[$userId]['visits'] += (int)($row['visits'] ?? 0);
            $result[$userId]['passes'] += (int)($row['passes'] ?? 0);
        }

        return $result;
    }
}