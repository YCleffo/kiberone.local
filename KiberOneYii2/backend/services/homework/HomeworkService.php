<?php

namespace backend\services\homework;

use backend\components\ApiDateTime;
use backend\components\LockedQuery;
use app\models\AdminGroup;
use app\models\Admins;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkAttachment;
use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmission;
use app\models\HomeworkSubmissionAttachment;
use app\models\Lesson;
use app\models\MediaAsset;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\policies\HomeworkAccessPolicy;
use backend\services\audit\AuditService;
use backend\services\audit\MutationInbox;
use backend\services\audit\MutationOutbox;
use backend\services\media\MediaAssetService;
use backend\services\media\MediaStorageService;
use backend\services\notifications\HomeworkNotificationService;
use DomainException;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\Query;
use yii\web\ConflictHttpException;
use yii\web\UploadedFile;

final class HomeworkService
{
    private HomeworkAccessPolicy $accessPolicy;

    public function __construct(?HomeworkAccessPolicy $accessPolicy = null)
    {
        $this->accessPolicy = $accessPolicy ?: new HomeworkAccessPolicy();
    }

    public function findHomework(int $id): ?Homework
    {
        return Homework::findOne($id);
    }

    /**
     * @param \app\models\Admins|int|string $actor
     */
    public function deleteForStaff($actor, int $homeworkId): array
    {
        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ['success' => false, 'message' => 'Домашнее задание не найдено.', 'status' => 404, 'code' => 'not_found'];
        }

        if (!$this->staffCanManageHomework($actor, $homework)) {
            return ['success' => false, 'message' => 'Доступ запрещён.', 'status' => 403, 'code' => 'forbidden'];
        }

        $assignmentIds = array_map('intval', HomeworkAssignment::find()->select('id')->where(['homework_id' => $homeworkId])->column());
        $submissionIds = $assignmentIds !== []
            ? array_map('intval', HomeworkSubmission::find()->select('id')->where(['homework_assignment_id' => $assignmentIds])->column())
            : [];

        $assetIds = [];
        if ($submissionIds !== []) {
            $assetIds = array_merge($assetIds, array_map('intval', HomeworkSubmissionAttachment::find()
                ->select('media_asset_id')
                ->where(['submission_id' => $submissionIds])
                ->column()));
        }
        $assetIds = array_merge($assetIds, array_map('intval', HomeworkMediaAttachment::find()
            ->select('media_asset_id')
            ->where(['homework_id' => $homeworkId])
            ->column()));
        $assetIds = array_values(array_unique(array_filter($assetIds)));

        $mediaPaths = [];
        if ($assetIds !== []) {
            foreach (MediaAsset::find()->where(['id' => $assetIds])->all() as $asset) {
                if (!empty($asset->storage_key)) {
                    $mediaPaths[] = (string)$asset->storage_key;
                }
            }
        }

        $legacyQuery = HomeworkAttachment::find()->where(['homework_id' => $homeworkId]);
        if ($submissionIds !== []) {
            $legacyQuery->orWhere(['submission_id' => $submissionIds]);
        }
        foreach ($legacyQuery->all() as $legacy) {
            if (!empty($legacy->storage_path)) {
                $mediaPaths[] = (string)$legacy->storage_path;
            }
        }

