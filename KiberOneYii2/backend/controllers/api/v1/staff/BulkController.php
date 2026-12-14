<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\BulkStudentService;
use Yii;
use yii\web\Response;
use yii\web\UploadedFile;

class BulkController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'export-students' => ['GET', 'OPTIONS'],
            'export-groups' => ['GET', 'OPTIONS'],
            'import-students' => ['POST', 'OPTIONS'],
            'import-groups' => ['POST', 'OPTIONS'],
            'reset-passwords' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ]);
    }

    public function actionExportStudents()
    {
        $format = $this->resolveExportFormat();
        if ($format === null) {
            return $this->fail('validation_error', 'Поддерживается только format=csv или format=xlsx.', 422);
        }

        $filters = (array)Yii::$app->request->get();
        $filters['format'] = $format;
        $result = (new BulkStudentService())->exportStudents($this->getActor(), $filters);
        if (empty($result['success'])) {
            return $this->serviceResult($result);
        }

        return $this->downloadResponse(
            (string)$result['content'],
            (string)$result['filename'],
            (string)($result['format'] ?? $format)
        );
    }

    public function actionExportGroups()
    {
        $format = $this->resolveExportFormat();
        if ($format === null) {
            return $this->fail('validation_error', 'Поддерживается только format=csv или format=xlsx.', 422);
        }

        $filters = (array)Yii::$app->request->get();
        $filters['format'] = $format;
        $result = (new BulkStudentService())->exportGroups($this->getActor(), $filters);
        if (empty($result['success'])) {
            return $this->serviceResult($result);
        }

        return $this->downloadResponse(
            (string)$result['content'],
            (string)$result['filename'],
            (string)($result['format'] ?? $format)
        );
    }

    public function actionImportStudents(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $upload = $this->uploadedImport();
        return $this->serviceResult(
            (new BulkStudentService())->importStudents(
                $this->getActor(),
                $body,
                $upload['content'],
                $upload['filename']
            )
        );
    }

    public function actionImportGroups(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $upload = $this->uploadedImport();
        return $this->serviceResult(
            (new BulkStudentService())->importGroups(
                $this->getActor(),
                $body,
                $upload['content'],
                $upload['filename']
            )
        );
    }

    public function actionResetPasswords(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult(
            (new BulkStudentService())->batchResetPasswords($this->getActor(), $body)
        );
    }

    private function resolveExportFormat(): ?string
    {
        $raw = Yii::$app->request->get('format', Yii::$app->request->get('fmt', 'csv'));
        if (!is_scalar($raw)) {
            return null;
        }
        $format = mb_strtolower(trim((string)$raw), 'UTF-8');
        if ($format === '') {
            $format = 'csv';
        }

        return in_array($format, ['csv', 'xlsx'], true) ? $format : null;
    }

    private function uploadedImport(): array
    {
        $file = UploadedFile::getInstanceByName('file');
        if ($file === null) {
            $file = UploadedFile::getInstanceByName('csv');
        }
        if ($file === null) {
            return ['content' => null, 'filename' => null];
        }
        if ($file->getHasError() && (int)$file->error !== UPLOAD_ERR_NO_FILE) {
            return ['content' => null, 'filename' => null];
        }
        $content = @file_get_contents($file->tempName);
        $filename = is_string($file->name) ? $file->name : null;

        return [
            'content' => is_string($content) ? $content : null,
            'filename' => $filename,
        ];
    }

    private function downloadResponse(string $content, string $filename, string $format = 'csv')
    {
        $format = strtolower($format) === 'xlsx' ? 'xlsx' : 'csv';
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $fallbackName = $format === 'xlsx' ? 'export.xlsx' : 'export.csv';
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: $fallbackName;
        $contentType = $format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8';
        $response->headers->set('Content-Type', $contentType);
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $safeName . '"');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $content;
    }
}
