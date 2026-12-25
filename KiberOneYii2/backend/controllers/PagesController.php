<?php

namespace backend\controllers;

use Yii;
use app\models\LoginForm;
use app\models\Admins;
use backend\components\auth\PrincipalResolver;
use backend\services\dashboard\AdminDashboardService;
use backend\services\settings\SettingsService;
use backend\services\settings\AdminPanelPreferences;
use InvalidArgumentException;
use yii\data\ActiveDataProvider;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;

class PagesController extends AdminWebController
{
    public function behaviors(): array
    {
        return array_merge(
            parent::behaviors(),
            [
                'access' => [
                    'class' => AccessControl::class,
                    'only' => ['index', 'view', 'update', 'delete', 'settings', 'save-settings'],
                    'rules' => [
                        [
                            'allow' => true,
                            'roles' => ['@'],
                        ],
                    ],
                    'denyCallback' => function (?\yii\filters\AccessRule $rule, \yii\base\Action $action): \yii\web\Response {
                        return Yii::$app->response->redirect(['/pages/login']);
                    },
                ],
                'verbs' => [
                    'class' => VerbFilter::class,
                    'actions' => [
                        'delete' => ['POST'],
                        'save-settings' => ['POST'],
                        'logout' => ['POST'],
                    ],
                ],
            ]
        );
    }
    /**
     * @return string
     */
    public function actionIndex()
    {
        $identity = Yii::$app->user->identity;
        $admin = $identity instanceof Admins ? $identity : null;

        return $this->render('index', [
            'dashboard' => (new AdminDashboardService())->build(
                filter_var(Yii::$app->request->get('refresh'), FILTER_VALIDATE_BOOLEAN)
            ),
            'isAdmin' => $admin !== null && $admin->isAdmin(),
            'admin' => $admin,
        ]);
    }

    /**
     * @return string|\yii\web\Response
     */
    public function actionSettings()
    {
        $admin = Admins::findOne(Yii::$app->user->id);
        if (!$admin) {
            return $this->redirect(['/pages/login']);
        }

        $settingsService = new SettingsService();
        $currentSettings = $settingsService->load(
            PrincipalResolver::ACTOR_STAFF,
            (int)$admin->id,
            SettingsService::SCOPE_ADMIN_PANEL
        );

        $settings = AdminPanelPreferences::resolve($currentSettings);

        if (Yii::$app->request->isPost) {
            $post = Yii::$app->request->post('Settings', []);

            $newSettings = AdminPanelPreferences::resolve(is_array($post) ? $post : [], $settings);

            try {
                $settingsService->saveCanonical(
                    PrincipalResolver::ACTOR_STAFF,
                    $admin,
                    SettingsService::SCOPE_ADMIN_PANEL,
                    $newSettings,
                    PrincipalResolver::ACTOR_STAFF,
                    (int)$admin->id
                );
                Yii::$app->session->setFlash('success', 'Настройки успешно сохранены в базе данных!');
            } catch (InvalidArgumentException $exception) {
                Yii::$app->session->setFlash('error', 'Не удалось сохранить настройки.');
            }
            return $this->redirect(['settings']);
        }

        return $this->render('settings', [
            'settings' => $settings,
        ]);
    }

    /**
     * @return array
     */
    public function actionSaveSettings()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;

        $admin = Admins::findOne(Yii::$app->user->id);
        if (!$admin) {
            return ['status' => 'error', 'message' => 'Не авторизован.'];
        }

        $settingsService = new SettingsService();
        // Handle JSON or post inputs
        $jsonInput = json_decode(Yii::$app->request->getRawBody(), true);
        if ($jsonInput && is_array($jsonInput)) {
            $postData = $jsonInput;
        } else {
            $postData = Yii::$app->request->post();
        }

        try {
            $result = $settingsService->saveCanonical(
                PrincipalResolver::ACTOR_STAFF,
                $admin,
                SettingsService::SCOPE_ADMIN_PANEL,
                $postData,
                PrincipalResolver::ACTOR_STAFF,
                (int)$admin->id,
                Yii::$app->request->headers->get('Idempotency-Key'),
                mergeAdminPanel: true
            );
            return ['status' => 'success', 'settings' => $result['payload']];
        } catch (\Throwable $exception) {
            Yii::$app->response->statusCode = 422;
            return ['status' => 'error', 'message' => $exception->getMessage()];
        }
    }

    /**
     * @return string|\yii\web\Response
     */
    public function actionLogin()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->redirect(['/pages/index']);
        }

        $model = new LoginForm();
        $request = Yii::$app->request;
        if ($request->isPost && $request->post('cancelTwoFactor') === '1') {
            $model->cancelTwoFactor();
            return $this->redirect(['login'], 303);
        }

        $submitted = $request->post($model->formName(), []);
        if (is_array($submitted) && array_key_exists('challengeId', $submitted)) {
            $model->scenario = LoginForm::SCENARIO_TWO_FACTOR;
        }

        if ($request->isPost && is_array($submitted) && $model->load($request->post())) {
            if ($model->login()) {
                return $this->redirect(Yii::$app->user->getReturnUrl(['/pages/index']));
            }
            if ($model->scenario === LoginForm::SCENARIO_DEFAULT && $model->getPendingChallengeId() !== null) {
                // Refreshing the confirmation page must never resubmit the password.
                return $this->redirect(['login'], 303);
            }
        }

        return $this->render('login', [
            'model' => $model,
            'challengeId' => $model->getPendingChallengeId(),
        ]);
    }

    /**
     * @return \yii\web\Response
     */
    public function actionLogout()
    {
        Yii::$app->user->logout();
        return $this->redirect(Yii::$app->user->loginUrl);
    }
}
