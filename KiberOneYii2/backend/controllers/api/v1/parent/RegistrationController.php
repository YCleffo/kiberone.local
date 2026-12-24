<?php

namespace backend\controllers\api\v1\parent;

use backend\controllers\api\v1\BaseApiController;
use backend\services\parent\ParentRegistrationService;
use backend\services\security\CaptchaService;
use Throwable;
use Yii;

class RegistrationController extends BaseApiController
{
    private const CAPTCHA_ERROR_MESSAGE = 'Проверка безопасности не пройдена. Обновите вопрос и попробуйте снова.';

    public function verbs(): array
    {
        return [
            'register' => ['POST', 'OPTIONS'],
            'find-child' => ['POST', 'OPTIONS'],
            'captcha' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    protected function publicActions(): array
    {
        return array_merge(parent::publicActions(), ['register', 'find-child', 'captcha']);
    }

    public function actionCaptcha(): array
    {
        return $this->success((new CaptchaService())->issue());
    }

    public function actionFindChild(): array
    {
        $params = $this->requestParams();
        $captchaFailure = $this->verifyCaptcha($params);
        if ($captchaFailure !== null) {
            return $captchaFailure;
        }

        $query = $params['query'] ?? '';
        $invite = $params['inviteCode'] ?? $params['invite_code'] ?? '';
        $result = (new ParentRegistrationService())->findChild(
            is_string($query) ? $query : '',
            is_string($invite) ? $invite : ''
        );

        if (!$result['success']) {
            return $this->errorResponse($result);
        }

        return $this->success(['results' => $result['results']]);
    }

    public function actionRegister(): array
    {
        $params = $this->requestParams();
        $captchaFailure = $this->verifyCaptcha($params);
        if ($captchaFailure !== null) {
            return $captchaFailure;
        }

        $result = (new ParentRegistrationService())->register($params);

        if (!$result['success']) {
            return $this->errorResponse($result);
        }

        return $this->success([
            'message' => $result['message'],
            'parent_id' => $result['parent_id'],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestParams(): array
    {
        $body = [];
        try {
            $parsedBody = Yii::$app->request->getBodyParams();
            if (is_array($parsedBody)) {
                $body = $parsedBody;
            }
        } catch (Throwable $exception) {
            $body = [];
        }

        $post = Yii::$app->request->post();
        if (!is_array($post)) {
            $post = [];
        }

        return array_merge($post, $body);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function verifyCaptcha(array $params): ?array
    {
        $honeypot = $params['website'] ?? $params['honeypot'] ?? '';
        if (is_scalar($honeypot) ? trim((string) $honeypot) !== '' : !empty($honeypot)) {
            return $this->fail('captcha_invalid', self::CAPTCHA_ERROR_MESSAGE, 429);
        }

        $token = $params['captcha_token'] ?? $params['captchaToken'] ?? $params['captcha'] ?? '';
        $answer = $params['captcha_answer'] ?? $params['captchaAnswer'] ?? '';

        $token = is_scalar($token) ? (string) $token : '';
        $answer = is_scalar($answer) ? (string) $answer : '';

        try {
            $result = (new CaptchaService())->verify($token, $answer);
        } catch (Throwable $exception) {
            return $this->fail('captcha_invalid', self::CAPTCHA_ERROR_MESSAGE, 422);
        }

        if (!empty($result['ok'])) {
            return null;
        }

        $status = ($result['code'] ?? '') === 'captcha_replayed' ? 429 : 422;

        return $this->fail('captcha_invalid', self::CAPTCHA_ERROR_MESSAGE, $status);
    }

    private function errorResponse(array $result): array
    {
        $status = (int)($result['status'] ?? 422);
        if (($result['code'] ?? '') === 'rate_limited' || $status === 429) {
            $retryAfter = max(1, (int)($result['retry_after'] ?? 60));
            Yii::$app->response->headers->set('Retry-After', (string)$retryAfter);

            return $this->fail(
                'rate_limited',
                (string)($result['message'] ?? 'Слишком много запросов. Попробуйте позже.'),
                429
            );
        }

        return $this->fail('validation_error', (string)($result['message'] ?? 'Ошибка проверки данных.'), 422);
    }
}
