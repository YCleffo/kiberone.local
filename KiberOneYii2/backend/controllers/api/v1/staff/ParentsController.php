<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffParentsService;
use Yii;

class ParentsController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
            'status' => ['POST', 'OPTIONS'],
            'students' => ['POST', 'OPTIONS'],
            'unlink-student' => ['DELETE', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $query = array_merge((array)Yii::$app->request->get(), (array)Yii::$app->request->getQueryParams());
        return $this->serviceResult((new StaffParentsService())->listParents($this->getActor(), $query));
    }

    public function actionView(int $id): array
    {
        return $this->serviceResult((new StaffParentsService())->viewParent($this->getActor(), $id));
    }

    public function actionCreate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffParentsService())->createParent($this->getActor(), $body), 201);
    }

    public function actionUpdate(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $parentId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($parentId <= 0) {
            return $this->fail('validation_error', 'Требуется ID родителя.', 422);
        }

        return $this->serviceResult((new StaffParentsService())->updateParent($this->getActor(), $parentId, $body));
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $parentId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($parentId <= 0) {
            return $this->fail('validation_error', 'Требуется ID родителя.', 422);
        }

        return $this->serviceResult((new StaffParentsService())->deleteParent($this->getActor(), $parentId));
    }

    public function actionStatus(int $id): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffParentsService())->setStatus($this->getActor(), $id, $body));
    }

    public function actionStudents(int $id): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffParentsService())->linkStudent($this->getActor(), $id, $body));
    }

    public function actionUnlinkStudent(?int $id = null, ?int $studentId = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $parentId = $id !== null && $id > 0 ? $id : (int)($body['parent_id'] ?? $body['id'] ?? 0);
        $student = $studentId !== null && $studentId > 0 ? $studentId : (int)($body['student_id'] ?? 0);
        if ($parentId <= 0 || $student <= 0) {
            return $this->fail('validation_error', 'Требуются parent_id и student_id.', 422);
        }

        return $this->serviceResult((new StaffParentsService())->unlinkStudent($this->getActor(), $parentId, $student));
    }
}
