<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class AttendanceController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'POST', 'OPTIONS'],
            'by-date' => ['GET', 'OPTIONS'],
            'restorative' => ['POST', 'OPTIONS'],
            'records' => ['POST', 'OPTIONS'],
            'records-select' => ['POST', 'OPTIONS'],
            'admin-groups' => ['POST', 'OPTIONS'],
            'trainers' => ['GET', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        if (Yii::$app->request->isPost) {
            return $this->serviceResult((new StaffApiService())->saveAttendance($this->getActor(), $this->recordsPayload()));
        }

        return $this->serviceResult((new StaffApiService())->attendance($this->getActor()));
    }

    public function actionByDate(): array
    {
        return $this->serviceResult((new StaffApiService())->attendanceByDate($this->getActor(), Yii::$app->request->get()));
    }

    public function actionRestorative(): array
    {
        return $this->serviceResult((new StaffApiService())->saveRestorative($this->getActor(), $this->recordsPayload()));
    }

    public function actionRecords(): array
    {
        return $this->serviceResult((new StaffApiService())->records($this->getActor(), Yii::$app->request->post()));
    }

    public function actionRecordsSelect(): array
    {
        return $this->serviceResult((new StaffApiService())->recordSelect($this->getActor(), Yii::$app->request->post()));
    }

    public function actionAdminGroups(): array
    {
        return $this->serviceResult((new StaffApiService())->adminGroups($this->getActor(), Yii::$app->request->post()));
    }

    public function actionTrainers(): array
    {
        return $this->serviceResult((new StaffApiService())->trainers($this->getActor()));
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $attendanceId = $id !== null && $id > 0
            ? $id
            : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($attendanceId <= 0) {
            return $this->fail('validation_error', 'Требуется ID записи посещаемости.', 422);
        }

        return $this->serviceResult((new StaffApiService())->deleteAttendance($this->getActor(), $attendanceId));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function recordsPayload(): array
    {
        $body = Yii::$app->request->post();
        if ($body === []) {
            return [];
        }

        return array_keys($body) === range(0, count($body) - 1) ? $body : [$body];
    }
}
