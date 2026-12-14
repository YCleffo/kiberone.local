<?php

namespace backend\services\media;

use backend\components\auth\ApiSessionResolver;
use Yii;
use yii\db\ActiveRecord;
use yii\web\Response;

final class MediaDownloadResponder
{
    /**
     * @param callable(string,string,int,array=): array<string,mixed> $fail
     * @return mixed
     */
    public function serve(ActiveRecord $model, MediaDownloadAdapterInterface $adapter, ?int $studentId, callable $fail)
    {
        if (!$this->hasValidTicket($model, $adapter)) {
            $context = (new ApiSessionResolver())->resolve(Yii::$app->request);
            if ($context === null) {
                return $fail('unauthorized', 'Требуется авторизация.', 401);
            }

            try {
                $adapter->assertCanDownload($model, $context, $studentId);
            } catch (\yii\web\ForbiddenHttpException $exception) {
                return $fail('forbidden', $exception->getMessage(), 403);
            }
        }

        foreach ([
            $adapter->unavailableMessage($model),
            $adapter->deletedMessage($model),
            $adapter->expiredMessage($model),
        ] as $message) {
            if ($message !== null) {
                return $fail('forbidden', $message, 403);
            }
        }

        $storage = new MediaStorageService();
        $storagePath = $adapter->storagePath($model);
        $absolutePath = $storage->absolutePath($storagePath);
        if ($absolutePath === null || !is_file($absolutePath)) {
            return $fail('not_found', 'Файл медиа не найден.', 404);
        }

        $mime = $adapter->mimeType($model);
        $safeInline = $this->isSafeInlineMime($mime);

        $servedPath = $absolutePath;
        $servedMime = $mime;
        $servedName = $adapter->originalName($model);
        $variant = (new VideoQualityVariantService())->resolve(
            $absolutePath,
            $mime,
            $storagePath,
            Yii::$app->request->get('vq', Yii::$app->request->get('video_quality', ''))
        );
        if ($variant !== null) {
            $servedPath = $variant['path'];
            $servedMime = $variant['mime'];
            $servedName = preg_replace('/\.[^.]+$/', '', $servedName) . $variant['suffix'];
            Yii::$app->response->headers->set('X-Video-Quality', $variant['quality']);
        }

        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Accept-Ranges', 'bytes');
        Yii::$app->response->headers->set('X-Content-Type-Options', 'nosniff');
        if (!$safeInline) {
            Yii::$app->response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        }

        return Yii::$app->response->sendFile($servedPath, $servedName, [
            'mimeType' => $servedMime,
            'inline' => $safeInline,
        ]);
    }

    private function hasValidTicket(ActiveRecord $model, MediaDownloadAdapterInterface $adapter): bool
    {
        $expires = (int)Yii::$app->request->get('expires', 0);
        $ticket = (string)Yii::$app->request->get('ticket', '');

        return $adapter->validateTicket($model, $expires, $ticket);
    }

    private function isSafeInlineMime(string $mime): bool
    {
        return preg_match('#^(image|video|audio)/#', $mime) === 1 && $mime !== 'image/svg+xml';
    }
}
