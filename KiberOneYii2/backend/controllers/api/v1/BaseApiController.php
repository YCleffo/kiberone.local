<?php

namespace backend\controllers\api\v1;

use backend\components\ApiCors;
use backend\components\auth\ApiBearerAuth;
use backend\components\auth\ApiSessionResolver;
use backend\components\auth\AuthContext;
use backend\components\auth\CurrentAuthContext;
use backend\components\auth\PrincipalResolver;
use Yii;
use yii\filters\ContentNegotiator;
use yii\filters\Cors;
use yii\rest\Controller;
use yii\web\Response;

class BaseApiController extends Controller
{
    private const MUST_CHANGE_PASSWORD_ALLOWED_ROUTES = [
        'api/v1/auth/me',
        'api/v1/auth/logout',
        'api/v1/auth/logout-all',
        'api/v1/auth/sessions',
        'api/v1/auth/revoke-session',
        'api/v1/auth/revoke-other-sessions',
        'api/v1/auth/request-email-change',
        'api/v1/auth/confirm-email-change',
        'api/v1/staff/profile/password',
        'api/v1/student/profile/password',
        'api/v1/parent/profile/password',
    ];

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors['authenticator']);

        $behaviors['contentNegotiator'] = [
            'class' => ContentNegotiator::class,
            'formats' => [
                'application/json' => Response::FORMAT_JSON,
            ],
        ];

        $behaviors['corsFilter'] = [
            'class' => Cors::class,
            'cors' => ApiCors::cors(),
        ];

        $behaviors['authenticator'] = [
            'class' => ApiBearerAuth::class,
            'except' => $this->publicActions(),
        ];

        return $behaviors;
    }

    public function verbs(): array
    {
        return [
            'options' => ['OPTIONS'],
        ];
    }

    public function actionOptions(): void
    {
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * @param \yii\base\Action $action
     * @return bool
     */
    public function beforeAction($action)
    {
        if (!$this->isUnsafeRequestOriginAllowed($action->id)) {
            Yii::$app->response->format = Response::FORMAT_JSON;
            Yii::$app->response->data = $this->fail('csrf_origin_denied', 'Источник запроса не разрешён.', 403);
            return false;
        }

        if (!parent::beforeAction($action)) {
            return false;
        }

        if ($this->mustChangePasswordIsBlocking($action->uniqueId)) {
            Yii::$app->response->format = Response::FORMAT_JSON;
            Yii::$app->response->data = $this->fail(
                'must_change_password',
                'Сначала смените временный пароль.',
                403
            );
            return false;
        }

        return true;
    }

    protected function createsBrowserSession(string $actionId): bool
    {
        return false;
    }

    private function isUnsafeRequestOriginAllowed(string $actionId): bool
    {
        $request = Yii::$app->request;
        if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        if ($this->createsBrowserSession($actionId)) {
            // A native client without Origin/Referer may receive a bearer token in the configured bearer mode.
            if (!ApiCors::hasOriginHeaders($request)
                && ApiSessionResolver::getCookieToken($request) === null
                && !empty(Yii::$app->params['api.sessionReturnBearer'])) {
                return true;
            }
            return ApiCors::hasTrustedRequestOrigin($request);
        }

        if (ApiSessionResolver::getBearerToken($request) !== null || ApiSessionResolver::getCookieToken($request) === null) {
            return true;
        }
        return ApiCors::hasTrustedRequestOrigin($request);
    }

    protected function publicActions(): array
    {
        return ['options'];
    }

    protected function success(array $data = [], int $status = 200): array
    {
        Yii::$app->response->setStatusCode($status);

        $response = [
            'success' => true,
            'data' => $data,
        ];

        foreach ($data as $key => $value) {
            if (is_string($key) && !isset($response[$key])) {
                $response[$key] = $value;
            }
        }

        return $response;
    }

    /**
     * @param string $id
     * @param array $params
     * @return mixed
     */
    public function runAction($id, $params = [])
    {
        try {
            return parent::runAction($id, $params);
        } catch (\Throwable $exception) {
            $logMessage = sprintf(
                'API exception %s at %s:%d',
                get_class($exception),
                basename($exception->getFile()),
                $exception->getLine()
            );
            if ($exception instanceof \yii\db\Exception) {
                $sqlState = $exception->errorInfo[0] ?? null;
                $driverCode = $exception->errorInfo[1] ?? null;
                if ($sqlState !== null) {
                    $logMessage .= sprintf(' (SQLSTATE %s, driver code %s)', $sqlState, $driverCode ?? '');
                }
            }
            Yii::error($logMessage, 'api_v1_error');

            $status = 500;
            if ($exception instanceof \yii\web\HttpException) {
                $status = $exception->statusCode;
            }

            // Do not disclose internal exception text or SQL errors on 500
            $message = 'Произошла внутренняя ошибка сервера.';
            if ($status < 500) {
                $message = $exception->getMessage();
            }

            $code = $status >= 500 ? 'server_error' : $this->httpStatusCode($status);
            return $this->fail($code, $message, $status);
        }
    }

    protected function fail(string $code, string $message, int $status = 400, array $details = []): array
    {
        Yii::$app->response->setStatusCode($status);

        $error = [
            'code' => $code,
            'message' => $message,
            'fields' => [],
        ];

        if ($details !== []) {
            if (array_key_exists('fields', $details) && is_array($details['fields'])) {
                $error['fields'] = $details['fields'];
            } else {
                $error['fields'] = $details;
            }
        }

        if ($status >= 500) {
            $requestId = null;
            if (Yii::$app->has('requestId') && method_exists(Yii::$app->requestId, 'get')) {
                $requestId = Yii::$app->requestId->get();
            }
            if ($requestId) {
                $error['request_id'] = $requestId;
            }
        }

        return [
            'success' => false,
            'error' => $error,
        ];
    }

    /**
     * Normalize a service domain result into the canonical API envelope.
     *
     * Services return ['success' => bool, ...data/message/errors].
     * This translates to { success, data } or { success, error } shape.
     *
     * @param array<string,mixed> $result  Service domain result
     * @param int                 $okStatus  HTTP status on success
     * @param string              $errorCode Default error code for failures
     * @return array<string,mixed>
     */
    protected function serviceResult(array $result, int $okStatus = 200, string $errorCode = 'service_error'): array
    {
        if (!empty($result['success'])) {
            $data = $result;
            unset($data['success']);
            return $this->success($data, $okStatus);
        }

        $message = (string)($result['message'] ?? 'Операция не выполнена.');
        $fields = $result['errors'] ?? $result['fields'] ?? [];
        $status = (int)($result['status'] ?? 422);
        $code = (string)($result['code'] ?? $errorCode);

        return $this->fail($code, $message, $this->normalizeErrorStatus($status), is_array($fields) ? $fields : []);
    }

    private function normalizeErrorStatus(int $status): int
    {
        return in_array($status, [400, 401, 403, 404, 409, 422, 429, 500, 503], true) ? $status : 422;
    }

    private function httpStatusCode(int $status): string
    {
        return match ($status) {
            400 => 'bad_request',
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            422 => 'validation_error',
            429 => 'rate_limited',
            503 => 'service_unavailable',
            default => 'http_error',
        };
    }

    protected function authContext(): ?AuthContext
    {
        if (!Yii::$app->has('apiAuthContext')) {
            return null;
        }

        $component = Yii::$app->get('apiAuthContext');
        if (!$component instanceof CurrentAuthContext) {
            return null;
        }

        return $component->get();
    }

    protected function requireActor(string $actorType): ?AuthContext
    {
        $context = $this->authContext();
        if ($context === null || $context->actorType !== $actorType) {
            return null;
        }

        return $context;
    }

    protected function requireStaff(): ?AuthContext
    {
        return $this->requireActor(PrincipalResolver::ACTOR_STAFF);
    }

    protected function requireStudent(): ?AuthContext
    {
        return $this->requireActor(PrincipalResolver::ACTOR_STUDENT);
    }

    protected function requireParent(): ?AuthContext
    {
        return $this->requireActor(PrincipalResolver::ACTOR_PARENT);
    }

    protected function requestBody(bool $includeGet = false): array
    {
        $body = array_merge(
            (array)Yii::$app->request->getBodyParams(),
            (array)Yii::$app->request->post()
        );

        return $includeGet ? array_merge((array)Yii::$app->request->get(), $body) : $body;
    }

    protected function requestId(array $body = [], array $keys = ['id']): int
    {
        foreach ($keys as $key) {
            $value = Yii::$app->request->get($key);
            $id = $this->positiveIdentifier($value);
            if ($id !== null) return $id;
            $id = $this->positiveIdentifier($body[$key] ?? null);
            if ($id !== null) return $id;
        }

        return 0;
    }

    protected function requestStudentId(): ?int
    {
        $candidates = [
            Yii::$app->request->post('student_id'),
            Yii::$app->request->post('studentId'),
            Yii::$app->request->get('student_id'),
            Yii::$app->request->get('studentId'),
        ];

        foreach ($candidates as $candidate) {
            $studentId = $this->positiveIdentifier($candidate);
            if ($studentId !== null) return $studentId;
        }

        return null;
    }

    private function positiveIdentifier(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private function mustChangePasswordIsBlocking(string $route): bool
    {
        if (in_array($route, self::MUST_CHANGE_PASSWORD_ALLOWED_ROUTES, true)) {
            return false;
        }

        $context = $this->authContext();
        if ($context === null) {
            return false;
        }

        $actor = $context->actor;
        if (!is_object($actor) || !method_exists($actor, 'hasAttribute') || !$actor->hasAttribute('must_change')) {
            return false;
        }

        if ((int)$actor->must_change !== 1) {
            return false;
        }

        if ((new \backend\services\students\StudentLoginLinkService())->isLinkSessionId($context->sessionId)) {
            return false;
        }

        return true;
    }
}
