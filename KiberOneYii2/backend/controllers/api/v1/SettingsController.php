<?php

namespace backend\controllers\api\v1;

use backend\models\forms\AccountSettingsForm;
use backend\services\settings\SettingsService;
use InvalidArgumentException;
use Yii;

class SettingsController extends BaseApiController
{
    public function verbs(): array
    {
        return [
            'view' => ['GET', 'OPTIONS'],
            'save' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    public function actionView(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $scope = (string)Yii::$app->request->get('scope', SettingsService::SCOPE_WEBAPP);
        try {
            $service = new SettingsService();
            $settings = $service->load($context->actorType, $context->actorId, $scope);
            if ($scope === SettingsService::SCOPE_PRIVACY) {
                $settings = (new \backend\services\settings\PrivacySettingsService($service))->normalize($settings);
            }
        } catch (InvalidArgumentException $exception) {
            return $this->fail('validation_error', $exception->getMessage(), 422);
        } catch (\RuntimeException $exception) {
            return $this->fail('settings_unavailable', 'Хранилище настроек недоступно.', 503);
        }

        return $this->success(['scope' => $scope, 'settings' => $settings]);
    }

    public function actionSave(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $body = Yii::$app->request->getBodyParams();
        $service = new SettingsService();
        $form = new AccountSettingsForm();
        $form->scope = $body['scope'] ?? SettingsService::SCOPE_WEBAPP;
        $form->settings = $body['settings'] ?? ($body['payload'] ?? null);

        try {
            $payload = $form->payload($service);
        } catch (InvalidArgumentException $exception) {
            return $this->fail('validation_error', $exception->getMessage(), 422);
        }

        if ($payload === null) {
            return $this->fail('validation_error', 'Некорректные настройки.', 422, $form->getFirstErrors());
        }

        try {
            $result = $service->saveCanonical(
                $context->actorType,
                $context->actor,
                (string)$form->scope,
                $payload,
                $context->actorType,
                $context->actorId,
                Yii::$app->request->headers->get('Idempotency-Key')
            );
        } catch (InvalidArgumentException $exception) {
            return $this->fail('validation_error', $exception->getMessage(), 422);
        } catch (\RuntimeException $exception) {
            return $this->fail('settings_unavailable', 'Хранилище настроек недоступно.', 503);
        }

        return $this->success([
            'message' => 'Сохранено',
            'settings' => $result['payload'],
            'changed_keys' => $result['changed_keys'],
            'scope' => (string)$form->scope,
            'replayed' => $result['replayed'],
        ]);
    }
}
