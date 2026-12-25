<?php

namespace backend\controllers\api\v1\chat;

use backend\services\chat\ChatAssetService;
use Yii;
use yii\web\UploadedFile;

class MediaController extends BaseChatApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'search' => ['GET', 'OPTIONS'],
            'upload' => ['POST', 'OPTIONS'],
            'upload-icon' => ['POST', 'OPTIONS'],
            'delete' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionSearch(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        return $this->present((new ChatAssetService())->searchByOriginalName(
            (int)Yii::$app->request->get('chat_id', 0),
            $actor_chat_user_id,
            (string)Yii::$app->request->get('q', ''),
            (int)Yii::$app->request->get('limit', 80)
        ));
    }

    public function actionUpload(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $result = (new ChatAssetService())->uploadMessageFile(
            (int)Yii::$app->request->post('chat_id', 0),
            $actor_chat_user_id,
            UploadedFile::getInstanceByName('file')
        );

        return $this->present($result);
    }

    public function actionUploadIcon(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $result = (new ChatAssetService())->uploadIcon($actor_chat_user_id, UploadedFile::getInstanceByName('file'));

        return $this->present($result);
    }

    public function actionDelete(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $mediaId = (int)Yii::$app->request->post('media_id');
        if ($mediaId <= 0) {
            return $this->fail('validation_error', 'Требуется media_id.', 422);
        }

        $result = (new ChatAssetService())->deleteMedia($mediaId, $actor_chat_user_id);
        return $this->present($result);
    }

    private function present(array $result): array
    {
        return $this->presentChatResult($result, 'chat_media_failed', 'Не удалось выполнить запрос медиа чата.');
    }
}
