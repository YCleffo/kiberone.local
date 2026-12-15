<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffParentInvitesService;
use Yii;

class ParentInvitesController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
            'revoke' => ['POST', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $query = array_merge((array)Yii::$app->request->get(), (array)Yii::$app->request->getQueryParams());
        return $this->serviceResult((new StaffParentInvitesService())->listInvites($this->getActor(), $query));
    }

    public function actionView(int $id): array
    {
        return $this->serviceResult((new StaffParentInvitesService())->viewInvite($this->getActor(), $id));
    }

    public function actionRevoke(int $id): array
    {
        return $this->serviceResult((new StaffParentInvitesService())->revokeInvite($this->getActor(), $id));
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $inviteId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($inviteId <= 0) {
            return $this->fail('validation_error', 'Требуется ID приглашения.', 422);
        }

        return $this->serviceResult((new StaffParentInvitesService())->deleteInvite($this->getActor(), $inviteId));
    }
}
