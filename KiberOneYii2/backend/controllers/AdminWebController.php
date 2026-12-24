<?php

namespace backend\controllers;

use backend\components\auth\Role;

use app\models\Admins;
use backend\filters\AuditActionFilter;
use backend\policies\AdminPanelAccessPolicy;
use backend\services\admin\AdminPanelScopeService;
use backend\services\audit\SecurityEventService;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;

/**
 * @property-read \yii\web\Request $request
 * @property-read \yii\web\View $view
 */
class AdminWebController extends Controller
{
    private const PUBLIC_ROUTES = [
        'pages/login',
        'site/error',
    ];

    private const POST_ONLY_ACTIONS = [
        'delete',
        'delete-multiple',
        'clear-reset-status',
        'clear-generate-status',
        'approve',
        'reject',
        'issue-temporary-password',
        'apply',
        'rollback',
    ];

    /** @var AdminPanelAccessPolicy|null */
    private $adminPanelPolicy;

    /** @var AdminPanelScopeService|null */
    private $adminPanelScope;

    public function behaviors(): array
    {
        return [
            'audit' => [
                'class' => AuditActionFilter::class,
            ],
        ];
    }

    /**
     * @param \yii\base\Action $action
     * @return bool
     */
    public function beforeAction($action)
    {
        $route = $this->route;
        if ($this->request->isPjax) {
            $params = $this->request->getQueryParams();
            unset($params['_pjax'], $params['_']);
            $this->request->setQueryParams($params);
        }

        if (in_array($route, self::PUBLIC_ROUTES, true)) {
            return parent::beforeAction($action);
        }

        $this->assertStaffAuthenticated($route);
        $this->assertAdminRoleAllowed($route);
        $this->assertVerbAllowed($action->id, $route);
        $this->assertActionAllowed($action->id, $route);

        return parent::beforeAction($action);
    }

    private function assertStaffAuthenticated(string $route): void
    {
        if (Yii::$app->user->isGuest || !Yii::$app->user->identity instanceof Admins) {
            $this->logDenied('unauthenticated', $route);

            if ($this->requestWantsJson()) {
                throw new UnauthorizedHttpException('Требуется авторизация.');
            }

            Yii::$app->response->redirect(Yii::$app->user->loginUrl)->send();
            Yii::$app->end();
        }
    }

    private function assertAdminRoleAllowed(string $route): void
    {
        if ($this->getNormalizedRole() === 'admin' || $route === 'pages/logout') {
            return;
        }

        $this->logDenied('admin_panel_requires_admin', $route);
        throw new ForbiddenHttpException('Доступ в панель управления разрешён только администраторам и суперадминам.');
    }

    private function assertVerbAllowed(string $actionId, string $route): void
    {
        if (in_array($actionId, self::POST_ONLY_ACTIONS, true) && !Yii::$app->request->isPost) {
            $this->logDenied('bad_verb', $route);
            throw new MethodNotAllowedHttpException('Метод не разрешён.');
        }
    }

    public function getNormalizedRole(): string
    {
        $identity = Yii::$app->user->identity;
        if (!$identity instanceof Admins) {
            return '';
        }

        $role = Role::forStaff($identity);
        return $role === 'superadmin' ? 'admin' : $role;
    }

    protected function currentAdmin(): Admins
    {
        $identity = Yii::$app->user->identity;
        if (!$identity instanceof Admins) {
            throw new UnauthorizedHttpException('Требуется авторизация.');
        }

        return $identity;
    }

    private function assertActionAllowed(string $actionId, string $route): void
    {
        try {
            $this->adminPanelPolicy()->assertRouteAllowed(
                $this->currentAdmin(),
                $this->id,
                $actionId,
                Yii::$app->request->get()
            );
        } catch (MethodNotAllowedHttpException $exception) {
            $this->logDenied('bad_verb', $route);
            throw $exception;
        } catch (ForbiddenHttpException $exception) {
            $this->logDenied('policy_denied', $route);
            throw $exception;
        }
    }

    protected function scopeAdminPanelQuery(ActiveQuery $query): ActiveQuery
    {
        return $this->adminPanelScope()->scopeQuery($query, $this->currentAdmin(), $this->id);
    }

    protected function assertAdminPanelObjectAllowed(ActiveRecord $model, string $ability = 'read'): void
    {
        $this->adminPanelScope()->assertObjectAllowed($this->currentAdmin(), $this->id, $model, $ability);
    }

