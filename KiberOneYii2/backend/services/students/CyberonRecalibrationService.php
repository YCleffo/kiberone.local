<?php

namespace backend\services\students;

use app\models\CyberonRecalibration;
use app\models\Users;
use backend\components\LockedQuery;
use backend\services\attendance\AttendanceRecordsService;
use Yii;
use yii\db\Query;
use yii\web\ConflictHttpException;

final class CyberonRecalibrationService
{
    /**
     * Перепись киберонов: все посещаемости ученика теряют вес в балансе
     * (остаются в истории), баланс задаётся новой записью, последующие
     * начисления за занятия добавляются поверх неё.
     */
    public function recalibrate(
        int $studentId,
        int $cyberon,
        ?int $staffId,
        ?array $expected = null
    ): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            self::lockStudents([$studentId]);
            if ($expected !== null) {
                $current = AttendanceRecordsService::metricsForUsers([$studentId])[$studentId];
                if ($current['cyberons'] !== filter_var($expected['cyberons'], FILTER_VALIDATE_INT)
                    || $current['cyberon_recalibration_id'] !== filter_var($expected['id'], FILTER_VALIDATE_INT)) {
                    throw new ConflictHttpException('Баланс изменился. Откройте карточку ученика заново и проверьте сумму.');
                }
            }

            Yii::$app->db->createCommand()
                ->update('{{%attendance}}', ['counts_in_balance' => 0], ['student_id' => $studentId, 'counts_in_balance' => 1])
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

    /** Перепись и сохранение посещаемости блокируют одних и тех же учеников в порядке ID. */
    public static function lockStudents(array $studentIds): void
    {
        LockedQuery::all(Users::find()->select('id')
            ->where(['id' => $studentIds])->orderBy(['id' => SORT_ASC]), Yii::$app->db);
    }

    /** Последняя перепись определяется по ID, в том числе при двух переписях за одну секунду. */
    public static function latestForUsers(array $userIds): Query
    {
        $latestIds = (new Query())
            ->select(['MAX(id) AS id'])
            ->from('{{%cyberon_recalibration}}')
            ->where(['student_id' => $userIds])
            ->groupBy('student_id');

        return (new Query())
            ->select(['id', 'student_id', 'cyberon', 'created_at'])
            ->from('{{%cyberon_recalibration}}')
            ->where(['id' => $latestIds]);
    }
}
