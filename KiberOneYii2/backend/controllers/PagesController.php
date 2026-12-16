<?php

namespace backend\controllers;

use Yii;
use app\models\LoginForm;
use app\models\Admins;
use backend\components\auth\PrincipalResolver;
use backend\services\dashboard\AdminDashboardService;
use backend\services\settings\SettingsService;
use InvalidArgumentException;
use yii\data\ActiveDataProvider;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;

class PagesController extends AdminWebController
{
    public function behaviors()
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
                    'denyCallback' => function ($rule, $action) {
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
    public function actionIndex()
    {
        $identity = Yii::$app->user->identity;
        $admin = $identity instanceof Admins ? $identity : null;

        return $this->render('index', [
            'dashboard' => (new AdminDashboardService())->build(),
            'isAdmin' => $admin !== null && $admin->isAdmin(),
            'admin' => $admin,
        ]);
    }

    public function actionSettings()
    {
        $admin = Admins::findOne(Yii::$app->user->id);
        if (!$admin) {
            return $this->redirect(['/pages/login']);
        }

        // Default settings structure
        $defaultSettings = [
            'theme' => 'light',
            'sidebarCollapsed' => false,
            'hideLogo' => false,
            'hideProfile' => false,
            'enableAnimations' => true,
            'tableDensity' => 'default',
            'layoutContainer' => 'fluid',
            'defaultLanding' => 'index',
        ];

        $settingsService = new SettingsService();
        $currentSettings = $settingsService->load(
            PrincipalResolver::ACTOR_STAFF,
            (int)$admin->id,
            SettingsService::SCOPE_ADMIN_PANEL
        );

        $settings = array_merge($defaultSettings, $currentSettings);

        if (Yii::$app->request->isPost) {
            $post = Yii::$app->request->post('Settings', []);

            // Validate and sanitize inputs
            $newSettings = [
                'theme' => isset($post['theme']) && in_array($post['theme'], ['light', 'dark', 'darkPurple']) ? $post['theme'] : $settings['theme'],
                'sidebarCollapsed' => isset($post['sidebarCollapsed']) && $post['sidebarCollapsed'] === '1',
                'hideLogo' => isset($post['hideLogo']) && $post['hideLogo'] === '1',
                'hideProfile' => isset($post['hideProfile']) && $post['hideProfile'] === '1',
                'enableAnimations' => isset($post['enableAnimations']) && $post['enableAnimations'] === '1',
                'tableDensity' => isset($post['tableDensity']) && in_array($post['tableDensity'], ['compact', 'default']) ? $post['tableDensity'] : $settings['tableDensity'],
                'layoutContainer' => isset($post['layoutContainer']) && in_array($post['layoutContainer'], ['fixed', 'fluid']) ? $post['layoutContainer'] : $settings['layoutContainer'],
                'defaultLanding' => isset($post['defaultLanding']) && in_array($post['defaultLanding'], ['index', 'groups', 'users', 'modules']) ? $post['defaultLanding'] : $settings['defaultLanding'],
            ];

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

    public function actionSaveSettings()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;

        $admin = Admins::findOne(Yii::$app->user->id);
        if (!$admin) {
            return ['status' => 'error', 'message' => 'Не авторизован.'];
        }

        $settingsService = new SettingsService();
        $rawSettings = $settingsService->load(
            PrincipalResolver::ACTOR_STAFF,
            (int)$admin->id,
            SettingsService::SCOPE_ADMIN_PANEL
        );

        // Handle JSON or post inputs
        $jsonInput = json_decode(Yii::$app->request->getRawBody(), true);
        if ($jsonInput && is_array($jsonInput)) {
            $postData = $jsonInput;
        } else {
            $postData = Yii::$app->request->post();
        }

        // Update properties safely
        foreach ($postData as $key => $value) {
            if ($value === 'true' || $value === true) {
                $rawSettings[$key] = true;
            } elseif ($value === 'false' || $value === false) {
                $rawSettings[$key] = false;
            } else {
                $rawSettings[$key] = $value;
            }
        }

        try {
            $result = $settingsService->saveCanonical(
                PrincipalResolver::ACTOR_STAFF,
                $admin,
                SettingsService::SCOPE_ADMIN_PANEL,
                $rawSettings,
                PrincipalResolver::ACTOR_STAFF,
                (int)$admin->id
            );
            return ['status' => 'success', 'settings' => $result['payload']];
        } catch (\Throwable $exception) {
            Yii::$app->response->statusCode = 422;
            return ['status' => 'error', 'message' => $exception->getMessage()];
        }
    }

    public function actionLogin()
    {
        $model = new LoginForm();

        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            return $this->redirect(Yii::$app->user->getReturnUrl(['/pages/index']));
        }

        return $this->render('login', [
            'model' => $model,
        ]);
    }

    public function actionLogout()
    {
        Yii::$app->user->logout();
        return $this->redirect(Yii::$app->user->loginUrl);
    }
}
