<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\SearchService;

class SearchController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
        ]);
    }

    /**
     * @param string $q
     * @param int|string $full
     * @return array
     */
    public function actionIndex($q = '', $full = 0, $type = '', $page = 1)
    {
        return $this->serviceResult((new SearchService())->search($this->getActor(), (string)$q, $full, (string)$type, $page));
    }
}