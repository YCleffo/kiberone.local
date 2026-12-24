<?php

namespace backend\controllers\trait;

use app\models\ChangePasswordForm;
use backend\services\auth\PasswordService;
use Yii;
use yii\db\ActiveRecord;
use yii\web\Response;

/**
 * Общие действия управления учётными данными для CRUD-контроллеров админ-панели:
 * выдача временного пароля, смена пароля и массовое удаление записей.
 *
 * Контроллеры (AdminsController, ParentsController, UsersController) получают
 * экшены из этого trait'а; различия между контроллерами задаются hook-методами
 * со значимыми значениями по умолчанию (generic CRUD-поведение):
 *
 *  - credentialActorType()/credentialModelClass() — обязательные: тип актора
 *    целевой учётки (staff/parent/student) и класс целевой модели;
 *  - credentialGuardChangePassword()/credentialGuardIssueTemporaryPassword()
 *    — проверки до загрузки целевой модели (UsersController: staff-only);
 *  - credentialGuardChangePasswordTarget() — проверка после загрузки модели
 *    (AdminsController: запрет изменения суперадмина из чужого аккаунта);
 *  - credentialResolveIssuer()/credentialBlockedIssuerResponse() — источник
 *    прав и реакция на непригодного инициатора выдачи временного пароля
 *    (AdminsController: не-Admins → flash + редирект на view;
 *     ParentsController: не-object → flash + redirectSafe на referrer;
 *     UsersController: currentStaff() бросает 403 раньше);
 *  - credentialFlashTemporaryPasswordIssued()/credentialIssuedRedirect() —
 *    flash- и редирект-логика успешной выдачи (ParentsController намеренно
 *    расходится: пометка об ручной передаче, условный temp_password-flash и
 *    дополнительный success-flash, возврат на referrer);
 *  - credentialChangePasswordView()/credentialChangePasswordTitle() — view и
 *    заголовок формы смены пароля (UsersController использует общий CRUD-view
 *    и другой заголовок);
 *  - credentialGuardBulkDelete() — проверка перед массовым удалением
 *    (UsersController: staff + админ-роль);
 *  - credentialBulkFindModel()/credentialBulkItemGuard()/credentialBulkBeforeDelete()/
 *    credentialBulkAfterDelete() — загрузка, проверка, пост- и пред-обработчики
 *    каждой записи (AdminsController: findOne c пропуском отсутствующих,
 *    assertCanDeleteAdmin, удаление аватара; ParentsController сохраняет generic
 *    CRUD-флоу AdminCrudController::actionDeleteMultiple c аудитом записей);
 *  - credentialBulkDeletedMessage() — текст success-flash массового удаления.
 */
trait CredentialActionsTrait
{
    /**
     * Тип актора целевой учётной записи (PrincipalResolver::ACTOR_*).
     */
    abstract protected function credentialActorType(): string;

    /**
     * Класс целевой модели контроллера (app\models\Admins|Parents|Users).
     */
    abstract protected function credentialModelClass(): string;

    /**
     * @param int|string $id
     * @return string|Response
     */
    public function actionChangePassword($id)
    {
        $this->credentialGuardChangePassword($id);
        $user = $this->credentialFindTarget($id);
        $this->credentialGuardChangePasswordTarget($user);
        $model = new ChangePasswordForm($user);

        if ($model->load(Yii::$app->request->post()) && $model->changePassword()) {
            Yii::$app->session->setFlash('success', 'Пароль успешно изменен.');
            return $this->redirect(['view', 'id' => $user->id]);
        }

        return $this->render($this->credentialChangePasswordView(), [
            'model' => $model,
            'title' => $this->credentialChangePasswordTitle(),
        ]);
    }

    /**
     * @param int|string $id
     * @return Response
     */
    public function actionIssueTemporaryPassword($id): Response
    {
        $this->credentialGuardIssueTemporaryPassword($id);
        $target = $this->credentialFindTarget($id);

        $issuer = $this->credentialResolveIssuer();
        $blocked = $this->credentialBlockedIssuerResponse($target, $issuer);
        if ($blocked !== null) {
            return $blocked;
        }

        $result = (new PasswordService())->issueTemporaryPassword(
            $issuer,
            $this->credentialActorType(),
            (int)$target->id
        );

        if (($result['success'] ?? false) === true) {
            $this->credentialFlashTemporaryPasswordIssued($target, $result);
        } else {
            Yii::$app->session->setFlash('error', (string)($result['message'] ?? 'Не удалось выдать временный пароль.'));
        }

        return $this->credentialIssuedRedirect($target);
    }

