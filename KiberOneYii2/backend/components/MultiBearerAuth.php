<?php

namespace backend\components;

use Yii;
use yii\filters\auth\HttpBearerAuth;
use backend\components\auth\ApiSessionResolver;
use backend\components\auth\PrincipalResolver;
use app\models\ParentStudent;
use app\models\Users;

class MultiBearerAuth extends HttpBearerAuth
{
    /**
     * @param \yii\web\User $user
     * @param \yii\web\Request $request
     * @param \yii\web\Response $response
     * @return \yii\web\IdentityInterface|null
     */
    public function authenticate($user, $request, $response)
    {
        /** @var mixed $u */
        $u = $user;
        $apiSessionIdentity = $this->authenticateApiSession($u, $request);
        if ($apiSessionIdentity !== null) {
            return $apiSessionIdentity;
        }

        return null;
    }

    private function authenticateApiSession(\yii\web\User $user, \yii\web\Request $request): ?\yii\web\IdentityInterface
    {
        $context = (new ApiSessionResolver())->resolve($request);
        if ($context === null) {
            return null;
        }

        if (Yii::$app->has('apiAuthContext')) {
            Yii::$app->apiAuthContext->set($context);
        }

        if (
            $context->actorType === PrincipalResolver::ACTOR_STUDENT ||
            $context->actorType === PrincipalResolver::ACTOR_STAFF
        ) {
            $user->setIdentity($context->actor);
            return $context->actor;
        }

        if ($context->actorType === PrincipalResolver::ACTOR_PARENT) {
            if (!$this->isApprovedParent($context->actor)) {
                return null;
            }

            $studentId = $this->requestedStudentId($request);
            $student = $this->resolveParentStudent((int)$context->actorId, $studentId);
            if ($student !== null) {
                $user->setIdentity($student);
                return $student;
            }
        }

        return null;
    }

    private function requestedStudentId(\yii\web\Request $request): ?int
    {
        $studentId = $request->post('student_id')
            ?: $request->post('studentId')
            ?: $request->get('student_id')
            ?: $request->get('studentId');
        $studentId = (int)$studentId;

        return $studentId > 0 ? $studentId : null;
    }

    private function resolveParentStudent(int $parentId, ?int $studentId = null): ?Users
    {
        if ($parentId <= 0) {
            return null;
        }

        $query = ParentStudent::find()->where(['parent_id' => $parentId]);
        if ($studentId !== null) {
            $query->andWhere(['student_id' => $studentId]);
        }

        $link = $query->one();
        if (!$link) {
            return null;
        }

        return Users::findOne((int)$link->student_id);
    }

    private function isApprovedParent(mixed $parent): bool
    {
        $status = strtolower(trim((string)($parent->status ?? 'pending')));

        return in_array($status, ['approved', 'active'], true);
    }

}
