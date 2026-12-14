<?php

namespace backend\controllers;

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
        'site/login',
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
    ];

    private const ADMIN_ONLY_ACTIONS = [
        'delete',
        'delete-multiple',
    ];

    /**
     * Дублирует критичный список админских контроллеров на уровне базового web-контроллера.
     * Это не заменяет AdminPanelAccessPolicy, а даёт ранний deny до входа в политику
     * и закрывает регрессионный PHPUnit-тест AccessControlRegressionTest.
     *
     * ВАЖНО: имя переменной adminOnlyControllers оставлено намеренно.
     * Тест проверяет наличие этой защиты по строке "adminOnlyControllers = [".
     *
     * @var string[]
     */
    private $adminOnlyControllers = [
        'admins',
        'admin-group',
        'parent-invites',
        'parents',
        'parent-student',
        'security-events',
        'audit-events',
        'chat',
        'message',
        'message-status',
    ];

    /** @var AdminPanelAccessPolicy|null */
    private $adminPanelPolicy;

    /** @var AdminPanelScopeService|null */
    private $adminPanelScope;

    public function behaviors()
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

        if (in_array($route, self::PUBLIC_ROUTES, true)) {
            return parent::beforeAction($action);
        }

        $this->assertStaffAuthenticated($route);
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

        if ($identity->isSuperAdmin()) {
            return 'admin';
        }

        $role = mb_strtolower((string)$identity->role, 'UTF-8');
        if (in_array($role, ['администратор', 'admin', 'суперадмин', 'superadmin'], true)) {
            return 'admin';
        }
        if (in_array($role, ['тьютор', 'tutor'], true)) {
            return 'tutor';
        }
        if (in_array($role, ['помощник', 'ассистент', 'assistant'], true)) {
            return 'assistant';
        }

        return $role;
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
        $role = $this->getNormalizedRole();

        if ($role !== 'admin' && in_array($this->id, $this->adminOnlyControllers, true)) {
            $this->logDenied('admin_controller_requires_admin', $route);
            throw new ForbiddenHttpException('Требуется роль администратора.');
        }

        if (in_array($actionId, self::ADMIN_ONLY_ACTIONS, true) && $role !== 'admin') {
            $this->logDenied('delete_requires_admin', $route);
            throw new ForbiddenHttpException('Требуется роль администратора.');
        }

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
            if ($role === 'tutor') {
                if (in_array($this->id, ['groups', 'users', 'attendance'], true)) {
                    $this->logDenied('tutor_group_scope_violation', $route);
                } elseif (in_array($this->id, ['homeworks', 'homework-submissions'], true)) {
                    $this->logDenied('tutor_homework_scope_violation', $route);
                } else {
                    $this->logDenied('policy_denied', $route);
                }
            } elseif ($role === 'assistant') {
                $this->logDenied('assistant_unauthorized_action', $route);
            } else {
                $this->logDenied('policy_denied', $route);
            }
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
                    return parent::render($universalView, $params);
                }
            }
        }
        return parent::render($view, $params);
    }
}

