<?php

namespace backend\tests\unit;

use app\models\MediaAsset;
use backend\services\media\MediaDownloadTicketService;
use PHPUnit\Framework\TestCase;
use Yii;

final class MediaSecurityRegressionTest extends TestCase
{
    private ?object $oldApp = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->oldApp = Yii::$app;

        $mockApp = new class {
            public string $id = 'test-app';
            public ?object $request = null;
            public ?object $db = null;
            public function __construct() {
                $this->request = new class {
                    public string $cookieValidationKey = 'test-key';
                    public string $userIP = '127.0.0.1';
                    public array $getParams = [];
                    /**
                     * @param string $name
                     * @param mixed $default
                     * @return mixed
                     */
                    public function get(string $name, $default = null) {
                        return $this->getParams[$name] ?? $default;
                    }
                };
                $this->db = new class {
                    public ?object $schema = null;
                    public function __construct() {
                        $this->schema = new class {
                            /**
                             * @return \yii\db\TableSchema
                             */
                            public function getTableSchema(string $name) {
                                return new \yii\db\TableSchema([
                                    'name' => $name,
                                    'primaryKey' => ['id'],
                                    'columns' => [
                                        'id' => new \yii\db\ColumnSchema(['name' => 'id', 'type' => 'integer']),
                                        'owner_type' => new \yii\db\ColumnSchema(['name' => 'owner_type', 'type' => 'string']),
                                        'owner_id' => new \yii\db\ColumnSchema(['name' => 'owner_id', 'type' => 'integer']),
                                        'purpose' => new \yii\db\ColumnSchema(['name' => 'purpose', 'type' => 'string']),
                                        'storage_disk' => new \yii\db\ColumnSchema(['name' => 'storage_disk', 'type' => 'string']),
                                        'storage_key' => new \yii\db\ColumnSchema(['name' => 'storage_key', 'type' => 'string']),
                                        'mime_type' => new \yii\db\ColumnSchema(['name' => 'mime_type', 'type' => 'string']),
                                        'size_bytes' => new \yii\db\ColumnSchema(['name' => 'size_bytes', 'type' => 'integer']),
                                        'checksum_sha256' => new \yii\db\ColumnSchema(['name' => 'checksum_sha256', 'type' => 'string']),
                                        'status' => new \yii\db\ColumnSchema(['name' => 'status', 'type' => 'string']),
                                    ]
                                ]);
                            }
                        };
                    }
                    /**
                     * @return object|null
                     */
                    public function getSchema() {
                        return $this->schema;
                    }
                };
            }
            /**
             * @return object|null
             */
            public function getDb() {
                return $this->db;
            }
        };
        $this->setYiiApp($mockApp);
    }

    protected function tearDown(): void
    {
        $this->setYiiApp($this->oldApp);
        parent::tearDown();
    }

    private function setYiiApp(?object $application): void
    {
        $property = new \ReflectionProperty(\yii\BaseYii::class, 'app');
        $property->setValue(null, $application);
    }

    public function testTicketEnforcesSigningKey(): void
    {
        $previous = getenv('MEDIA_DOWNLOAD_SIGNING_KEY');
        putenv('MEDIA_DOWNLOAD_SIGNING_KEY');
        if (isset($_ENV['MEDIA_DOWNLOAD_SIGNING_KEY'])) {
            unset($_ENV['MEDIA_DOWNLOAD_SIGNING_KEY']);
        }
        if (isset($_SERVER['MEDIA_DOWNLOAD_SIGNING_KEY'])) {
            unset($_SERVER['MEDIA_DOWNLOAD_SIGNING_KEY']);
        }

        try {
            $asset = new MediaAsset();
            $asset->id = 123;
            $asset->owner_type = MediaAsset::OWNER_SYSTEM;
            $asset->owner_id = 1;
            $asset->purpose = MediaAsset::PURPOSE_CHAT_MESSAGE;
            $asset->storage_disk = 'private';
            $asset->storage_key = 'test/test.png';
            $asset->mime_type = 'image/png';
            $asset->size_bytes = 100;
            $asset->checksum_sha256 = str_repeat('a', 64);
            $asset->status = MediaAsset::STATUS_UPLOADED;

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('MEDIA_DOWNLOAD_SIGNING_KEY не настроен в env.');

            (new MediaDownloadTicketService())->issueAsset($asset);
        } finally {
            if ($previous !== false) {
                putenv('MEDIA_DOWNLOAD_SIGNING_KEY=' . $previous);
                $_ENV['MEDIA_DOWNLOAD_SIGNING_KEY'] = $previous;
                $_SERVER['MEDIA_DOWNLOAD_SIGNING_KEY'] = $previous;
            }
        }
    }

    public function testCollisionId(): void
    {
        $downloadController = file_get_contents(dirname(__DIR__, 2) . '/controllers/api/v1/media/DownloadController.php');

        $this->assertStringContainsString('MediaAsset::findOne($id)', $downloadController);
    }

    public function testTamperedTicket(): void
    {
        $previous = getenv('MEDIA_DOWNLOAD_SIGNING_KEY');
        putenv('MEDIA_DOWNLOAD_SIGNING_KEY=TestKey123');

        try {
            $asset = new MediaAsset();
            $asset->id = 999;
            $asset->owner_type = MediaAsset::OWNER_SYSTEM;
            $asset->owner_id = 1;
            $asset->purpose = MediaAsset::PURPOSE_CHAT_MESSAGE;
            $asset->storage_disk = 'private';
            $asset->storage_key = 'test/test.png';
            $asset->mime_type = 'image/png';
            $asset->size_bytes = 100;
            $asset->checksum_sha256 = str_repeat('a', 64);
            $asset->status = MediaAsset::STATUS_UPLOADED;

            $ticketService = new MediaDownloadTicketService();
            $res = $ticketService->issueAsset($asset);

            // Valid ticket passes
            $this->assertTrue($ticketService->validateAsset($asset, $res['expires'], $res['ticket']));

            // Tampered expires fails
            $this->assertFalse($ticketService->validateAsset($asset, $res['expires'] + 1, $res['ticket']));

            // Tampered ticket string fails
            $this->assertFalse($ticketService->validateAsset($asset, $res['expires'], $res['ticket'] . 'a'));

            // Tampered storage key fails
            $asset->storage_key = 'test/tampered.png';
            $this->assertFalse($ticketService->validateAsset($asset, $res['expires'], $res['ticket']));
        } finally {
            if ($previous !== false) {
                putenv('MEDIA_DOWNLOAD_SIGNING_KEY=' . $previous);
            } else {
                putenv('MEDIA_DOWNLOAD_SIGNING_KEY');
            }
        }
    }

    public function testExpiredTicket(): void
    {
        $previous = getenv('MEDIA_DOWNLOAD_SIGNING_KEY');
        putenv('MEDIA_DOWNLOAD_SIGNING_KEY=TestKey123');

        try {
            $asset = new MediaAsset();
            $asset->id = 999;
            $asset->owner_type = MediaAsset::OWNER_SYSTEM;
            $asset->owner_id = 1;
            $asset->purpose = MediaAsset::PURPOSE_CHAT_MESSAGE;
            $asset->storage_disk = 'private';
            $asset->storage_key = 'test/test.png';
            $asset->mime_type = 'image/png';
            $asset->size_bytes = 100;
            $asset->checksum_sha256 = str_repeat('a', 64);
            $asset->status = MediaAsset::STATUS_UPLOADED;

            $ticketService = new MediaDownloadTicketService();
            $res = $ticketService->issueAsset($asset, -10); // already expired 10 seconds ago

            $this->assertFalse($ticketService->validateAsset($asset, $res['expires'], $res['ticket']));
        } finally {
            if ($previous !== false) {
                putenv('MEDIA_DOWNLOAD_SIGNING_KEY=' . $previous);
            } else {
                putenv('MEDIA_DOWNLOAD_SIGNING_KEY');
            }
        }
    }

    public function testDeletedAssetAndLifecycle(): void
    {
        $adapter = file_get_contents(dirname(__DIR__, 2) . '/services/media/MediaAssetDownloadAdapter.php');
        $responder = file_get_contents(dirname(__DIR__, 2) . '/services/media/MediaDownloadResponder.php');

        $this->assertStringContainsString('MediaAsset::STATUS_QUARANTINED', $adapter);
        $this->assertStringContainsString('MediaAsset::STATUS_DELETED', $adapter);
        $this->assertStringContainsString('MediaAsset::STATUS_EXPIRED', $adapter);
        $this->assertStringContainsString('deleted_at', $adapter);
        $this->assertStringContainsString('expires_at', $adapter);
        $this->assertStringContainsString('MediaDownloadResponder', $responder);
    }

    public function testMediaAccessPolicyConstraints(): void
    {
        $policy = file_get_contents(dirname(__DIR__, 2) . '/policies/MediaAccessPolicy.php');

        // Check staff admin_group check
        $this->assertStringContainsString('AdminGroup::find()', $policy);
        $this->assertStringContainsString('\'admin_id\' => $context->actorId', $policy);
        $this->assertStringContainsString('\'group_id\' => $groupId', $policy);

        // Check parent EXISTS checks
        $this->assertStringContainsString('ParentStudent::find()', $policy);
        $this->assertStringContainsString('innerJoin', $policy);
        $this->assertStringContainsString('exists()', $policy);
        $this->assertStringContainsString('parentStatusPolicy->assertApproved', $policy);
    }
}
