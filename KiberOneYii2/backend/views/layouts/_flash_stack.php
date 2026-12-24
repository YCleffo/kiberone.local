<?php

use yii\helpers\Html;

$session = Yii::$app->session;
$tempPassword = $session->getFlash('temp_password');
$session->removeFlash('temp_password');
$rawFlashes = $session->getAllFlashes();

$queue = [];
foreach ($rawFlashes as $type => $messages) {
    foreach ((array)$messages as $message) {
        $queue[] = [
            'type' => (string)$type,
            'message' => (string)$message,
        ];
    }
    $session->removeFlash($type);
}

$hasTempPassword = is_array($tempPassword) || (is_string($tempPassword) && $tempPassword !== '');
$tempPasswordLogin = '';
$tempPasswordValue = '';
$tempPasswordMessage = '';
if (is_array($tempPassword)) {
    $tempPasswordLogin = (string)($tempPassword['login'] ?? $tempPassword['email'] ?? '');
    $tempPasswordValue = (string)($tempPassword['password'] ?? '');
    $tempPasswordMessage = (string)($tempPassword['message'] ?? '');
} elseif (is_string($tempPassword)) {
    $tempPasswordValue = $tempPassword;
}

$queueJson = json_encode(
    $queue,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>

<?php if ($hasTempPassword): ?>
    <div class="temp-password-notice">
        <strong class="temp-password-notice__title">Временный пароль создан</strong>
        <?php if ($tempPasswordMessage !== ''): ?>
            <p><?= Html::encode($tempPasswordMessage) ?></p>
        <?php endif; ?>
        <?php if ($tempPasswordLogin !== ''): ?>
            <div>
                Логин (email): <code><?= Html::encode($tempPasswordLogin) ?></code>
            </div>
        <?php endif; ?>
        <div>
            Временный пароль: <code id="tempPasswordValue"><?= Html::encode($tempPasswordValue) ?></code>
        </div>
        <button
            type="button"
            class="btn btn__blue"
            id="tempPasswordCopy"
            data-copy="<?= Html::encode($tempPasswordValue) ?>">Скопировать пароль</button>
    </div>
    <script>
        (function() {
            var button = document.getElementById('tempPasswordCopy');
            if (!button) return;
            var originalLabel = button.textContent;
            var done = function() {
                button.textContent = 'Скопировано';
                window.KiberOneToast?.('Пароль скопирован');
                setTimeout(function() {
                    button.textContent = originalLabel;
                }, 2000);
            };
            button.addEventListener('click', function() {
                var value = button.getAttribute('data-copy') || '';
                if (!value) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value).then(done, function() {});
                    return;
                }
                var textarea = document.createElement('textarea');
                textarea.value = value;
                textarea.setAttribute('readonly', 'readonly');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                try {
                    document.execCommand('copy');
                    done();
                } catch (e) {}
                document.body.removeChild(textarea);
            });
        })();
    </script>
<?php endif; ?>

<div
    class="kiber-toast-anchor"
    id="kiberToastAnchor"
    data-toast-queue='<?= $queueJson ?>'
    aria-live="polite"
    aria-atomic="true">
    <button type="button" class="kiber-toast" id="kiberToast" aria-label="Закрыть уведомление" hidden>
        <svg class="kiber-toast__progress" id="kiberToastBorder" aria-hidden="true">
            <rect id="kiberToastStroke" x="1" y="1" fill="none" stroke-width="2" pathLength="100" stroke-dasharray="100"></rect>
        </svg>
        <span class="kiber-toast__text">
            <span class="kiber-toast__title" id="kiberToastTitle"></span>
            <span class="kiber-toast__message" id="kiberToastMessage"></span>
        </span>
    </button>
</div>

