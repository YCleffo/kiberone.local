<?php

namespace backend\controllers;

use Yii;
use yii\web\Controller;
use yii\web\ErrorAction;
use yii\web\HttpException;
use yii\web\Response;

class SiteController extends Controller
{
    public function actionError()
    {
        $request = Yii::$app->request;
        if (!preg_match('~^api(?:/|$)~', trim((string)$request->pathInfo, '/'))
            && !preg_match('~^api(?:/|$)~', trim((string)$request->get('r', ''), '/'))) {
            return (new ErrorAction('error', $this))->run();
        }

        $exception = Yii::$app->errorHandler->exception;
        $status = $exception instanceof HttpException ? $exception->statusCode : 500;
        [$code, $message] = match ($status) {
            400 => ['bad_request', 'Некорректный запрос.'],
            401 => ['unauthorized', 'Требуется авторизация.'],
            403 => ['forbidden', 'Доступ запрещён.'],
            404 => ['not_found', 'Ресурс не найден.'],
            405 => ['method_not_allowed', 'Метод не поддерживается.'],
            413 => ['payload_too_large', 'Запрос слишком большой.'],
            422 => ['validation_error', 'Некорректные данные.'],
            429 => ['too_many_requests', 'Слишком много запросов.'],
            default => ['server_error', 'Не удалось выполнить запрос.'],
        };
        Yii::$app->response->format = Response::FORMAT_JSON;
        Yii::$app->response->statusCode = $status;
        return ['success' => false, 'error' => ['code' => $code, 'message' => $message, 'fields' => []]];
    }
}
