<?php

namespace backend\tests\unit;

use backend\services\maintenance\SchemaCheckService;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class SchemaCheckServiceTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootFunctionalApplication();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreFunctionalApplication();
        parent::tearDownAfterClass();
    }

    public function testMissingPolymorphicAccountIsDetectedByFullCheckOnly(): void
    {
        $this->beginFunctionalTransaction();
        try {
            $service = new SchemaCheckService();
            $result = $service->check();
            self::assertTrue($result['ok'], implode('; ', $result['errors']));
            $now = date('Y-m-d H:i:s');
            Yii::$app->db->createCommand()->insert('account_settings', [
                'actor_type' => 'student', 'actor_id' => 2147483647, 'scope' => 'webapp',
                'payload_json' => '{}', 'created_at' => $now, 'updated_at' => $now,
            ])->execute();
            self::assertTrue($service->check(false)['ok']);
            $result = $service->check();
            self::assertFalse($result['ok']);
            self::assertContains('account_settings.actor_id: invalid or orphaned reference', $result['errors']);
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }
}