    /**
     * Массовое удаление в одной транзакции. По умолчанию повторяет generic
     * CRUD-флоу AdminCrudController::actionDeleteMultiple (findModel бросает
     * 404 на отсутствующей записи, аудит записей hook'ом
     * credentialBulkAfterDelete). Контроллеры с собственной политикой
     * удаления переопределяют соответствующие hook'и.
     *
     * @return Response
     */
    public function actionDeleteMultiple(): Response
    {
        $this->credentialGuardBulkDelete();

        $ids = Yii::$app->request->post('selection', []);
        if (!empty($ids)) {
            $deleted = 0;
            $transaction = Yii::$app->db->beginTransaction();
            try {
                foreach ((array)$ids as $id) {
                    $model = $this->credentialBulkFindModel($id);
                    if ($model === null) {
                        continue;
                    }

                    $this->credentialBulkItemGuard($model, (array)$ids);
                    $this->credentialBulkBeforeDelete($model);
                    if ($model->delete() > 0) {
                        $deleted++;
                        $this->credentialBulkAfterDelete($model, $id);
                    }
                }
                $transaction->commit();
                if ($deleted > 0) {
                    Yii::$app->session->setFlash('success', $this->credentialBulkDeletedMessage($deleted));
                }
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                throw $exception;
            }
        }

        return $this->redirectSafe(Yii::$app->request->referrer, ['index']);
    }

    // ------------------------------------------------------------------
    // Hook-методы: значения по умолчанию = generic CRUD-поведение.
    // ------------------------------------------------------------------

    /**
     * Проверка перед загрузкой целевой модели (смена пароля).
     *
     * @param int|string $id
     */
    protected function credentialGuardChangePassword($id): void
    {
    }

    /**
     * Проверка после загрузки целевой модели (смена пароля).
     */
    protected function credentialGuardChangePasswordTarget(ActiveRecord $model): void
    {
    }

    /**
     * View формы смены пароля.
     */
    protected function credentialChangePasswordView(): string
    {
        return 'change-password';
    }

    /**
     * Заголовок формы смены пароля.
     */
    protected function credentialChangePasswordTitle(): string
    {
        return 'Изменение пароля';
    }

    /**
     * Проверка перед загрузкой целевой модели (выдача временного пароля).
     *
     * @param int|string $id
     */
    protected function credentialGuardIssueTemporaryPassword($id): void
    {
    }

    /**
     * Источник прав, выдающий временный пароль.
     */
    protected function credentialResolveIssuer(): mixed
    {
        return Yii::$app->user->identity;
    }

    /**
     * Непригодный инициатор: вернуть редирект-ответ или null (продолжить выдачу).
     */
    protected function credentialBlockedIssuerResponse(ActiveRecord $target, mixed $issuer): ?Response
    {
        return null;
    }

    /**
     * Flash-логика успешной выдачи временного пароля.
     */
    protected function credentialFlashTemporaryPasswordIssued(ActiveRecord $target, array $result): void
    {
        $this->storeTemporaryPasswordFlash(
            (string)$target->email,
            (string)($result['tempPassword'] ?? ''),
            (string)($result['message'] ?? 'Временный пароль создан.')
        );
    }

    /**
     * Редирект после выдачи временного пароля.
     */
    protected function credentialIssuedRedirect(ActiveRecord $target): Response
    {
        return $this->redirect(['view', 'id' => $target->id]);
    }

    /**
     * Проверка перед массовым удалением.
     */
    protected function credentialGuardBulkDelete(): void
    {
    }

    /**
     * Загрузка записи массового удаления. Null — запись отсутствует и
     * пропускается; generic-поведение (AdminCrudController::findModel)
     * бросает NotFoundHttpException.
     *
     * @param int|string $id
     */
    protected function credentialBulkFindModel($id): ?ActiveRecord
    {
        return $this->findModel($id);
    }

    /**
     * Проверка отдельной записи массового удаления.
     */
    protected function credentialBulkItemGuard(ActiveRecord $model, array $bulkIds): void
    {
        $this->assertAdminPanelTargetAllowed($model);
    }

    /**
     * Обработка перед удалением записи (например, удаление файла аватара).
     */
    protected function credentialBulkBeforeDelete(ActiveRecord $model): void
    {
    }

    /**
     * Обработка после успешного удаления записи (например, аудит).
     *
     * @param int|string $id
     */
    protected function credentialBulkAfterDelete(ActiveRecord $model, $id): void
    {
    }

    /**
     * Текст success-flash массового удаления.
     */
    protected function credentialBulkDeletedMessage(int $deleted): string
    {
        return 'Удалено записей: ' . $deleted . '.';
    }

    /**
     * Загрузка целевой модели действия с проверкой класса (аналог
     * AdminCrudController::requireCrudModel для контроллеров вне CRUD-иерархии).
     *
     * @param int|string $id
     */
    protected function credentialFindTarget($id): ActiveRecord
    {
        $model = $this->findModel($id);
        $expected = $this->credentialModelClass();
        if (!$model instanceof $expected) {
            throw new \LogicException(sprintf('Expected CRUD model %s, got %s.', $expected, get_class($model)));
        }

        return $model;
    }

    /**
     * Flash с выданным временным паролем для показа в админ-панели.
     */
    protected function storeTemporaryPasswordFlash(string $login, string $password, string $message): void
    {
        Yii::$app->session->setFlash('temp_password', [
            'login' => $login,
            'password' => $password,
            'message' => $message,
        ]);
    }
}