<script>
    (function() {
        window.KiberOneDisposeToast?.();
        var anchor = document.getElementById('kiberToastAnchor');
        if (!anchor) return;

        var queueRaw = anchor.getAttribute('data-toast-queue');
        var queue = [];
        try {
            var parsed = JSON.parse(queueRaw || '[]');
            if (Array.isArray(parsed)) queue = parsed;
        } catch (e) {
            queue = [];
        }

        var toast = document.getElementById('kiberToast');
        var border = document.getElementById('kiberToastBorder');
        var stroke = document.getElementById('kiberToastStroke');
        var titleEl = document.getElementById('kiberToastTitle');
        var messageEl = document.getElementById('kiberToastMessage');
        if (!toast || !border || !stroke || !titleEl || !messageEl) return;

        var baseDuration = 3000;
        var frameId = null;
        var startAt = 0;
        var leaveTimeout = null;
        var current = null;
        var blocked = false;

        var isBlocked = function() {
            return Boolean(document.querySelector('dialog[open]')) ||
                Array.from(document.querySelectorAll('.settings-drawer')).some(function(drawer) {
                    return getComputedStyle(drawer).display !== 'none';
                });
        };

        var updateBorderGeometry = function() {
            var width = toast.clientWidth;
            var height = toast.clientHeight;
            var radius = parseFloat(getComputedStyle(toast).borderTopLeftRadius) || 0;
            if (width <= 2 || height <= 2) return;
            border.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
            stroke.setAttribute('width', String(width - 2));
            stroke.setAttribute('height', String(height - 2));
            stroke.setAttribute('rx', String(Math.max(0, Math.min(radius, width / 2, height / 2) - 1)));
        };
        var resizeObserver = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(updateBorderGeometry) : null;
        if (resizeObserver) resizeObserver.observe(toast);

        var getMeta = function(type) {
            switch (type) {
                case 'success':
                    return {
                        className: 'is-success', title: 'Успех'
                    };
                case 'error':
                case 'danger':
                    return {
                        className: 'is-error', title: 'Ошибка'
                    };
                case 'warning':
                    return {
                        className: 'is-warning', title: 'Внимание'
                    };
                case 'info':
                default:
                    return {
                        className: 'is-info', title: 'Информация'
                    };
            }
        };

        var cleanupToastClass = function() {
            toast.classList.remove('is-success', 'is-error', 'is-warning', 'is-info', 'is-enter', 'is-leave');
        };

        var closeCurrent = function() {
            if (frameId) {
                cancelAnimationFrame(frameId);
                frameId = null;
            }
            if (!current || toast.classList.contains('is-leave')) return;

            toast.classList.remove('is-enter');
            toast.classList.add('is-leave');

            if (leaveTimeout) clearTimeout(leaveTimeout);
            leaveTimeout = setTimeout(function() {
                toast.hidden = true;
                cleanupToastClass();
                current = null;
                showNext();
            }, 260);
        };

        var tick = function() {
            if (!current || blocked) return;
            var elapsed = Date.now() - startAt;
            var progress = Math.max(0, 100 - (elapsed / baseDuration) * 100);
            stroke.style.strokeDashoffset = String(100 - progress);

            if (progress > 0) {
                frameId = requestAnimationFrame(tick);
            } else {
                closeCurrent();
            }
        };

        var startTimer = function() {
            if (frameId) cancelAnimationFrame(frameId);
            frameId = null;
            if (blocked || !current || toast.classList.contains('is-leave')) return;
            updateBorderGeometry();
            stroke.style.strokeDashoffset = '0';
            startAt = Date.now();
            frameId = requestAnimationFrame(tick);
        };

        var showNext = function() {
            if (!queue.length) {
                return;
            }

            current = queue.shift();

            var meta = getMeta(current.type);
            cleanupToastClass();
            toast.classList.add(meta.className);
            toast.hidden = false;
            toast.classList.add('is-enter');

            titleEl.textContent = meta.title;
            messageEl.textContent = String(current.message || '');
            toast.setAttribute('aria-label', messageEl.textContent + '. Закрыть уведомление');

            startTimer();
        };

        var updateBlocking = function() {
            var next = isBlocked();
            if (next === blocked) return;
            blocked = next;
            anchor.hidden = blocked;
            startTimer();
        };

        var observer = new MutationObserver(updateBlocking);
        var observeLayers = function() {
            document.querySelectorAll('dialog, .settings-drawer').forEach(function(layer) {
                observer.observe(layer, { attributes: true, attributeFilter: ['open', 'class', 'style'] });
            });
            updateBlocking();
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', observeLayers, { once: true });
        } else {
            observeLayers();
        }
        window.KiberOneDisposeToast = function() {
            observer.disconnect();
            if (resizeObserver) resizeObserver.disconnect();
            if (frameId) cancelAnimationFrame(frameId);
            if (leaveTimeout) clearTimeout(leaveTimeout);
        };

        window.KiberOneToast = function(message, type = 'success') {
            if (!message) return;
            if (current && !toast.classList.contains('is-leave') &&
                current.message === message && current.type === type) {
                startTimer();
                return;
            }
            if (!queue.some(function(item) { return item.message === message && item.type === type; })) {
                queue.push({ message: message, type: type });
            }
            if (!current) showNext();
        };
        toast.addEventListener('click', closeCurrent);

        showNext();
    })();
</script>
