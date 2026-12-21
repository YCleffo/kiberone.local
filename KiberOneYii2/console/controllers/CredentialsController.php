<?php

namespace console\controllers;

use backend\services\auth\PasswordGenerator;
use backend\services\auth\PasswordService;
use RuntimeException;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

final class CredentialsController extends Controller
{
    /** @var bool|string */
    public $all = false;
    /** @var string */
    public $path = '';
    /** @var int|string */
    public $length = PasswordGenerator::DEFAULT_LENGTH;

    /**
     * @param string $actionID
     */
    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['all', 'path', 'length']);
    }

    public function actionGenerateStudents(): int
    {
        $length = (int)$this->length;
        if ($length < 8) {
            $this->stderr("Длина пароля должна быть не менее 8 символов.\n");
            return ExitCode::USAGE;
        }

        $includeAll = filter_var($this->all, FILTER_VALIDATE_BOOLEAN);
        $targetPath = trim((string)$this->path);
        if ($targetPath === '') {
            $targetPath = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'kiberone_credentials.xlsx';
        }

        $db = Yii::$app->db;
        $sql = "SELECT u.`id`, u.`first_name`, u.`last_name`, u.`email`, g.`name` AS group_name
                FROM `users` u
                LEFT JOIN `student_group_memberships` sgm
                    ON sgm.`student_id` = u.`id`
                    AND sgm.`status` = 'active'
                    AND sgm.`left_at` IS NULL
                LEFT JOIN `groups` g ON g.`id` = sgm.`group_id`";
        $params = [];
        if (!$includeAll) {
            $sql .= " WHERE (u.`email` LIKE :local_domain OR u.`email` LIKE :local_suffix OR u.`email` IS NULL OR u.`email` = '')";
            $params[':local_domain'] = '%@kiberone.local';
            $params[':local_suffix'] = '%.local';
        }
        $sql .= " ORDER BY u.`id` ASC";

        $users = $db->createCommand($sql, $params)->queryAll();
        $schema = $db->getSchema()->getTableSchema('users', true);
        $hasMustChange = $schema !== null && $schema->getColumn('must_change') !== null;

        $studentRows = [];
        foreach ($users as $user) {
            $email = trim((string)($user['email'] ?? ''));
            if (!$includeAll && !PasswordService::isPlaceholderEmail($email)) {
                continue;
            }
            $password = PasswordGenerator::generate($length);
            if (!PasswordGenerator::isValid($password, 8)) {
                $this->stderr("Сгенерирован некорректный пароль для пользователя #{$user['id']}.\n");
                return ExitCode::SOFTWARE;
            }
            $studentRows[] = [
                'id' => (int)$user['id'],
                'full_name' => trim((string)$user['first_name'] . ' ' . (string)$user['last_name']),
                'group' => (string)($user['group_name'] ?? ''),
                'email' => $email,
                'password' => $password,
                'hash' => Yii::$app->security->generatePasswordHash($password),
            ];
        }

        $adminRows = [];
        $admins = $db->createCommand(
            "SELECT `id`, `first_name`, `last_name`, `email`, `role` FROM `admins` ORDER BY `id` ASC"
        )->queryAll();
        foreach ($admins as $admin) {
            $adminRows[] = [
                'id' => (int)$admin['id'],
                'full_name' => trim((string)$admin['first_name'] . ' ' . (string)$admin['last_name']),
                'email' => (string)$admin['email'],
                'role' => (string)($admin['role'] ?? ''),
                'password' => 'не изменялся',
            ];
        }

        $transaction = $db->beginTransaction();
        try {
            $updated = 0;
            foreach ($studentRows as $row) {
                $attributes = ['password' => $row['hash']];
                if ($hasMustChange) {
                    $attributes['must_change'] = 1;
                }
                $updated += $db->createCommand()->update('users', $attributes, ['id' => $row['id']])->execute();
            }

            $writtenPath = $this->writeWorkbook($targetPath, $studentRows, $adminRows);
            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            $this->stderr('Ошибка: ' . $exception->getMessage() . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("Обновлено учеников: {$updated}.\n");
        $this->stdout(
            "Файл: {$writtenPath} (лист «Ученики»: " . count($studentRows)
            . ", лист «Сотрудники»: " . count($adminRows) . ").\n"
        );

        return ExitCode::OK;
    }

    public function actionExportStudents(): int
    {
        return $this->actionGenerateStudents();
    }

    private function writeWorkbook(string $targetPath, array $studentRows, array $adminRows): string
    {
        if (!class_exists(\ZipArchive::class)) {
            return $this->writeCsvFallback($targetPath, $studentRows);
        }

        $studentSheetXml = $this->buildSheetXml(
            ['ID', 'ФИО ученика', 'Группа', 'Email (логин)', 'Пароль'],
            array_map(static fn(array $row): array => [
                $row['id'],
                $row['full_name'],
                $row['group'],
                $row['email'],
                $row['password'],
            ], $studentRows),
            [8, 32, 18, 34, 18]
        );
        $adminSheetXml = $this->buildSheetXml(
            ['ID', 'ФИО сотрудника', 'Email (логин)', 'Роль', 'Пароль'],
            array_map(static fn(array $row): array => [
                $row['id'],
                $row['full_name'],
                $row['email'],
                $row['role'],
                $row['password'],
            ], $adminRows),
            [8, 32, 34, 18, 22]
        );

        $directory = dirname($targetPath);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Не удалось создать директорию для файла: ' . $directory);
        }

        $tempPath = tempnam($directory, 'cred_');
        if ($tempPath === false) {
            throw new RuntimeException('Не удалось создать временный файл в директории: ' . $directory);
        }

        $zip = new \ZipArchive();
        if ($zip->open($tempPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            throw new RuntimeException('Не удалось открыть временный XLSX-архив.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $studentSheetXml);
        $zip->addFromString('xl/worksheets/sheet2.xml', $adminSheetXml);

        if (!$zip->close()) {
            @unlink($tempPath);
            throw new RuntimeException('Не удалось записать XLSX-архив.');
        }

        $this->replaceFile($tempPath, $targetPath);

        return $targetPath;
    }

    private function writeCsvFallback(string $targetPath, array $studentRows): string
    {
        $csvPath = preg_replace('/\.xlsx$/i', '', $targetPath) . '.csv';
        $handle = @fopen($csvPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Не удалось открыть CSV-файл для записи: ' . $csvPath);
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['ID', 'ФИО ученика', 'Группа', 'Email (логин)', 'Пароль'], ';');
        foreach ($studentRows as $row) {
            fputcsv($handle, [
                $row['id'],
                $row['full_name'],
                $row['group'],
                $row['email'],
                $row['password'],
            ], ';');
        }
        fclose($handle);

        return $csvPath;
    }

    private function replaceFile(string $source, string $target): void
    {
        if (file_exists($target)) {
            if (@copy($source, $target)) {
                @unlink($source);
                return;
            }
            @unlink($target);
        }

        if (!@rename($source, $target)) {
            @unlink($source);
            throw new RuntimeException('Не удалось записать файл: ' . $target);
        }
    }

    private function buildSheetXml(array $headers, array $rows, array $widths): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>';

        if ($widths !== []) {
            $xml .= '<cols>';
            foreach ($widths as $index => $width) {
                $number = $index + 1;
                $xml .= '<col min="' . $number . '" max="' . $number . '" width="' . (int)$width . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        $rowNumber = 1;
        $xml .= $this->buildRowXml($headers, $rowNumber++);
        foreach ($rows as $row) {
            $xml .= $this->buildRowXml(array_values($row), $rowNumber++);
        }
        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function buildRowXml(array $values, int $rowNumber): string
    {
        $xml = '<row r="' . $rowNumber . '">';
        foreach (array_values($values) as $index => $value) {
            $cell = $this->columnName($index) . $rowNumber;
            $xml .= '<c r="' . $cell . '" t="inlineStr"><is><t xml:space="preserve">'
                . $this->xmlEscape((string)$value)
                . '</t></is></c>';
        }
        $xml .= '</row>';

        return $xml;
    }

    private function columnName(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $name = chr(65 + $mod) . $name;
            $index = intdiv($index - 1, 26);
        }

        return $name;
    }

    private function xmlEscape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);

        return htmlspecialchars($clean ?? $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="Ученики" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Сотрудники" sheetId="2" r:id="rId2"/>'
            . '</sheets></workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
