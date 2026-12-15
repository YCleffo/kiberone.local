<?php

namespace backend\controllers\api\v1\staff;

use app\models\HomeworkSubmission;
use backend\policies\HomeworkAccessPolicy;
use backend\services\homework\HomeworkService;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\UploadedFile;

class HomeworkController extends BaseStaffApiController
{
    public function verbs()
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
            'delete' => ['POST', 'DELETE', 'OPTIONS'],
            'delete-submission' => ['DELETE', 'POST', 'OPTIONS'],
            'submissions' => ['GET', 'OPTIONS'],
            'grade' => ['POST', 'PATCH', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    public function actionIndex(): array
    {
        $actor = $this->getActor();
        $isAdmin = $actor->isAdmin();
        $request = Yii::$app->request;
        $filters = [
            'group_id' => $request->get('group_id') ? (int)$request->get('group_id') : null,
            'group_module_id' => $request->get('group_module_id') ? (int)$request->get('group_module_id') : null,
            'lesson_id' => $request->get('lesson_id') ? (int)$request->get('lesson_id') : null,
        ];
        return $this->success([
            'homeworks' => (new HomeworkService())->listForStaff((int)$actor->id, $isAdmin, $filters),
        ]);
    }

    public function actionCreate(?int $id = null): array
    {
        $payload = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        if ($id > 0 && empty($payload['lesson_id'])) {
            $payload['lesson_id'] = $id;
        }

        $uploadedFiles = array_merge(
            UploadedFile::getInstancesByName('file'),
            UploadedFile::getInstancesByName('file[]'),
            UploadedFile::getInstancesByName('files'),
            UploadedFile::getInstancesByName('files[]'),
            UploadedFile::getInstancesByName('attachment'),
            UploadedFile::getInstancesByName('attachments')
        );
        if (empty($uploadedFiles)) {
            $single = UploadedFile::getInstanceByName('file') ?: UploadedFile::getInstanceByName('files');
            if ($single) {
                $uploadedFiles = [$single];
            }
        }

        $result = (new HomeworkService())->createForStaff(
            $this->getActor(),
            $payload,
            $uploadedFiles
        );

        if (!$result['success']) {
            return $this->fail('validation_error', $result['message'], 422, $result['errors'] ?? []);
        }

        return $this->success(['homework' => $result['homework']], 201);
    }

    public function actionView(int $id): array
    {
        $service = new HomeworkService();
        $result = $service->viewForStaff($this->getActor(), $id);
        return $this->serviceResult($result);
    }

    public function actionUpdate(int $id): array
    {
        $payload = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $uploadedFiles = array_merge(
            UploadedFile::getInstancesByName('file'),
            UploadedFile::getInstancesByName('file[]'),
            UploadedFile::getInstancesByName('files'),
            UploadedFile::getInstancesByName('files[]'),
            UploadedFile::getInstancesByName('attachment'),
            UploadedFile::getInstancesByName('attachment[]'),
            UploadedFile::getInstancesByName('attachments'),
            UploadedFile::getInstancesByName('attachments[]')
        );
        if (empty($uploadedFiles)) {
            $single = UploadedFile::getInstanceByName('file')
                ?: UploadedFile::getInstanceByName('files')
                ?: UploadedFile::getInstanceByName('attachments');
            if ($single) {
                $uploadedFiles = [$single];
            }
        }

        return $this->serviceResult(
            (new HomeworkService())->updateForStaff($this->getActor(), $id, $payload, $uploadedFiles)
        );
    }

    public function actionDeleteSubmission(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $submissionId = $id !== null && $id > 0
            ? $id
            : (int)($body['submission_id'] ?? $body['id'] ?? Yii::$app->request->get('id', 0));
        if ($submissionId <= 0) {
            return $this->fail('validation_error', 'Требуется ID ответа.', 422);
        }

        return $this->serviceResult(
            (new HomeworkService())->deleteSubmissionForStaff($this->getActor(), $submissionId)
        );
    }

    public function actionSubmissions(?int $id = null): array
    {
        $homeworkId = (int) ($id ?: Yii::$app->request->get('id'));
        if ($homeworkId <= 0) {
            return $this->fail('validation_error', 'Требуется ID домашнего задания.', 422);
        }

        $homeworkService = new HomeworkService();
        $homework = $homeworkService->findHomework($homeworkId);
        if (!$homework) {
            return $this->fail('not_found', 'Домашнее задание не найдено.', 404);
        }

        try {
            (new HomeworkAccessPolicy())->assertStaffCanManage($this->staffContext, $homework);
        } catch (ForbiddenHttpException $exception) {
            return $this->fail('forbidden', $exception->getMessage(), 403);
        }

        return $this->success([
            'submissions' => $homeworkService->submissionsForHomework($homeworkId),
        ]);
    }

    public function actionGrade(?int $id = null): array
    {
        $submissionId = $id ?? (int)Yii::$app->request->post('submission_id');
        $submission = HomeworkSubmission::findOne($submissionId);
        if (!$submission || !$submission->homework) {
            return $this->fail('not_found', 'Ответ не найден.', 404);
        }

        try {
            (new HomeworkAccessPolicy())->assertStaffCanManage($this->staffContext, $submission->homework);
        } catch (ForbiddenHttpException $exception) {
            return $this->fail('forbidden', $exception->getMessage(), 403);
        }

        $result = (new HomeworkService())->gradeSubmission(
            $submissionId,
            (string) Yii::$app->request->post('status'),
            (string) Yii::$app->request->post('tutor_comment', '')
        );

        if (!$result['success']) {
            return $this->fail('validation_error', $result['message'], 422, $result['errors'] ?? []);
        }

        return $this->success(['submission' => $result['submission']]);
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = $id ?? (int)($body['id'] ?? 0);
        if ($id <= 0) {
            return $this->fail('validation_error', 'Требуется ID домашнего задания.', 422);
        }

        $service = new HomeworkService();
        $homework = $service->findHomework($id);
        if (!$homework) {
            return $this->fail('not_found', 'Домашнее задание не найдено.', 404);
        }

        try {
            (new HomeworkAccessPolicy())->assertStaffCanManage($this->staffContext, $homework);
        } catch (ForbiddenHttpException $exception) {
            $viewResult = $service->viewForStaff($this->getActor(), $id);
            if (empty($viewResult['success'])) {
                return $this->fail('forbidden', $exception->getMessage(), 403);
            }
        }

        $result = $service->deleteForStaff($this->getActor(), $id);
        if (!$result['success']) {
            return $this->serviceResult($result);
        }

        return $this->success(['message' => $result['message']]);
    }
}
