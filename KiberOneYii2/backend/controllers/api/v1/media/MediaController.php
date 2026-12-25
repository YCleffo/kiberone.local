<?php

namespace backend\controllers\api\v1\media;

use app\models\MediaAsset;
use backend\controllers\api\v1\BaseApiController;
use backend\services\media\MediaAssetDownloadAdapter;
use backend\services\media\MediaDownloadResponder;

/**
 * Аутентифицированная выдача медиафайлов.
 *
 * Маршрут GET api/v1/media/assets/<id>/download требует авторизацию
 * (bearer/сессия — как остальные API-экшены: экшен не входит в publicActions).
 * Тикет и право доступа проверяет MediaDownloadResponder через
 * MediaAssetDownloadAdapter (MediaDownloadTicketService + MediaAccessPolicy).
 */
class MediaController extends BaseApiController
{
    public function verbs(): array
    {
        return [
            'download' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    /**
     * @return array|\yii\web\Response
     */
    public function actionDownload(int $id)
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