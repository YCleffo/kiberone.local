<?php

namespace backend\components\audit;

use app\models\Admins;
use app\models\Parents;
use app\models\Users;
use backend\components\auth\CurrentAuthContext;
use Yii;
use yii\web\Request;

final class AuditContext
{
    public string $channel;
    public string $requestId;
    public ?string $actorType;
    public ?int $actorId;
    public ?int $sessionId;
    public ?string $route;
    public ?string $method;

    public function __construct(
        string $channel,
        string $requestId,
        ?string $actorType,
        ?int $actorId,
        ?int $sessionId,
        ?string $route,
        ?string $method
    ) {
        $this->channel = $channel;
        $this->requestId = $requestId;
        $this->actorType = $actorType;
        $this->actorId = $actorId;
        $this->sessionId = $sessionId;
        $this->route = $route;
        $this->method = $method;
    }

    public static function fromApp(?string $channel = null): self
    {
        [$actorType, $actorId] = self::resolveActor();
        $request = Yii::$app->has('request') && Yii::$app->request instanceof Request ? Yii::$app->request : null;

        return new self(
            $channel ?: self::resolveChannel(),
            self::requestId(),
            $actorType,
            $actorId,
            self::sessionId(),
            Yii::$app->controller ? Yii::$app->controller->route : null,
            $request ? $request->method : null
        );
    }

    private static function resolveActor(): array
    {
        if (Yii::$app->has('apiAuthContext')) {
            $component = Yii::$app->get('apiAuthContext');
            if ($component instanceof CurrentAuthContext && $component->get() !== null) {
                $context = $component->get();
                return [$context->actorType, $context->actorId];
            }
        }

        if (Yii::$app->has('user') && !Yii::$app->user->isGuest && Yii::$app->user->identity instanceof Admins) {
            return ['staff', (int)Yii::$app->user->id];
        }

        if (Yii::$app->has('student') && !Yii::$app->student->isGuest && Yii::$app->student->identity instanceof Users) {
            return ['student', (int)Yii::$app->student->id];
        }

        if (Yii::$app->has('parentUser') && !Yii::$app->parentUser->isGuest && Yii::$app->parentUser->identity instanceof Parents) {
            return ['parent', (int)Yii::$app->parentUser->id];
        }

        return [null, null];
    }

    private static function resolveChannel(): string
    {
        if (Yii::$app instanceof \yii\console\Application) {
            return 'cli';
        }

        $route = Yii::$app->controller ? Yii::$app->controller->route : '';
        if (strpos($route, 'api') === 0) {
            return 'api';
        }

        return 'admin_web';
    }

    private static function requestId(): string
    {
        if (Yii::$app->has('requestId')) {
            return Yii::$app->get('requestId')->get();
        }

        return bin2hex(random_bytes(16));
    }

    private static function sessionId(): ?int
    {
        if (!Yii::$app->has('apiAuthContext')) {
            return null;
        }

        $component = Yii::$app->get('apiAuthContext');
        if (!$component instanceof CurrentAuthContext || $component->get() === null) {
            return null;
        }

        return $component->get()->sessionId;
    }
}
