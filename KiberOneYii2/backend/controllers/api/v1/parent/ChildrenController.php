<?php

namespace backend\controllers\api\v1\parent;

use backend\services\parent\ParentChildrenService;
use backend\services\profile\ProfileService;
use Yii;

class ChildrenController extends BaseParentApiController
{
    public function verbs(): array
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'attendance' => ['POST', 'OPTIONS'],
            'notes' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    public function actionIndex(): array
    {
        $context = $this->approvedParent();
        if (is_array($context)) {
            return $context;
        }

        $children = (new ParentChildrenService())->childrenForParent($context->actorId);

        return $this->success(['children' => $children]);
    }

    public function actionAttendance(): array
    {
        $context = $this->approvedParent();
        return is_array($context)
            ? $context
            : (new ProfileService())->parentAttendance(
                $context->actor,
                (int)Yii::$app->request->post('studentId', 0),
                (int)Yii::$app->request->post('group_id', 0)
            );
    }

    public function actionNotes(): array
    {
        $context = $this->approvedParent();
        return is_array($context)
            ? $context
            : (new ProfileService())->parentNotes(
                $context->actor,
                (int)Yii::$app->request->post('studentId', 0),
                (int)Yii::$app->request->post('group_id', 0)
            );
    }

}
