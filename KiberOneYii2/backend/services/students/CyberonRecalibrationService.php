<?php

namespace backend\services\students;

use app\models\CyberonRecalibration;
use Yii;
use yii\db\Query;

final class CyberonRecalibrationService
{
    /**
     * Перепись киберонов: все посещаемости ученика теряют вес в балансе
     * (остаются в истории), баланс задаётся новой записью, последующие
     * начисления за занятия добавляются поверх неё.
     */
    public function recalibrate(int $studentId, int $cyberon, ?int $staffId): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            Yii::$app->db->createCommand()
                ->update('{{%attendance}}', ['counts_in_balance' => 0], ['student_id' => $studentId])
                ->execute();

            $recalibration = new CyberonRecalibration([
                'student_id' => $studentId,
                'cyberon' => $cyberon,
                'created_by_staff_id' => $staffId === null ? null : $staffId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$recalibration->save()) {
                $transaction->rollBack();
                return false;
            }

            $transaction->commit();
            return true;
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    /**
     * @param int[] $userIds
     * @return array<int,int>
     */
    public static function latestBalancesForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $latestIds = (new Query())
            ->select(['MAX(id) AS id'])
            ->from('{{%cyberon_recalibration}}')
            ->where(['student_id' => $userIds])
            ->groupBy('student_id');

        $rows = (new Query())
            ->select(['student_id', 'cyberon'])
            ->from(['r' => '{{%cyberon_recalibration}}'])
            ->where(['r.id' => $latestIds])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['student_id']] = (int)$row['cyberon'];
        }

        return $result;
    }
}