        $actorId = $actor instanceof Admins ? (int)$actor->id : (int)$actor;
        $outbox = new MutationOutbox();
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($submissionIds !== []) {
                HomeworkSubmissionAttachment::deleteAll(['submission_id' => $submissionIds]);
                HomeworkAttachment::deleteAll(['submission_id' => $submissionIds]);
                HomeworkSubmission::deleteAll(['id' => $submissionIds]);
            }
            HomeworkAttachment::deleteAll(['homework_id' => $homeworkId]);
            if ($assignmentIds !== []) {
                HomeworkAssignment::deleteAll(['homework_id' => $homeworkId]);
            }
            HomeworkMediaAttachment::deleteAll(['homework_id' => $homeworkId]);
            $homework->delete();
            if ($assetIds !== []) {
                MediaAsset::deleteAll(['id' => $assetIds]);
            }
            $eventId = $outbox->enqueue('homework.delete', PrincipalResolver::ACTOR_STAFF, $actorId, 'homework', (string)$homeworkId);
            $transaction->commit();
        } catch (Throwable $e) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            return ['success' => false, 'message' => 'Ошибка при удалении домашнего задания.'];
        }
        $outbox->publish($eventId);

        $storage = new MediaStorageService();
        foreach (array_values(array_unique($mediaPaths)) as $path) {
            $storage->deleteStoredPath($path);
        }

        return ['success' => true, 'message' => 'Задание успешно удалено.'];
    }

    /**
     * @param \app\models\Admins|int|string $actor
     */
    public function viewForStaff($actor, int $homeworkId): array
    {
        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ['success' => false, 'message' => 'Домашнее задание не найдено.', 'status' => 404, 'code' => 'not_found'];
        }
        if (!$this->staffCanManageHomework($actor, $homework)) {
            return ['success' => false, 'message' => 'Доступ запрещён.', 'status' => 403, 'code' => 'forbidden'];
        }

        $homework = Homework::find()
            ->where(['id' => $homeworkId])
            ->with(['lesson.groupModule.group', 'lesson.groupModule.module', 'author', 'mediaAttachments.mediaAsset', 'assignments.student', 'assignments.submission'])
            ->one() ?: $homework;

        return ['success' => true, 'homework' => $this->serializeStaffHomework($homework)];
    }

    /**
     * @param \app\models\Admins|int|string $actor
     */
    public function updateForStaff($actor, int $homeworkId, array $data, array $uploadedFiles): array
    {
        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ['success' => false, 'message' => 'Домашнее задание не найдено.', 'status' => 404, 'code' => 'not_found'];
        }
        if (!$this->staffCanManageHomework($actor, $homework)) {
            return ['success' => false, 'message' => 'Доступ запрещён.', 'status' => 403, 'code' => 'forbidden'];
        }

        if (array_key_exists('lesson_id', $data) && $data['lesson_id'] !== null && $data['lesson_id'] !== '') {
            if ((int)$data['lesson_id'] !== (int)$homework->lesson_id) {
                return [
                    'success' => false,
                    'message' => 'Нельзя изменить занятие домашнего задания.',
                    'errors' => ['lesson_id' => ['Изменение lesson_id не поддерживается.']],
                    'status' => 422,
                    'code' => 'validation_error',
                ];
            }
        }

        if (array_key_exists('title', $data)) {
            $title = trim((string)$data['title']);
            $homework->title = $title === '' ? 'Домашнее задание' : $title;
        }
        if (array_key_exists('description', $data)) {
            $description = trim((string)$data['description']);
            $homework->description = $description === '' ? $homework->title : $description;
        }
        if (array_key_exists('deadline_at', $data)) {
            try {
                $homework->deadline_at = ApiDateTime::storage($data['deadline_at']);
            } catch (\InvalidArgumentException $exception) {
                return ['success' => false, 'message' => $exception->getMessage(), 'status' => 422, 'code' => 'validation_error'];
            }
        }

        $ownerType = $actor instanceof Admins ? PrincipalResolver::ACTOR_STAFF : PrincipalResolver::ACTOR_STAFF;
        $ownerId = $actor instanceof Admins ? (int)$actor->id : (int)$actor;
        try {
            $assets = $this->createHomeworkAssets($uploadedFiles, $ownerType, $ownerId);
        } catch (DomainException $exception) {
            return ['success' => false, 'message' => $exception->getMessage(), 'status' => 422, 'code' => 'validation_error'];
        } catch (RuntimeException $exception) {
            Yii::error('Не удалось сохранить медиа домашнего задания.', __METHOD__);
            return ['success' => false, 'message' => 'Не удалось сохранить вложение домашнего задания.', 'status' => 422, 'code' => 'validation_error'];
        }

        $outbox = new MutationOutbox();
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$homework->save()) {
                $transaction->rollBack();
                $this->cleanupAssets($assets);
                return [
                    'success' => false,
                    'message' => 'Не удалось сохранить домашнее задание.',
                    'errors' => $homework->getErrors(),
                    'status' => 422,
                    'code' => 'validation_error',
                ];
            }

            $assetService = new MediaAssetService();
            $sortOrder = (int)HomeworkMediaAttachment::find()->where(['homework_id' => $homeworkId])->count();
            foreach ($assets as $asset) {
                $assetService->attachToHomework($asset, $homeworkId, $sortOrder++);
            }
            $eventId = $outbox->enqueue('homework.update', PrincipalResolver::ACTOR_STAFF, $ownerId, 'homework', (string)$homeworkId);
            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            $this->cleanupAssets($assets);
            Yii::error($exception->getMessage(), __METHOD__);
            return ['success' => false, 'message' => 'Не удалось сохранить домашнее задание.', 'status' => 500, 'code' => 'server_error'];
        }
        $outbox->publish($eventId);

        $homework = Homework::find()
            ->where(['id' => $homeworkId])
            ->with(['lesson.groupModule.group', 'lesson.groupModule.module', 'author', 'mediaAttachments.mediaAsset', 'assignments.student', 'assignments.submission'])
            ->one() ?: $homework;

        return ['success' => true, 'homework' => $this->serializeStaffHomework($homework)];
    }

    /**
     * @param \app\models\Admins|int|string $actor
     */
    public function deleteSubmissionForStaff($actor, int $submissionId): array
    {
        $submission = HomeworkSubmission::find()
            ->where(['id' => $submissionId])
            ->with(['assignment.homework'])
            ->one();
        if (!$submission || !$submission->assignment || !$submission->assignment->homework) {
            return ['success' => false, 'message' => 'Ответ не найден.', 'status' => 404, 'code' => 'not_found'];
        }
        $homework = $submission->assignment->homework;
        if (!$this->staffCanManageHomework($actor, $homework)) {
            return ['success' => false, 'message' => 'Доступ запрещён.', 'status' => 403, 'code' => 'forbidden'];
        }

        $assetIds = array_values(array_unique(array_filter(array_map('intval', HomeworkSubmissionAttachment::find()
            ->select('media_asset_id')
            ->where(['submission_id' => $submissionId])
            ->column()))));
        $mediaPaths = [];
        if ($assetIds !== []) {
            foreach (MediaAsset::find()->where(['id' => $assetIds])->all() as $asset) {
                if (!empty($asset->storage_key)) {
                    $mediaPaths[] = (string)$asset->storage_key;
                }
            }
        }
        foreach (HomeworkAttachment::find()->where(['submission_id' => $submissionId])->all() as $legacy) {
            if (!empty($legacy->storage_path)) {
                $mediaPaths[] = (string)$legacy->storage_path;
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            HomeworkSubmissionAttachment::deleteAll(['submission_id' => $submissionId]);
            HomeworkAttachment::deleteAll(['submission_id' => $submissionId]);
            if ($submission->delete() === false) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Не удалось удалить ответ.', 'status' => 422, 'code' => 'validation_error'];
            }
            if ($assetIds !== []) {
                MediaAsset::deleteAll(['id' => $assetIds]);
            }
            $transaction->commit();
        } catch (Throwable $exception) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error($exception->getMessage(), __METHOD__);
            return ['success' => false, 'message' => 'Не удалось удалить ответ.', 'status' => 422, 'code' => 'validation_error'];
        }

        $storage = new MediaStorageService();
        foreach (array_values(array_unique($mediaPaths)) as $path) {
            $storage->deleteStoredPath($path);
        }

        if ($actor instanceof Admins) {
            (new AuditService())->record('homework.submission.delete', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => (int)$actor->id,
                'subject_type' => 'homework_submission',
                'subject_id' => (string)$submissionId,
                'summary' => 'Удалён ответ на домашнее задание #' . $submissionId,
                'metadata' => ['homework_id' => (int)$homework->id, 'assignment_id' => (int)$submission->homework_assignment_id],
            ]);
        }

        return ['success' => true, 'message' => 'Ответ удалён.'];
    }

    private function staffCanManageHomework(\app\models\Admins|int|string $actor, Homework $homework): bool
    {
        // Единая политика с контроллером: HomeworkAccessPolicy (админ, автор или куратор группы).
        return $this->accessPolicy->canStaffManage($actor, $homework);
    }

    /**
     * @param array<int, MediaAsset|null> $assets
     */
    private function cleanupAssets(array $assets): void
    {
        $assetService = new MediaAssetService();
        foreach ($assets as $asset) {
            if ($asset instanceof MediaAsset) {
                try {
                    $assetService->deleteAsset($asset);
                } catch (Throwable $exception) {
                    Yii::warning('Не удалось удалить медиафайл домашнего задания.', __METHOD__);
                }
            }
        }
    }

    public function listForStaff(int $tutorId, bool $isAdmin = false, array $filters = []): array
    {
        $query = Homework::find()
            ->with(['lesson.groupModule.group', 'lesson.groupModule.module', 'author', 'mediaAttachments.mediaAsset', 'assignments.student', 'assignments.submission']);

        if (!$isAdmin) {
            // То же правило, что и в HomeworkAccessPolicy: свои задания или группы куратора.
            $scope = $this->accessPolicy->staffListCondition($tutorId, false);
            if ($scope !== []) {
                $query->andWhere($scope);
            }
        }
        if (!empty($filters['lesson_id'])) {
            $query->andWhere(['lesson_id' => (int)$filters['lesson_id']]);
        } elseif (!empty($filters['group_module_id'])) {
            $query->andWhere([
                'in',
                'lesson_id',
                Lesson::find()
                    ->select('lessons.id')
                    ->where(['group_module_id' => (int)$filters['group_module_id']]),
            ]);
        } elseif (!empty($filters['group_id'])) {
            $query->andWhere([
                'in',
                'lesson_id',
                Lesson::find()
                    ->select('lessons.id')
                    ->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                    ->where(['group_modules.group_id' => (int)$filters['group_id']]),
            ]);
        }

        $items = $query->orderBy(['id' => SORT_DESC])->all();

        return array_map(fn(Homework $homework): array => $this->serializeStaffHomework($homework), $items);
    }

    /**
     * @param \app\models\Admins|int|string $actor
     */
    public function createForStaff($actor, array $data, array $uploadedFiles, ?int $authorId = null, ?string $requestKey = null): array
    {
        $tutorId = $actor instanceof Admins ? (int)$actor->id : (int)$actor;
        $isAdmin = $actor instanceof Admins ? $actor->isAdmin() : false;
        if ($authorId !== null && !$isAdmin && $authorId !== $tutorId) {
            return ['success' => false, 'message' => 'Недостаточно прав для выбора автора задания.'];
        }

        $lessonId = filter_var($data['lesson_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($lessonId === false) {
            return ['success' => false, 'message' => 'Не указано занятие (lesson_id) для создания домашнего задания.'];
        }
        if (!is_string($data['title'] ?? '') || !is_string($data['description'] ?? '')) {
            return ['success' => false, 'message' => 'Некорректное название или описание задания.'];
        }

        $homework = new Homework();
        $homework->lesson_id = $lessonId;
        $homework->author_id = $authorId ?? $tutorId;

        $homework->title = trim((string)($data['title'] ?? ''));
        if ($homework->title === '') {
            $homework->title = 'Домашнее задание';
        }

        $description = trim((string)($data['description'] ?? ''));
        if ($description === '') {
            $description = $homework->title;
        }
        $homework->description = $description;

        try {
            $homework->deadline_at = ApiDateTime::storage($data['deadline_at'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            return ['success' => false, 'message' => $exception->getMessage(), 'status' => 422, 'code' => 'validation_error'];
        }

        try {
            $key = $requestKey !== null ? MutationInbox::requestKey($requestKey) : null;
            $hash = $key !== null ? $this->createRequestHash($homework, $uploadedFiles) : null;
        } catch (\InvalidArgumentException|DomainException $exception) {
            return ['success' => false, 'message' => $exception->getMessage()];
        }

        $inbox = new MutationInbox();
        $outbox = new MutationOutbox();
        $assets = [];
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        try {
            $staffRows = LockedQuery::all((new Query())->from(Admins::tableName())->where(['id' => $tutorId]), $db);
            if ($staffRows === []) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Сотрудник не найден.', 'status' => 403];
            }
            $currentStaff = new Admins();
            Admins::populateRecord($currentStaff, $staffRows[0]);

            if ($key !== null) {
                $receipt = $inbox->replay(PrincipalResolver::ACTOR_STAFF, $tutorId, 'homework.create', $key, $hash);
                if ($receipt !== null) {
                    $storedRows = LockedQuery::all((new Query())->select('id')->from(Homework::tableName())->where(['id' => (int)$receipt['homework_id']]), $db);
                    if ($storedRows === []) {
                        $transaction->commit();
                        return ['success' => false, 'message' => 'Задание этой операции удалено.', 'status' => 409, 'code' => 'conflict'];
                    }
                    $stored = $this->viewForStaff($currentStaff, (int)$receipt['homework_id']);
                    $transaction->commit();
                    if (($stored['status'] ?? null) === 404) {
                        return ['success' => false, 'message' => 'Задание этой операции удалено.', 'status' => 409, 'code' => 'conflict'];
                    }
                    return $stored + ['replayed' => true];
                }
            }

            $lessonRows = LockedQuery::all((new Query())->from(Lesson::tableName())->where(['id' => $lessonId]), $db);
            if ($lessonRows === []) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Занятие не найдено.', 'status' => 404];
            }
            $lesson = new Lesson();
            Lesson::populateRecord($lesson, $lessonRows[0]);
            if (!$currentStaff->isAdmin()) {
                $allowed = array_map('intval', AdminGroup::find()->select('group_id')->where(['admin_id' => $tutorId])->column());
                if (!in_array((int)$lesson->groupId, $allowed, true) || (int)$homework->author_id !== $tutorId) {
                    $transaction->rollBack();
                    return ['success' => false, 'message' => 'Доступ к группе этого занятия запрещён.', 'status' => 403];
                }
            }
            // Validate and claim the request before persisting any uploaded file.
            if (!$homework->validate()) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Некорректные данные домашнего задания.', 'errors' => $homework->getErrors()];
            }
            $assets = $this->createHomeworkAssets($uploadedFiles, PrincipalResolver::ACTOR_STAFF, $tutorId);
            if (!$homework->save()) {
                $transaction->rollBack();
                $this->cleanupAssets($assets);
                return [
                    'success' => false,
                    'message' => 'Не удалось сохранить домашнее задание.',
                    'errors' => $homework->getErrors(),
                ];
            }

            // Assign homework to all eligible students of the lesson atomically
            $eligibleStudents = $lesson->getEligibleStudentsQuery()->all();
            $assignedStudentIds = [];
            foreach ($eligibleStudents as $student) {
                $assignment = new HomeworkAssignment([
                    'homework_id' => (int)$homework->id,
                    'student_id' => (int)$student->id,
                    'assigned_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$assignment->save()) {
                    $transaction->rollBack();
                    $this->cleanupAssets($assets);
                    return [
                        'success' => false,
                        'message' => 'Не удалось назначить задание ученику ' . $student->id . ': ' . json_encode($assignment->getErrors()),
                    ];
                }
                $assignedStudentIds[] = (int)$student->id;
            }

            $assetService = new MediaAssetService();
            foreach ($assets as $index => $asset) {
                $assetService->attachToHomework($asset, (int)$homework->id, $index);
            }

            (new HomeworkNotificationService())->notifyHomeworkCreated($homework, $lesson, $assignedStudentIds);
            $homework = Homework::find()
                ->where(['id' => (int)$homework->id])
                ->with(['lesson.groupModule.group', 'lesson.groupModule.module', 'mediaAttachments.mediaAsset', 'assignments.student'])
                ->one() ?: $homework;

            $result = [
                'success' => true,
                'homework' => $this->serializeStaffHomework($homework),
            ];
            if ($key !== null) {
                $inbox->complete(PrincipalResolver::ACTOR_STAFF, $tutorId, 'homework.create', $key, $hash, ['homework_id' => (int)$homework->id]);
            }
            $eventId = $outbox->enqueue('homework.create', PrincipalResolver::ACTOR_STAFF, $tutorId, 'homework', (string)$homework->id, ['lesson_id' => $lessonId]);
            $transaction->commit();
        } catch (ConflictHttpException|DomainException $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
                $this->cleanupAssets($assets);
            }
            return ['success' => false, 'message' => $exception->getMessage(), 'status' => $exception instanceof ConflictHttpException ? 409 : 422, 'code' => $exception instanceof ConflictHttpException ? 'conflict' : 'validation_error'];
        } catch (Throwable $exception) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
                $this->cleanupAssets($assets);
            }
            Yii::error($exception->getMessage(), __METHOD__);
            return ['success' => false, 'message' => 'Не удалось сохранить домашнее задание.', 'status' => 500, 'code' => 'server_error'];
        }
        $outbox->publish($eventId);
        return $result;
    }

    /** The upload order and bytes are part of the idempotent request. */
    private function createRequestHash(Homework $homework, array $uploadedFiles): string
    {
        $files = [];
        foreach ($uploadedFiles as $file) {
            if (!$file instanceof UploadedFile || $file->error !== UPLOAD_ERR_OK || $file->size <= 0 || $file->size > MediaStorageService::MAX_CHAT_FILE_SIZE) {
                throw new DomainException('Недопустимый файл домашнего задания.');
            }
            if (!is_file((string)$file->tempName) || filesize((string)$file->tempName) !== (int)$file->size) {
                throw new DomainException('Загружаемый файл недоступен или имеет неверный размер.');
            }
            $digest = @hash_file('sha256', (string)$file->tempName);
            if (!is_string($digest)) {
                throw new DomainException('Загружаемый файл недоступен.');
            }
            $files[] = ['name' => (string)$file->name, 'type' => (string)$file->type, 'size' => (int)$file->size, 'sha256' => $digest];
        }
        return hash('sha256', json_encode([
            'lesson_id' => (int)$homework->lesson_id,
            'author_id' => (int)$homework->author_id,
            'title' => $homework->title,
            'description' => $homework->description,
            'deadline_at' => $homework->deadline_at,
            'files' => $files,
        ], JSON_THROW_ON_ERROR));
    }

    public function listForStudent(Users $student): array
    {
        $assignments = HomeworkAssignment::find()
            ->where(['student_id' => $student->id])
            ->with([
                'homework.lesson.groupModule.group',
                'homework.lesson.groupModule.module',
                'homework.author',
                'homework.mediaAttachments.mediaAsset',
                'submission.mediaAttachments.mediaAsset',
            ])
            ->orderBy(['id' => SORT_DESC])
            ->all();

        $result = [];
        foreach ($assignments as $assignment) {
            $homework = $assignment->homework;
            if ($homework) {
                $result[] = $this->serializeStudentHomework($homework, $student, $assignment);
            }
        }

        return $result;
    }

    public function submitForStudent(Users $student, array $data, ?UploadedFile $uploadedFile): array
    {
        $assignmentId = (int)($data['homework_assignment_id'] ?? 0);
        $homeworkId = (int)($data['homework_id'] ?? 0);
        $content = trim((string)($data['content'] ?? ''));

        $assignment = null;
        if ($assignmentId > 0) {
            $assignment = HomeworkAssignment::findOne($assignmentId);
            if (!$assignment || (int)$assignment->student_id !== (int)$student->id) {
                return [
                    'success' => false,
                    'message' => 'Назначение домашнего задания не найдено.',
                ];
            }
        } elseif ($homeworkId > 0) {
            $assignment = HomeworkAssignment::findOne(['homework_id' => $homeworkId, 'student_id' => $student->id]);
            if (!$assignment) {
                return [
                    'success' => false,
                    'message' => 'Домашнее задание не назначено данному ученику.',
                ];
            }
        } else {
            return [
                'success' => false,
                'message' => 'Требуется указать homework_assignment_id или homework_id.',
            ];
        }

        if ($content === '' && !$uploadedFile) {
            return [
                'success' => false,
                'message' => 'Добавьте текст ответа или прикрепите файл.',
            ];
        }

        $asset = null;
        if ($uploadedFile) {
            try {
                $asset = (new MediaAssetService())->createHomeworkSubmissionAsset(
                    $uploadedFile,
                    PrincipalResolver::ACTOR_STUDENT,
                    (int)$student->id
                );
            } catch (DomainException $exception) {
                return ['success' => false, 'message' => $exception->getMessage()];
            } catch (RuntimeException $exception) {
                Yii::error('Не удалось сохранить медиа ответа на домашнее задание.', __METHOD__);
                return ['success' => false, 'message' => 'Не удалось сохранить вложение ответа.'];
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            // Competing retries must read the latest submission after taking the assignment lock.
            $assignmentRows = LockedQuery::all((new Query())->select('id')->from(HomeworkAssignment::tableName())->where([
                'id' => (int)$assignment->id,
                'student_id' => (int)$student->id,
            ]), Yii::$app->db);
            $submissionRows = LockedQuery::all((new Query())->from(HomeworkSubmission::tableName())->where([
                'homework_assignment_id' => (int)$assignment->id,
            ]), Yii::$app->db);
            if ($assignmentRows === []) {
                $transaction->rollBack();
                $this->cleanupAssets([$asset]);
                return ['success' => false, 'message' => 'Назначение домашнего задания не найдено.'];
            }
            if ($submissionRows !== [] && in_array($submissionRows[0]['status'], [
                HomeworkSubmission::STATUS_SUBMITTED,
                HomeworkSubmission::STATUS_IN_REVIEW,
                HomeworkSubmission::STATUS_ACCEPTED,
            ], true)) {
                $transaction->rollBack();
                $this->cleanupAssets([$asset]);
                return ['success' => false, 'message' => 'Ответ уже отправлен на проверку или принят.'];
            }
            $submission = new HomeworkSubmission();
            if ($submissionRows !== []) {
                HomeworkSubmission::populateRecord($submission, $submissionRows[0]);
            }
            $submission->homework_assignment_id = (int)$assignment->id;
            $submission->content = $content !== '' ? $content : 'Файл прикреплён';
            $submission->status = HomeworkSubmission::STATUS_SUBMITTED;
            $submission->submitted_at = date('Y-m-d H:i:s');
            $submission->checked_at = null;
            $submission->tutor_comment = null;
            if (!$submission->save()) {
                $transaction->rollBack();
                $this->cleanupAssets([$asset]);
                return [
                    'success' => false,
                    'message' => 'Не удалось сохранить ответ.',
                    'errors' => $submission->getErrors(),
                ];
            }

            if ($asset instanceof MediaAsset) {
                (new MediaAssetService())->attachToSubmission($asset, (int)$submission->id);
            }

            $submission = HomeworkSubmission::find()
                ->where(['id' => (int)$submission->id])
                ->with(['assignment.student', 'mediaAttachments.mediaAsset'])
                ->one() ?: $submission;

            $result = [
                'success' => true,
                'submission' => $this->serializeSubmission($submission),
            ];
            $transaction->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
                $this->cleanupAssets([$asset]);
            }
            Yii::error($exception->getMessage(), __METHOD__);
            return ['success' => false, 'message' => 'Не удалось сохранить ответ.', 'status' => 500, 'code' => 'server_error'];
        }
    }

    public function submissionsForHomework(int $homeworkId): array
    {
        $items = HomeworkSubmission::find()
            ->innerJoinWith('assignment')
            ->where(['homework_assignments.homework_id' => $homeworkId])
            ->with(['assignment.student', 'mediaAttachments.mediaAsset'])
            ->all();

        return array_map(fn(HomeworkSubmission $submission): array => $this->serializeSubmission($submission), $items);
    }

    public function gradeSubmission(int $submissionId, string $status, string $comment, ?Admins $actor = null): array
    {
        if ($status === 'rejected') {
            $status = HomeworkSubmission::STATUS_REVISION_REQUIRED;
        }

        $allowedStatuses = [
            HomeworkSubmission::STATUS_ACCEPTED,
            HomeworkSubmission::STATUS_REVISION_REQUIRED,
            HomeworkSubmission::STATUS_IN_REVIEW,
            HomeworkSubmission::STATUS_SUBMITTED,
        ];

        if ($submissionId <= 0 || !in_array($status, $allowedStatuses, true)) {
            return [
                'success' => false,
                'message' => 'Некорректный статус ответа.',
            ];
        }

        $outbox = new MutationOutbox();
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $rows = LockedQuery::all((new Query())->from(HomeworkSubmission::tableName())->where(['id' => $submissionId]), Yii::$app->db);
            if ($rows === []) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Ответ не найден.', 'status' => 404];
            }
            $submission = new HomeworkSubmission();
            HomeworkSubmission::populateRecord($submission, $rows[0]);
            $changed = $submission->status !== $status || (string)$submission->tutor_comment !== $comment;
            $eventId = null;
            if ($changed || $submission->checked_at === null) {
                $submission->status = $status;
                $submission->tutor_comment = $comment;
                $submission->checked_at = date('Y-m-d H:i:s');
                if (!$submission->save()) {
                    $transaction->rollBack();
                    return ['success' => false, 'message' => 'Не удалось сохранить оценку ответа.', 'errors' => $submission->getErrors()];
                }
                if ($changed) {
                    (new HomeworkNotificationService())->notifyHomeworkChecked($submission, $status, $comment, false);
                    if ($actor !== null) {
                        $eventId = $outbox->enqueue(
                            'homework.grade',
                            PrincipalResolver::ACTOR_STAFF,
                            (int)$actor->id,
                            'homework_submission',
                            (string)$submissionId,
                            ['status' => $status]
                        );
                    }
                }
            }
            $result = ['success' => true, 'submission' => $this->serializeSubmission($submission)];
            $transaction->commit();
            if ($eventId !== null) {
                $outbox->publish($eventId);
            }

            return $result;
        } catch (Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error($exception->getMessage(), __METHOD__);
            return ['success' => false, 'message' => 'Не удалось сохранить оценку ответа.', 'status' => 500, 'code' => 'server_error'];
        }
    }

    private function serializeStaffHomework(Homework $homework): array
    {
        $group = $homework->group;
        $groupModule = $homework->groupModule;
        $module = $groupModule ? $groupModule->module : null;

        return [
            'id' => (int) $homework->id,
            'lesson_id' => (int) $homework->lesson_id,
            'title' => $homework->title,
            'description' => $homework->description,
            'deadline_at' => ApiDateTime::iso($homework->deadline_at),
            'attached_file' => $this->firstAttachmentUrl($homework->mediaAttachments),
            'attachments' => $this->serializeMediaAttachments($homework->mediaAttachments),
            'group' => $group ? ['id' => (int)$group->id, 'name' => $group->name] : null,
            'group_id' => $group ? (int)$group->id : null,
            'group_module_id' => $groupModule ? (int)$groupModule->id : null,
            'module' => $module ? ['id' => (int)$module->id, 'name' => $module->name] : null,
            'module_id' => $module ? (int)$module->id : null,
            'lesson' => $this->serializeLessonInfo($homework),
            'assigned_count' => count($homework->assignments),
            'submissions_count' => count($homework->submissions),
        ];
    }

    private function serializeStudentHomework(Homework $homework, Users $student, ?HomeworkAssignment $assignment = null): array
    {
        if ($assignment === null) {
            $assignment = HomeworkAssignment::findOne(['homework_id' => $homework->id, 'student_id' => $student->id]);
        }
        $submission = $assignment ? $assignment->submission : null;

        $group = $homework->group;
        $groupModule = $homework->groupModule;
        $module = $groupModule ? $groupModule->module : null;

        return [
            'id' => (int) $homework->id,
            'lesson_id' => (int) $homework->lesson_id,
            'homework_assignment_id' => $assignment ? (int)$assignment->id : null,
            'title' => $homework->title,
            'description' => $homework->description,
            'deadline_at' => ApiDateTime::iso($homework->deadline_at),
            'attached_file' => $this->firstAttachmentUrl($homework->mediaAttachments),
            'attachments' => $this->serializeMediaAttachments($homework->mediaAttachments),
            'group' => $group ? ['id' => (int)$group->id, 'name' => $group->name] : null,
            'group_id' => $group ? (int)$group->id : null,
            'group_module_id' => $groupModule ? (int)$groupModule->id : null,
            'module' => $module ? ['id' => (int)$module->id, 'name' => $module->name] : null,
            'module_id' => $module ? (int)$module->id : null,
            'lesson' => $this->serializeLessonInfo($homework),
            'tutor' => $homework->author ? [
                'first_name' => $homework->author->first_name,
                'last_name' => $homework->author->last_name,
            ] : null,
            'submission' => $submission ? [
                'id' => (int) $submission->id,
                'homework_assignment_id' => (int)$submission->homework_assignment_id,
                'status' => $submission->status,
                'content' => $submission->content,
                'tutor_comment' => $submission->tutor_comment,
                'submitted_at' => ApiDateTime::iso($submission->submitted_at),
                'checked_at' => ApiDateTime::iso($submission->checked_at),
                'attached_file' => $this->firstAttachmentUrl($submission->mediaAttachments),
                'attachments' => $this->serializeMediaAttachments($submission->mediaAttachments),
            ] : null,
        ];
    }

    private function serializeLessonInfo(Homework $homework): ?array
    {
        $lesson = $homework->lesson;
        if (!$lesson) {
            return null;
        }

        return [
            'id' => (int)$lesson->id,
            'lesson_number' => (int)$lesson->lesson_number,
            'starts_at' => ApiDateTime::iso($lesson->starts_at),
            'ends_at' => ApiDateTime::iso($lesson->ends_at),
            'status' => $lesson->status,
            'group_module_id' => (int)$lesson->group_module_id,
        ];
    }

    private function serializeSubmission(HomeworkSubmission $submission): array
    {
        $assignment = $submission->assignment;
        $student = $assignment ? $assignment->student : null;
        $homework = $assignment ? $assignment->homework : null;

        return [
            'id' => (int) $submission->id,
            'homework_assignment_id' => (int) $submission->homework_assignment_id,
            'homework_id' => $homework ? (int)$homework->id : null,
            'student_id' => $student ? (int)$student->id : null,
            'content' => $submission->content,
            'status' => $submission->status,
            'submitted_at' => ApiDateTime::iso($submission->submitted_at),
            'checked_at' => ApiDateTime::iso($submission->checked_at),
            'tutor_comment' => $submission->tutor_comment,
            'attached_file' => $this->firstAttachmentUrl($submission->mediaAttachments),
            'attachments' => $this->serializeMediaAttachments($submission->mediaAttachments),
            'student' => $student ? [
                'id' => (int)$student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
            ] : null,
        ];
    }

    /**
     * @param UploadedFile[] $uploadedFiles
     * @return MediaAsset[]
     */
    private function createHomeworkAssets(array $uploadedFiles, string $ownerType, int $ownerId): array
    {
        $assetService = new MediaAssetService();
        $assets = [];
        try {
            foreach ($uploadedFiles as $uploadedFile) {
                if ($uploadedFile instanceof UploadedFile) {
                    $assets[] = $assetService->createHomeworkAsset($uploadedFile, $ownerType, $ownerId);
                }
            }
            return $assets;
        } catch (Throwable $exception) {
            $this->cleanupAssets($assets);
            throw $exception;
        }
    }

    /**
     * @param array<int,object> $mediaAttachments
     * @return array<int,array<string,mixed>>
     */
    private function serializeMediaAttachments(array $mediaAttachments): array
    {
        $assets = [];
        foreach ($mediaAttachments as $attachment) {
            if ($attachment->mediaAsset instanceof MediaAsset) {
                $assets[] = $attachment->mediaAsset;
            }
        }

        return (new MediaAssetService())->serializeList($assets);
    }

    /**
     * @param array<int,object> $mediaAttachments
     */
    private function firstAttachmentUrl(array $mediaAttachments): ?string
    {
        $attachments = $this->serializeMediaAttachments($mediaAttachments);
        if ($attachments !== []) {
            return (string)$attachments[0]['url'];
        }

        return null;
    }
}
