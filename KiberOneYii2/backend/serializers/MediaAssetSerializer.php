<?php

namespace backend\serializers;

use app\models\MediaAsset;

final class MediaAssetSerializer
{
    /**
     * @return array<string,mixed>
     */
    public static function serialize(MediaAsset $asset, string $downloadUrl): array
    {
        return [
            'id' => (int)$asset->id,
            'url' => $downloadUrl,
            'name' => $asset->original_name,
            'original_name' => $asset->original_name,
            'mime' => $asset->mime_type,
            'size' => (int)$asset->size_bytes,
            'purpose' => $asset->purpose,
        ];
    }
}
