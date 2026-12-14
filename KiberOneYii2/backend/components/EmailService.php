<?php

namespace backend\components;

use Yii;
use yii\base\Component;

class EmailService extends Component
{
    /** @var array<int, array{to: string, message: string, params: array<string, mixed>}> */
    private static array $pendingSecurityAlerts = [];
    private static bool $securityAlertShutdownRegistered = false;

    public static function sendEmail(string $to, string $subject, string $text): bool
    {
        return Yii::$app->mailer->compose()
            ->setFrom(self::sender())
            ->setTo($to)
            ->setSubject($subject)
            ->setTextBody($text)
            ->send();
    }

    public static function sendHtmlEmail(string $to, string $subject, string $view, array $params = []): bool
    {
        return Yii::$app->mailer->compose($view, $params)
            ->setFrom(self::sender())
            ->setTo($to)
            ->setSubject($subject)
            ->send();
    }

    public static function sendTemplateEmail(string $to, string $subject, string $view, array $params = []): bool
    {
        return Yii::$app->mailer->compose([
            'html' => $view . '-html',
            'text' => $view . '-text',
        ], $params)
            ->setFrom(self::sender())
            ->setTo($to)
            ->setSubject($subject)
            ->send();
    }

    public static function sendPasswordResetLink(string $to, string $resetLink, ?string $name = null, ?string $accountType = null): bool
    {
        return self::sendTemplateEmail($to, 'Сброс пароля KiberOne', 'passwordResetToken', [
            'resetLink' => $resetLink,
            'name' => $name,
            'accountType' => $accountType,
        ]);
    }

    public static function sendVerificationCode(string $to, string $code, string $purpose = 'для подтверждения действия', ?string $name = null): bool
    {
        return self::sendTemplateEmail($to, 'Код подтверждения KiberOne', 'verificationCode', [
            'code' => $code,
            'purpose' => $purpose,
            'name' => $name,
        ]);
    }

    public static function sendTemporaryPassword(string $to, string $password, ?string $login = null, ?string $name = null, ?string $panelUrl = null): bool
    {
        return self::sendTemplateEmail($to, 'Временный пароль KiberOne', 'temporaryPassword', [
            'password' => $password,
            'login' => $login,
            'name' => $name,
            'panelUrl' => $panelUrl,
        ]);
    }

    public static function sendAdminNotification(string $to, string $title, string $message, array $params = []): bool
    {
        return self::sendTemplateEmail($to, $title, 'adminNotification', array_merge($params, [
            'title' => $title,
            'message' => $message,
        ]));
    }

    public static function sendTutorNotification(string $to, string $title, string $message, array $params = []): bool
    {
        return self::sendTemplateEmail($to, $title, 'tutorNotification', array_merge($params, [
            'title' => $title,
            'message' => $message,
        ]));
    }

    public static function sendInfoNotification(string $to, string $title, string $message, array $params = []): bool
    {
        return self::sendTemplateEmail($to, $title, 'infoNotification', array_merge($params, [
            'title' => $title,
            'message' => $message,
        ]));
    }

    public static function sendParentInviteCode(string $to, string $code, array $params = []): bool
    {
        return self::sendTemplateEmail($to, 'Код приглашения родителя KiberOne', 'parentInviteCode', array_merge($params, [
            'code' => $code,
        ]));
    }

    public static function sendHomeworkNotification(string $to, string $title, string $message, array $params = []): bool
    {
        return self::sendTemplateEmail($to, $title, 'homeworkNotification', array_merge($params, [
            'title' => $title,
            'message' => $message,
        ]));
    }

    public static function sendSecurityAlert(string $to, string $message, array $params = []): bool
    {
        return self::sendTemplateEmail($to, 'Уведомление безопасности KiberOne', 'securityAlert', array_merge($params, [
            'message' => $message,
        ]));
    }

    public static function sendSecurityAlertDeferred(string $to, string $message, array $params = []): bool
    {
        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        self::$pendingSecurityAlerts[] = [
            'to' => $to,
            'message' => $message,
            'params' => $params,
        ];
        if (!self::$securityAlertShutdownRegistered) {
            self::$securityAlertShutdownRegistered = true;
            register_shutdown_function(static function (): void {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                $alerts = self::$pendingSecurityAlerts;
                self::$pendingSecurityAlerts = [];
                foreach ($alerts as $alert) {
                    try {
                        self::sendSecurityAlert($alert['to'], $alert['message'], $alert['params']);
                    } catch (\Throwable $exception) {
                        if (class_exists(Yii::class, false) && Yii::$app !== null) {
                            Yii::warning(['event' => 'security_alert_email_failed'], __METHOD__);
                        }
                    }
                }
            });
        }

        return true;
    }

    /** @return array<string, string> */
    private static function sender(): array
    {
        $email = getenv('SMTP_FROM_ADDRESS') ?: (Yii::$app->params['senderEmail'] ?? 'no-reply@journal-kiber-one.ru');
        $name = getenv('SMTP_FROM_NAME') ?: (Yii::$app->params['senderName'] ?? 'KiberOne');

        return [$email => $name];
    }
}
