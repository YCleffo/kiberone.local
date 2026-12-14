<?php

namespace backend\services\media;

use app\models\MediaAsset;
use Yii;

final class MediaDownloadTicketService
{
    private const DEFAULT_TTL_SECONDS = 900;

    /**
     * @return array{expires:int,ticket:string}
     */
    public function issueAsset(MediaAsset $asset, ?int $ttlSeconds = null): array
    {
        $expires = time() + ($ttlSeconds ?: self::DEFAULT_TTL_SECONDS);

        return [
            'expires' => $expires,
            'ticket' => $this->signAsset($asset, $expires),
        ];
    }

    public function validateAsset(MediaAsset $asset, int $expires, string $ticket): bool
    {
        if ($expires < time() || $ticket === '') {
            return false;
        }

        $expected = $this->signAsset($asset, $expires);

        return hash_equals($expected, $ticket);
    }

    private function signAsset(MediaAsset $asset, int $expires): string
    {
        return hash_hmac('sha256', $this->assetPayload($asset, $expires), $this->secret());
    }

    private function assetPayload(MediaAsset $asset, int $expires): string
    {
        return implode('|', [
            'asset',
            (int)$asset->id,
            (string)$asset->purpose,
            (string)$asset->storage_key,
            (string)$asset->status,
            (int)$expires,
        ]);
    }

    private function secret(): string
    {
        $configured = (string)getenv('MEDIA_DOWNLOAD_SIGNING_KEY');
        if ($configured !== '') {
            return $configured;
        }

        throw new \RuntimeException('MEDIA_DOWNLOAD_SIGNING_KEY не настроен в env.');
    }
}
