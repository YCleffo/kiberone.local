<?php

namespace backend\filters;

use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use Yii;
use yii\base\ActionFilter;

class AuditActionFilter extends ActionFilter
{
    public array $sensitiveReads = [
        'api/v1/media/download',
        'api/v1/parents/me',
        'api/v1/parents/me/children',
        'api/v1/chat/user/profile',
        'users/view',
        'audit-events/index',
        'audit-events/view',
        'security-events/index',
        'security-events/view',
    ];

    /**
     * @param \yii\base\Action $action
     * @param mixed $result
     * @return mixed
     */
    public function afterAction($action, $result)
    {
        $request = Yii::$app->request;
        $route = Yii::$app->controller ? Yii::$app->controller->route : $action->uniqueId;
        $method = strtoupper((string)$request->method);

        if (!$this->shouldAudit($method, $route)) {
            return parent::afterAction($action, $result);
        }

        $status = (int)Yii::$app->response->statusCode;
        $auditResult = $this->resultFromStatus($status);
        $auditService = new AuditService();
        $auditService->record($auditService->actionFromRoute($route), $auditResult, [
            'metadata' => [
                'status_code' => $status,
                'query_keys' => array_keys((array)$request->getQueryParams()),
                'body_keys' => array_keys((array)$request->getBodyParams()),
            ],
        ]);

        if ($auditResult === 'denied') {
            (new SecurityEventService())->record('access.denied', 'denied', [
                'status_code' => $status,
                'method' => $method,
            ]);
        }

        return parent::afterAction($action, $result);
    }

    private function shouldAudit(string $method, string $route): bool
    {
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        return in_array(trim($route, '/'), $this->sensitiveReads, true);
    }

    private function resultFromStatus(int $status): string
    {
        if (in_array($status, [401, 403], true)) {
            return 'denied';
        }

        if ($status >= 400) {
            return 'failure';
        }

        return 'success';
    }
}
