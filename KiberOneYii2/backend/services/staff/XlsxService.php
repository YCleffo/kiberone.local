<?php

namespace backend\services\staff;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use ZipArchive;

final class XlsxService
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_ROWS = 1000;
    private const MAX_ENTRY_BYTES = 20 * 1024 * 1024;
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @param array<int,string> $headers
     * @param array<int,array<int,mixed>|array<string,mixed>> $rows
     */
    public function build(array $headers, array $rows, string $sheetName = 'Sheet1'): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Не удалось сформировать XLSX: расширение ZipArchive недоступно.');
        }

        $sheetName = $this->sanitizeSheetName($sheetName);
        $allRows = [array_values($headers)];
        foreach ($rows as $row) {
            $allRows[] = is_array($row) ? array_values($row) : [$row];
        }

        $sharedStrings = [];
        $sharedIndex = [];
        $sheetRowsXml = '';
        $cellCount = 0;

        foreach ($allRows as $rowOffset => $rowValues) {
            $rowNumber = $rowOffset + 1;
            $cellsXml = '';
            foreach ($rowValues as $colOffset => $value) {
                $text = $this->stringifyValue($value);
                if (!array_key_exists($text, $sharedIndex)) {
                    $sharedIndex[$text] = count($sharedStrings);
                    $sharedStrings[] = $text;
                }
                $cellRef = $this->columnLetters($colOffset + 1) . $rowNumber;
                $cellsXml .= '<c r="' . $cellRef . '" t="s"><v>' . $sharedIndex[$text] . '</v></c>';
                $cellCount++;
            }
            $sheetRowsXml .= '<row r="' . $rowNumber . '">' . $cellsXml . '</row>';
        }

        $sharedXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="' . self::MAIN_NS . '" count="' . $cellCount . '" uniqueCount="' . count($sharedStrings) . '">';
        foreach ($sharedStrings as $string) {
            $sharedXml .= '<si><t xml:space="preserve">' . $this->escapeXml($string) . '</t></si>';
        }
        $sharedXml .= '</sst>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::MAIN_NS . '">'
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . '</worksheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . self::MAIN_NS . '" xmlns:r="' . self::REL_NS . '">'
            . '<sheets><sheet name="' . $this->escapeXml($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>';

        $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '</Types>';

        $entries = [
            '[Content_Types].xml' => $contentTypesXml,
            '_rels/.rels' => $rootRelsXml,
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => $workbookRelsXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
            'xl/sharedStrings.xml' => $sharedXml,
        ];

        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kiberone_xlsx_' . bin2hex(random_bytes(8));
        if (!mkdir($tempDir, 0700)) {
            throw new RuntimeException('Не удалось сформировать XLSX-файл.');
        }
        $tempFile = $tempDir . DIRECTORY_SEPARATOR . 'workbook.xlsx';

        $zip = new ZipArchive();
        $opened = false;
        try {
            $openResult = $zip->open($tempFile, ZipArchive::CREATE | ZipArchive::EXCL);
            if ($openResult !== true) {
                throw new RuntimeException('Не удалось сформировать XLSX-файл.');
            }
            $opened = true;
            foreach ($entries as $name => $content) {
                if (!$zip->addFromString($name, $content)) {
                    throw new RuntimeException('Не удалось сформировать XLSX-файл.');
                }
            }
            if (!$zip->close()) {
                $opened = false;
                throw new RuntimeException('Не удалось сформировать XLSX-файл.');
            }
            $opened = false;

            $binary = @file_get_contents($tempFile);
            if (!is_string($binary) || $binary === '') {
                throw new RuntimeException('Не удалось сформировать XLSX-файл.');
            }

            return $binary;
        } finally {
            if ($opened) {
                try { @$zip->close(); } catch (\Throwable) { /* preserve original failure */ }
            }
            @unlink($tempFile);
            @rmdir($tempDir);
        }
    }

    /**
     * @return array<int,array<string,string>>
     */
    public function parse(string $binary): array
    {
        $parsed = $this->parseWithHeaders($binary);

        return $parsed['rows'];
    }

    /**
     * @return array{headers: array<int,string>, rows: array<int,array<string,string>>}
     */
    public function parseWithHeaders(string $binary): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Не удалось прочитать XLSX: расширение ZipArchive недоступно.');
        }
        if ($binary === '') {
            throw new RuntimeException('XLSX-файл пуст.');
        }
        if (strlen($binary) > self::MAX_BYTES) {
            throw new RuntimeException('XLSX-файл слишком большой (максимум 10 МБ).');
        }
        if (strncmp($binary, "PK\x03\x04", 4) !== 0) {
            throw new RuntimeException('Некорректный XLSX-файл: файл не является ZIP-архивом.');
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'kiberone_xlsx_');
        if ($tempFile === false) {
            throw new RuntimeException('Не удалось прочитать XLSX-файл.');
        }

        $zip = new ZipArchive();
        $opened = false;
        try {
            if (@file_put_contents($tempFile, $binary) === false) {
                throw new RuntimeException('Не удалось прочитать XLSX-файл.');
            }
            $openResult = $zip->open($tempFile);
            if ($openResult !== true) {
                throw new RuntimeException('Некорректный XLSX-файл: не удалось открыть архив.');
            }
            $opened = true;

            $worksheetPath = $this->resolveWorksheetPath($zip);
            $sheetXml = $this->readZipEntry($zip, $worksheetPath);
            if ($sheetXml === null) {
                throw new RuntimeException('В XLSX-файле не найден лист с данными.');
            }

            $sharedStrings = [];
            $sharedXml = $this->readZipEntry($zip, 'xl/sharedStrings.xml');
            if ($sharedXml !== null) {
                $sharedStrings = $this->parseSharedStrings($sharedXml);
            }

            return $this->parseWorksheet($sheetXml, $sharedStrings);
        } finally {
            if ($opened) {
                $zip->close();
            }
            @unlink($tempFile);
        }
    }

    private function sanitizeSheetName(string $sheetName): string
    {
        $sheetName = str_replace(['\\', '/', '?', '*', '[', ']', ':'], '', $sheetName);
        $sheetName = trim($sheetName);
        $sheetName = trim($sheetName, "'");
        $sheetName = trim($sheetName);
        if ($sheetName === '') {
            return 'Sheet1';
        }
        if (mb_strlen($sheetName, 'UTF-8') > 31) {
            $sheetName = trim(mb_substr($sheetName, 0, 31, 'UTF-8'));
        }

        return $sheetName === '' ? 'Sheet1' : $sheetName;
    }

    private function stringifyValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_scalar($value)) {
            return (string)$value;
        }

        return '';
    }

    private function escapeXml(string $value): string
    {
        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        $clean = preg_replace(
            '/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            $value
        );
        if ($clean === null) {
            $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $value) ?? '';
        }

        return htmlspecialchars($clean, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function columnLetters(int $columnNumber): string
    {
        $letters = '';
        $number = max(1, $columnNumber);
        while ($number > 0) {
            $number--;
            $letters = chr(65 + ($number % 26)) . $letters;
            $number = intdiv($number, 26);
        }

        return $letters;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    private function resolveWorksheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbookXml = $this->readZipEntry($zip, 'xl/workbook.xml');
        if ($workbookXml !== null) {
            $relsXml = $this->readZipEntry($zip, 'xl/_rels/workbook.xml.rels');
            if ($relsXml !== null) {
                $workbook = $this->loadXml($workbookXml);
                $rels = $this->loadXml($relsXml);
                $sheet = $this->findFirstElement($workbook->documentElement, 'sheet');
                $relationshipId = '';
                if ($sheet !== null) {
                    $relationshipId = trim($sheet->getAttributeNS(self::REL_NS, 'id'));
                    if ($relationshipId === '') {
                        $relationshipId = trim($sheet->getAttribute('r:id'));
                    }
                    if ($relationshipId === '') {
                        foreach ($sheet->attributes as $attribute) {
                            if ($attribute->localName === 'id') {
                                $relationshipId = trim($attribute->value);
                                break;
                            }
                        }
                    }
                }
                if ($relationshipId !== '') {
                    $target = '';
                    foreach ($rels->getElementsByTagName('*') as $relationship) {
                        if ($relationship->localName !== 'Relationship') {
                            continue;
                        }
                        if (trim($relationship->getAttribute('Id')) === $relationshipId) {
                            $target = trim($relationship->getAttribute('Target'));
                            break;
                        }
                    }
                    foreach ($this->candidateWorksheetPaths($target) as $candidate) {
                        if ($zip->locateName($candidate) !== false) {
                            return $candidate;
                        }
                    }
                }
            }
        }

        if ($zip->locateName($fallback) !== false) {
            return $fallback;
        }

        throw new RuntimeException('В XLSX-файле не найден лист с данными.');
    }

    /**
     * @return array<int,string>
     */
    private function candidateWorksheetPaths(string $target): array
    {
        $target = str_replace('\\', '/', trim($target));
        if ($target === '') {
            return [];
        }
        $candidates = [];
        if ($target[0] === '/') {
            $candidates[] = $this->normalizeZipPath(ltrim($target, '/'));
        } else {
            $candidates[] = $this->normalizeZipPath('xl/' . $target);
            $candidates[] = $this->normalizeZipPath($target);
        }

        return array_values(array_unique($candidates));
    }

    private function normalizeZipPath(string $path): string
    {
        $segments = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    private function readZipEntry(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if (isset($stat['size']) && (int)$stat['size'] > self::MAX_ENTRY_BYTES) {
            throw new RuntimeException('XLSX-файл слишком большой.');
        }
        $contents = $zip->getFromName($name);
        if ($contents === false) {
            return null;
        }
        if (strlen($contents) > self::MAX_ENTRY_BYTES) {
            throw new RuntimeException('XLSX-файл слишком большой.');
        }

        return $contents;
    }

    private function loadXml(string $xml): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('Некорректный XLSX-файл: недопустимое содержимое XML.');
        }

        $previous = libxml_use_internal_errors(true);
        $ok = false;
        try {
            $document = new DOMDocument();
            $ok = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$ok) {
            throw new RuntimeException('Некорректный XLSX-файл: повреждённые XML-данные.');
        }

        return $document;
    }

    /**
     * @return array<int,string>
     */
    private function parseSharedStrings(string $xml): array
    {
        $document = $this->loadXml($xml);
        $strings = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            if ($element->localName !== 'si') {
                continue;
            }
            $strings[] = $this->collectText($element);
        }

        return $strings;
    }

    /**
     * @param array<int,string> $sharedStrings
     * @return array{headers: array<int,string>, rows: array<int,array<string,string>>}
     */
    private function parseWorksheet(string $xml, array $sharedStrings): array
    {
        $document = $this->loadXml($xml);
        $sheetData = $this->findFirstElement($document->documentElement, 'sheetData');
        if ($sheetData === null) {
            throw new RuntimeException('XLSX-файл не содержит корректных заголовков.');
        }

        $rawRows = [];
        foreach ($sheetData->childNodes as $rowNode) {
            if (!$rowNode instanceof DOMElement || $rowNode->localName !== 'row') {
                continue;
            }
            $cells = [];
            $currentColumn = 0;
            foreach ($rowNode->childNodes as $cellNode) {
                if (!$cellNode instanceof DOMElement || $cellNode->localName !== 'c') {
                    continue;
                }
                $column = null;
                $ref = trim($cellNode->getAttribute('r'));
                if ($ref !== '' && preg_match('/^([A-Za-z]+)[0-9]+$/', $ref, $matches)) {
                    $column = $this->columnIndex($matches[1]);
                }
                if ($column === null) {
                    $column = $currentColumn;
                }
                $currentColumn = $column + 1;
                $cells[$column] = $this->parseCellValue($cellNode, $sharedStrings);
            }
            $rawRows[] = $cells;
        }

        $headerCells = null;
        $headerRowIndex = -1;
        foreach ($rawRows as $index => $cells) {
            $hasValue = false;
            foreach ($cells as $value) {
                if (trim((string)$value) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if ($hasValue) {
                $headerCells = $cells;
                $headerRowIndex = $index;
                break;
            }
        }
        if ($headerCells === null) {
            throw new RuntimeException('XLSX-файл не содержит корректных заголовков.');
        }

        $headersByColumn = [];
        $headers = [];
        $seenHeaders = [];
        foreach ($headerCells as $column => $value) {
            $header = $this->normalizeHeader((string)$value);
            if ($header === '') {
                continue;
            }
            if (isset($seenHeaders[$header])) {
                throw new RuntimeException('Повторяющийся заголовок колонки: ' . $header . '.');
            }
            $seenHeaders[$header] = true;
            $headersByColumn[$column] = $header;
            $headers[] = $header;
        }
        if ($headersByColumn === []) {
            throw new RuntimeException('XLSX-файл не содержит корректных заголовков.');
        }

        $rows = [];
        foreach ($rawRows as $index => $cells) {
            if ($index <= $headerRowIndex) {
                continue;
            }
            $data = [];
            $hasValue = false;
            foreach ($headersByColumn as $column => $header) {
                $value = trim((string)($cells[$column] ?? ''));
                $data[$header] = $value;
                if ($value !== '') {
                    $hasValue = true;
                }
            }
            if (!$hasValue) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new RuntimeException('Слишком много строк в XLSX-файле (максимум ' . self::MAX_ROWS . ').');
            }
            $rows[] = $data;
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param array<int,string> $sharedStrings
     */
    private function parseCellValue(DOMElement $cell, array $sharedStrings): string
    {
        $type = trim($cell->getAttribute('t'));
        if ($type === 'inlineStr') {
            $inline = $this->findFirstElement($cell, 'is');

            return $inline !== null ? $this->collectText($inline) : '';
        }

        $valueElement = $this->findFirstElement($cell, 'v');
        $rawValue = $valueElement !== null ? (string)$valueElement->textContent : null;
        if ($type === 's') {
            if ($rawValue === null) {
                return '';
            }
            $trimmed = trim($rawValue);
            if (!preg_match('/^\d+$/', $trimmed)) {
                return '';
            }
            $index = (int)$trimmed;

            return array_key_exists($index, $sharedStrings) ? (string)$sharedStrings[$index] : '';
        }
        if ($rawValue !== null) {
            return $rawValue;
        }
        $inline = $this->findFirstElement($cell, 'is');
        if ($inline !== null) {
            return $this->collectText($inline);
        }

        return '';
    }

    private function collectText(DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'rPh') {
                continue;
            }
            if ($child->localName === 't') {
                $text .= $child->textContent;
            } else {
                $text .= $this->collectText($child);
            }
        }

        return $text;
    }

    private function findFirstElement(?DOMNode $node, string $localName): ?DOMElement
    {
        if ($node === null) {
            return null;
        }
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === $localName) {
                return $child;
            }
            $found = $this->findFirstElement($child, $localName);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function normalizeHeader(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;

        return mb_strtolower(trim($value), 'UTF-8');
    }
}
