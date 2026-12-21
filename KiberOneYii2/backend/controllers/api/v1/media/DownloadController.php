<?php

namespace backend\controllers\api\v1\media;

use app\models\MediaAsset;
use backend\controllers\api\v1\BaseApiController;
use backend\services\media\MediaAssetDownloadAdapter;
use backend\services\media\MediaDownloadResponder;

class DownloadController extends BaseApiController
{
    public function verbs(): array
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    protected function publicActions(): array
    {
        return ['index', 'options'];
    }

    /**
     * @return array|\yii\web\Response
     */
    public function actionIndex(int $id)
    {
        $asset = MediaAsset::findOne($id);
        if ($asset === null) {
            return $this->fail('not_found', 'Медиа не найдено.', 404);
        }

        return (new MediaDownloadResponder())->serve(
            $asset,
            new MediaAssetDownloadAdapter(),
            $this->requestStudentId(),
            fn(string $code, string $message, int $status, array $details = []): array => $this->fail($code, $message, $status, $details)
        );
    }
}
