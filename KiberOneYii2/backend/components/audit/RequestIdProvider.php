<?php

namespace backend\components\audit;

use Yii;
use yii\base\Application;
use yii\base\BootstrapInterface;
use yii\base\Component;
use yii\web\Request;
use yii\web\Response;

class RequestIdProvider extends Component implements BootstrapInterface
{
    public string $headerName = 'X-Request-Id';
    public int $maxLength = 64;
    private ?string $requestId = null;

    /**
     * @param \yii\base\Application $app
     * @return void
     */
    public function bootstrap($app): void
    {
        $app->on(Application::EVENT_BEFORE_REQUEST, function (): void {
            $this->requestId = $this->resolve();
        });

        if ($app->has('response')) {
            $app->response->on(Response::EVENT_BEFORE_SEND, function (\yii\base\Event $event): void {
                $event->sender->headers->set($this->headerName, $this->get());
            });
        }
    }

    public function get(): string
    {
        if ($this->requestId === null) {
            $this->requestId = $this->resolve();
        }

        return $this->requestId;
    }

    private function resolve(): string
    {
        if (!Yii::$app->has('request') || !(Yii::$app->request instanceof Request)) {
            return $this->uuid();
        }

        $incoming = trim((string)Yii::$app->request->headers->get($this->headerName, ''));
        if ($incoming !== '' && strlen($incoming) <= $this->maxLength && preg_match('/^[A-Za-z0-9._:-]+$/', $incoming)) {
            return $incoming;
        }

        return $this->uuid();
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20)
        );
    }
}
