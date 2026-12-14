<?php

namespace backend\controllers\api\v1\parent;

use backend\components\auth\AuthContext;
use backend\controllers\api\v1\BaseApiController;
use backend\services\api\ApiActorContextService;

abstract class BaseParentApiController extends BaseApiController
{
    /**
     * @return AuthContext|array<string,mixed>
     */
    protected function approvedParent()
    {
        $result = (new ApiActorContextService())->approvedParent($this->requireParent());
        if (!empty($result['success'])) {
            return $result['context'];
        }

        return $this->fail(
            (string)$result['code'],
            (string)$result['message'],
            (int)$result['status']
        );
    }
}