    protected function assertAdminPanelTargetAllowed(ActiveRecord $model): void
    {
        $this->adminPanelScope()->assertTargetAllowed($this->currentAdmin(), $this->id, $model);
    }

    protected function adminPanelScope(): AdminPanelScopeService
    {
        if ($this->adminPanelScope === null) {
            $this->adminPanelScope = new AdminPanelScopeService();
        }

        return $this->adminPanelScope;
    }

    private function adminPanelPolicy(): AdminPanelAccessPolicy
    {
        if ($this->adminPanelPolicy === null) {
            $this->adminPanelPolicy = new AdminPanelAccessPolicy($this->adminPanelScope());
        }

        return $this->adminPanelPolicy;
    }

    private function requestWantsJson(): bool
    {
        if (Yii::$app->request->isAjax) {
            return true;
        }

        $accept = (string)Yii::$app->request->headers->get('Accept', '');

        return stripos($accept, 'application/json') !== false
            || Yii::$app->response->format === Response::FORMAT_JSON;
    }

    private function logDenied(string $reason, string $route): void
    {
        (new SecurityEventService())->record('access.denied', 'denied', [
            'reason' => $reason,
            'method' => Yii::$app->request->method,
        ]);

        Yii::warning([
            'event' => 'admin_web_access_denied',
            'reason' => $reason,
            'route' => $route,
            'request_id' => Yii::$app->has('requestId') ? Yii::$app->get('requestId')->get() : '',
            'method' => Yii::$app->request->method,
        ], __METHOD__);
    }

    /**
     * Safely redirect to a URL, preventing open redirect vulnerability.
     * If URL is external or unsafe, redirects to fallback.
     * 
     * @param string|array|null $url
     * @param string|array $fallback
     * @return Response
     */
    public function redirectSafe($url, $fallback = ['index']): Response
    {
        if (empty($url)) {
            return $this->redirect($fallback);
        }

        if (is_array($url)) {
            return $this->redirect($url);
        }

        $hostInfo = Yii::$app->request->hostInfo;
        if (strpos($url, $hostInfo) === 0) {
            return $this->redirect($url);
        }

        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return $this->redirect($url);
        }

        return $this->redirect($fallback);
    }

    /**
     * @return string
     */
    public function getViewPath()
    {
        $path = parent::getViewPath();
        if (is_dir($path)) {
            return $path;
        }

        $viewsRoot = Yii::getAlias('@backend/views');
        if (!is_dir($viewsRoot)) {
            return $path;
        }

        $normalizedId = str_replace(['-', '_'], '', strtolower($this->id));
        foreach (scandir($viewsRoot) ?: [] as $directory) {
            if ($directory === '.' || $directory === '..') {
                continue;
            }

            $candidate = $viewsRoot . DIRECTORY_SEPARATOR . $directory;
            if (is_dir($candidate) && str_replace(['-', '_'], '', strtolower($directory)) === $normalizedId) {
                return $candidate;
            }
        }

        return $path;
    }

    /**
     * @param string $view
     * @param array $params
     * @return string
     */
    public function render($view, $params = [])
    {
        if (strpos($view, '/') !== 0 && strpos($view, '@') !== 0) {
            $viewFile = $this->getViewPath() . DIRECTORY_SEPARATOR . $view . '.php';
            if (!file_exists($viewFile)) {
                $universalView = '@backend/views/layouts/crud/' . $view;
                $universalFile = Yii::getAlias($universalView) . '.php';
                if (file_exists($universalFile)) {
                    $view = $universalView;
                }
            }
        }
        if ($this->request->isGet && $this->request->isPjax
            && $this->request->headers->get('X-Pjax-Container') === '#admin-content'
            && !in_array($this->route, self::PUBLIC_ROUTES, true)) {
            $content = $this->renderPartial($view, $params);
            // AJAX rendering evaluates ready scripts globally unless explicitly scoped.
            $ready = $this->view->js[\yii\web\View::POS_READY] ?? [];
            if ($ready !== []) {
                $this->view->js[\yii\web\View::POS_READY] = [
                    'admin-content' => '(function ($) {' . "\n" . implode("\n", $ready) . "\n})(jQuery);",
                ];
            }
            Yii::$app->response->headers->set('X-Pjax-Url', $this->request->url);
            Yii::$app->response->headers->set('Cache-Control', 'no-store');
            return $this->renderAjax('@backend/views/layouts/_main_content.php', [
                'content' => $content,
                'partial' => true,
            ]);
        }

        return parent::render($view, $params);
    }
}

