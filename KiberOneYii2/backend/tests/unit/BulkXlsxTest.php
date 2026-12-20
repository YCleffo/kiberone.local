<?php

namespace backend\tests\unit;

use app\models\Groups;
use app\models\Users;
use backend\controllers\api\v1\staff\BulkController;
use backend\services\staff\BulkStudentService;
use backend\services\staff\XlsxService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yii;
use ZipArchive;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class BulkXlsxTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetFunctionalState();
        $this->beginFunctionalTransaction();
    }

    protected function tearDown(): void
    {
        $this->rollbackFunctionalTransaction();
        $this->resetFunctionalState();
        parent::tearDown();
    }

    public function testXlsxServiceBuildParseRoundtripWithUnicodeSpecialCharsAndWideColumns(): void
    {
        $headers = [];
        for ($i = 1; $i <= 30; $i++) {
            $headers[] = 'col_' . $i;
        }
        $rowOne = array_fill(0, 30, '');
        $rowOne[0] = 'Иван';
        $rowOne[1] = 'Петров & Ко';
        $rowOne[2] = 'ivan@example.com';
        $rowOne[3] = '+7 (999) 123-45-67';
        $rowOne[4] = 'строка "в кавычках" <tag> & 😀';
        $rowOne[29] = 'значение в дальней колонке';

        $rowTwo = array_fill(0, 30, '');
        $rowTwo[1] = 'Пётр';
        $rowTwo[2] = 'petr@example.com';
        $rowTwo[4] = '😀 <&> "test"';
        $rowTwo[29] = 'AA-колонка';

        $service = new XlsxService();
        $binary = $service->build($headers, [$rowOne, $rowTwo], 'Ученики <тест> & "1"');

        $this->assertStringStartsWith("PK\x03\x04", $binary);

        $tempFile = tempnam(sys_get_temp_dir(), 'bulkxlsxtest_');
        $this->assertIsString($tempFile);
        try {
            $this->assertGreaterThan(0, file_put_contents($tempFile, $binary));
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($tempFile) === true);
            foreach ([
                '[Content_Types].xml',
                '_rels/.rels',
                'xl/workbook.xml',
                'xl/_rels/workbook.xml.rels',
                'xl/worksheets/sheet1.xml',
                'xl/sharedStrings.xml',
            ] as $entry) {
                $this->assertNotFalse($zip->locateName($entry), 'Missing ZIP entry: ' . $entry);
            }
            $zip->close();
        } finally {
            @unlink($tempFile);
        }

        $parsed = $service->parse($binary);
        $this->assertCount(2, $parsed);
        $this->assertSame('Иван', $parsed[0]['col_1']);
        $this->assertSame('Петров & Ко', $parsed[0]['col_2']);
        $this->assertSame('строка "в кавычках" <tag> & 😀', $parsed[0]['col_5']);
        $this->assertSame('значение в дальней колонке', $parsed[0]['col_30']);
        $this->assertSame('', $parsed[0]['col_10']);
        $this->assertSame('Пётр', $parsed[1]['col_2']);
        $this->assertSame('😀 <&> "test"', $parsed[1]['col_5']);
        $this->assertSame('AA-колонка', $parsed[1]['col_30']);
    }

    public function testXlsxServiceParsesSparseCellsRichStringsFormulasAndCustomWorksheetPath(): void
    {
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Данные" sheetId="1" r:id="rId7"/></sheets>'
            . '</workbook>';
        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId7"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="worksheets/custom.xml"/>'
            . '</Relationships>';
        $sharedStrings = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="3" uniqueCount="3">'
            . '<si><t>Email</t></si>'
            . '<si><r><t>ivan@</t></r><r><t>example.com</t></r></si>'
            . '<si><t>petr@example.com</t></si>'
            . '</sst>';
        $header = "\xEF\xBB\xBF  First_Name  ";
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1">'
            . '<c r="A1" t="inlineStr"><is><t xml:space="preserve">' . $header . '</t></is></c>'
            . '<c r="C1" t="s"><v>0</v></c>'
            . '<c r="AA1" t="inlineStr"><is><t>Note</t></is></c>'
            . '</row>'
            . '<row r="2">'
            . '<c r="A2" t="inlineStr"><is><r><t xml:space="preserve">Иван </t></r><r><t>Иванов</t></r></is></c>'
            . '<c r="C2" t="s"><v>1</v></c>'
            . '<c r="AA2" t="str"><f>A2</f><v>формула &amp; 😀</v></c>'
            . '</row>'
            . '<row r="3"/>'
            . '<row r="4">'
            . '<c r="A4"><v>5.0</v></c>'
            . '<c r="C4" t="s"><v>2</v></c>'
            . '</row>'
            . '</sheetData></worksheet>';

        $binary = $this->zipEntries([
            'xl/workbook.xml' => $workbook,
            'xl/_rels/workbook.xml.rels' => $workbookRels,
            'xl/sharedStrings.xml' => $sharedStrings,
            'xl/worksheets/custom.xml' => $sheet,
        ]);

        $service = new XlsxService();
        $parsed = $service->parse($binary);
        $this->assertCount(2, $parsed);
        $this->assertSame(['first_name', 'email', 'note'], array_keys($parsed[0]));
        $this->assertSame('Иван Иванов', $parsed[0]['first_name']);
        $this->assertSame('ivan@example.com', $parsed[0]['email']);
        $this->assertSame('формула & 😀', $parsed[0]['note']);
        $this->assertSame('5.0', $parsed[1]['first_name']);
        $this->assertSame('petr@example.com', $parsed[1]['email']);
        $this->assertSame('', $parsed[1]['note']);
    }

    public function testXlsxServiceRejectsInvalidAndUnsafeFiles(): void
    {
        $service = new XlsxService();

        try {
            $service->parse('not an xlsx file');
            $this->fail('Expected RuntimeException for non-zip input.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('XLSX', $exception->getMessage());
            $this->assertStringContainsString('ZIP', $exception->getMessage());
        }

        try {
            $service->parse("PK\x03\x04broken-archive");
            $this->fail('Expected RuntimeException for corrupt archive.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('XLSX', $exception->getMessage());
        }

        $unsafeSheet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1"><c r="A1" t="inlineStr"><is><t>&xxe;</t></is></c></row>'
            . '</sheetData></worksheet>';
        $unsafeBinary = $this->zipEntries(['xl/worksheets/sheet1.xml' => $unsafeSheet]);
        try {
            $service->parse($unsafeBinary);
            $this->fail('Expected RuntimeException for DOCTYPE/ENTITY XML.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('XML', $exception->getMessage());
        }
    }

    public function testBulkServiceExportsStudentsAndGroupsAsXlsx(): void
    {
        $admin = $this->createAdmin('admin');
        $group = $this->createGroup('XlsxExportGroup');
        $student = $this->createStudent('xlsxexport');
        $this->attachStudentToGroup($student, $group);

        $service = new BulkStudentService();
        $studentsResult = $service->exportStudents($admin, [
            'format' => 'xlsx',
            'group_id' => (string)$group->id,
        ]);
        $this->assertTrue($studentsResult['success']);
        $this->assertSame('xlsx', $studentsResult['format']);
        $this->assertStringStartsWith("PK\x03\x04", $studentsResult['content']);
        $this->assertMatchesRegularExpression('/^students-\d{8}-\d{6}\.xlsx$/', $studentsResult['filename']);
        $this->assertSame(1, $studentsResult['count']);

        $parsedStudents = (new XlsxService())->parse($studentsResult['content']);
        $this->assertCount(1, $parsedStudents);
        $this->assertSame((string)$student->id, $parsedStudents[0]['id']);
        $this->assertSame((string)$student->email, $parsedStudents[0]['email']);
        $this->assertSame((string)$group->id, $parsedStudents[0]['group_id']);
        $this->assertSame($group->name, $parsedStudents[0]['group_name']);

        $groupsResult = $service->exportGroups($admin, [
            'fmt' => 'XLSX',
            'group_id' => (string)$group->id,
        ]);
        $this->assertTrue($groupsResult['success']);
        $this->assertSame('xlsx', $groupsResult['format']);
        $this->assertStringStartsWith("PK\x03\x04", $groupsResult['content']);
        $this->assertMatchesRegularExpression('/^groups-\d{8}-\d{6}\.xlsx$/', $groupsResult['filename']);

        $parsedGroups = (new XlsxService())->parse($groupsResult['content']);
        $this->assertCount(1, $parsedGroups);
        $this->assertSame($group->name, $parsedGroups[0]['name']);
        $this->assertSame('1', $parsedGroups[0]['student_count']);

        $csvResult = $service->exportGroups($admin, ['group_id' => (string)$group->id]);
        $this->assertTrue($csvResult['success']);
        $this->assertSame('csv', $csvResult['format']);
        $this->assertStringEndsWith('.csv', $csvResult['filename']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvResult['content']);
    }

    public function testBulkServiceImportsGroupsAndStudentsFromXlsxWithDryRunAndRealImport(): void
    {
        $admin = $this->createAdmin('admin');

        $groupToken = bin2hex(random_bytes(4));
        $groupDay = 'Вторник-' . $groupToken;
        $groupTime = '18:30';
        $groupName = $groupDay . ' ' . $groupTime;
        $groupHeaders = ['id', 'name', 'day', 'time', 'description', 'student_count'];
        $groupRows = [['', $groupName, $groupDay, $groupTime, 'Описание группы', '0']];
        $groupXlsx = (new XlsxService())->build($groupHeaders, $groupRows);
        $service = new BulkStudentService();

        $groupDry = $service->importGroups($admin, ['dry_run' => '1'], $groupXlsx);
        $this->assertTrue($groupDry['success']);
        $this->assertTrue($groupDry['dry_run']);
        $this->assertSame(1, $groupDry['summary']['would_create']);
        $this->assertSame(0, $groupDry['summary']['failed']);
        $this->assertSame([], $groupDry['summary']['errors']);

        $groupReal = $service->importGroups($admin, [], $groupXlsx);
        $this->assertTrue($groupReal['success']);
        $this->assertFalse($groupReal['dry_run']);
        $this->assertSame(1, $groupReal['summary']['created']);
        $this->assertSame(0, $groupReal['summary']['failed']);

        $createdGroup = Groups::find()->where(['name' => $groupName])->one();
        $this->assertInstanceOf(Groups::class, $createdGroup);
        $this->assertSame($groupDay, $createdGroup->day);
        $this->assertSame($groupTime, $createdGroup->time);

        $groupUpdateRows = [[
            (string)$createdGroup->id . '.0',
            $groupName,
            $groupDay,
            '19:00',
            'Новое описание',
            '0',
        ]];
        $groupUpdateXlsx = (new XlsxService())->build($groupHeaders, $groupUpdateRows);
        $groupUpdateDry = $service->importGroups($admin, ['dry_run' => true], $groupUpdateXlsx);
        $this->assertTrue($groupUpdateDry['success']);
        $this->assertSame(1, $groupUpdateDry['summary']['would_update']);
        $this->assertSame(0, $groupUpdateDry['summary']['failed']);
        $this->assertSame([], $groupUpdateDry['summary']['errors']);

        $email = 'xlsximport_' . bin2hex(random_bytes(4)) . '@functional.test';
        $studentHeaders = [
            'id',
            'first_name',
            'last_name',
            'birthdate',
            'email',
            'phone_number',
            'group_id',
            'group_name',
            'contract',
            'status',
        ];
        $studentRows = [[
            '',
            'Анна',
            'Импортова',
            '15.03.2010',
            $email,
            '+7 900 000-00-00',
            (string)$createdGroup->id . '.0',
            $groupName,
            'Yes',
            'active',
        ]];
        $studentXlsx = (new XlsxService())->build($studentHeaders, $studentRows);

        $studentDry = $service->importStudents($admin, ['dry_run' => '1'], $studentXlsx);
        $this->assertTrue($studentDry['success']);
        $this->assertTrue($studentDry['dry_run']);
        $this->assertSame(1, $studentDry['summary']['total']);
        $this->assertSame(1, $studentDry['summary']['would_create']);
        $this->assertSame(0, $studentDry['summary']['failed']);
        $this->assertSame([], $studentDry['summary']['errors']);
        $this->assertSame([], $studentDry['credentials']);

        $studentReal = $service->importStudents($admin, [], $studentXlsx);
        $this->assertTrue($studentReal['success']);
        $this->assertSame(1, $studentReal['summary']['created']);
        $this->assertSame(0, $studentReal['summary']['failed']);
        $this->assertCount(1, $studentReal['credentials']);
        $this->assertSame($email, $studentReal['credentials'][0]['email']);
        $this->assertNotSame('', $studentReal['credentials'][0]['tempPassword']);

        $createdStudent = Users::find()->where(['email' => $email])->one();
        $this->assertInstanceOf(Users::class, $createdStudent);

        $studentUpdateRows = [[
            (string)$createdStudent->id . '.0',
            'Анна2',
            'Импортова',
            '15.03.2010',
            $email,
            '',
            (string)$createdGroup->id . '.0',
            $groupName,
            'Yes',
            'active',
        ]];
        $studentUpdateXlsx = (new XlsxService())->build($studentHeaders, $studentUpdateRows);
        $studentUpdateDry = $service->importStudents($admin, ['dry_run' => true], $studentUpdateXlsx);
        $this->assertTrue($studentUpdateDry['success']);
        $this->assertSame(1, $studentUpdateDry['summary']['would_update']);
        $this->assertSame(0, $studentUpdateDry['summary']['failed']);
        $this->assertSame([], $studentUpdateDry['summary']['errors']);
    }

    public function testBulkServiceReturnsValidationErrorsForInvalidXlsxAndMissingHeaders(): void
    {
        $admin = $this->createAdmin('admin');
        $service = new BulkStudentService();

        $invalid = $service->importStudents($admin, ['dry_run' => true], "PK\x03\x04broken", 'students.xlsx');
        $this->assertFalse($invalid['success']);
        $this->assertSame(422, $invalid['status']);
        $this->assertStringContainsString('XLSX', $invalid['message']);

        $notZip = $service->importStudents($admin, [], 'plain text', 'students.xlsx');
        $this->assertFalse($notZip['success']);
        $this->assertSame(422, $notZip['status']);
        $this->assertStringContainsString('ZIP', $notZip['message']);

        $missingHeadersXlsx = (new XlsxService())->build(
            ['first_name'],
            [['Иван']]
        );
        $missing = $service->importStudents($admin, ['dry_run' => true], $missingHeadersXlsx);
        $this->assertFalse($missing['success']);
        $this->assertSame(422, $missing['status']);
        $this->assertSame(['last_name'], $missing['errors']['headers']);

        $missingGroupHeadersXlsx = (new XlsxService())->build(['name'], [['Группа']]);
        $missingGroup = $service->importGroups($admin, ['dry_run' => true], $missingGroupHeadersXlsx);
        $this->assertFalse($missingGroup['success']);
        $this->assertSame(422, $missingGroup['status']);
        $this->assertSame(['day', 'time'], $missingGroup['errors']['headers']);
    }

    public function testBulkImportAcceptsTwoStudentsWithoutEmail(): void
    {
        $admin = $this->createAdmin('admin');
        $service = new BulkStudentService();
        $xlsx = (new XlsxService())->build(
            ['first_name', 'last_name'],
            [['Minimal', 'BulkOne'], ['Minimal', 'BulkTwo']]
        );

        $result = $service->importStudents($admin, [], $xlsx, 'students.xlsx');
        self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
        self::assertSame(2, $result['summary']['created']);
        foreach (['BulkOne', 'BulkTwo'] as $name) {
            $student = Users::findOne(['first_name' => 'Minimal', 'last_name' => $name]);
            self::assertNotNull($student);
            self::assertNull($student->email);
            self::assertNull($student->email_normalized);
            self::assertSame(Users::DEFAULT_CONTRACT, $student->contract);
            self::assertSame(Users::DEFAULT_STATUS, $student->status);
        }
    }

    public function testBulkControllerReturnsXlsxAndCsvDownloadHeadersAndRejectsUnsupportedFormat(): void
    {
        $admin = $this->createAdmin('admin');
        $group = $this->createGroup('ControllerGroup');

        Yii::$app->request->setQueryParams([
            'format' => 'xlsx',
            'group_id' => (string)$group->id,
        ]);
        $controller = $this->makeStaffController(BulkController::class, $admin);
        $content = $controller->actionExportGroups();
        $this->assertIsString($content);
        $this->assertStringStartsWith("PK\x03\x04", $content);
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            Yii::$app->response->headers->get('Content-Type')
        );
        $this->assertStringContainsString(
            '.xlsx',
            (string)Yii::$app->response->headers->get('Content-Disposition')
        );
        $this->assertSame('nosniff', Yii::$app->response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString(
            'no-store',
            (string)Yii::$app->response->headers->get('Cache-Control')
        );

        $this->resetFunctionalState();
        Yii::$app->request->setQueryParams([
            'format' => 'csv',
            'group_id' => (string)$group->id,
        ]);
        $csvController = $this->makeStaffController(BulkController::class, $admin);
        $csv = $csvController->actionExportGroups();
        $this->assertIsString($csv);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame(
            'text/csv; charset=UTF-8',
            Yii::$app->response->headers->get('Content-Type')
        );
        $this->assertStringContainsString(
            '.csv',
            (string)Yii::$app->response->headers->get('Content-Disposition')
        );

        $this->resetFunctionalState();
        Yii::$app->request->setQueryParams(['format' => 'pdf']);
        $badController = $this->makeStaffController(BulkController::class, $admin);
        $bad = $badController->actionExportGroups();
        $this->assertIsArray($bad);
        $this->assertSame(422, Yii::$app->response->statusCode);
        $this->assertSame('validation_error', $bad['error']['code'] ?? null);
    }

    /**
     * @param array<string,string> $entries
     */
    private function zipEntries(array $entries): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'bulkxlsxtest_');
        $this->assertIsString($tempFile);
        $zip = new ZipArchive();
        try {
            $this->assertTrue($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            foreach ($entries as $name => $content) {
                $this->assertTrue($zip->addFromString($name, $content));
            }
            $this->assertTrue($zip->close());
            $binary = file_get_contents($tempFile);
            $this->assertIsString($binary);

            return $binary;
        } finally {
            @unlink($tempFile);
        }
    }
}
