<?php

use yii\helpers\Html;

$session = Yii::$app->session;
$tempPassword = $session->getFlash('temp_password');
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

if (empty($queue) && !$hasTempPassword) {
    return;
}

$queueJson = json_encode(
    $queue,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>

<?php if ($hasTempPassword): ?>
    <div
        class="temp-password-notice"
        style="margin: 16px 0; padding: 16px 20px; border: 2px solid #2260ff; border-radius: 12px; background: #eef4ff; color: #13213c; position: relative; z-index: 2;">
        <div style="font-size: 18px; font-weight: 700; margin-bottom: 8px;">Временный пароль создан</div>
        <?php if ($tempPasswordMessage !== ''): ?>
            <p style="margin: 0 0 10px;"><?= Html::encode($tempPasswordMessage) ?></p>
        <?php endif; ?>
        <?php if ($tempPasswordLogin !== ''): ?>
            <div style="margin-bottom: 6px;">
                Логин (email): <code><?= Html::encode($tempPasswordLogin) ?></code>
            </div>
        <?php endif; ?>
        <div style="margin-bottom: 12px;">
            Временный пароль: <code id="tempPasswordValue" style="font-size: 16px; font-weight: 700;"><?= Html::encode($tempPasswordValue) ?></code>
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

<?php if (!empty($queue)): ?>
<div
    class="kiber-toast-anchor"
    id="kiberToastAnchor"
    data-toast-queue='<?= $queueJson ?>'
    data-toast-duration="5000"
    aria-live="polite"
    aria-atomic="true">
    <div class="kiber-toast" id="kiberToast" hidden>
        <button type="button" class="kiber-toast__timer" id="kiberToastTimer" aria-label="Close notification">
            <svg class="kiber-toast__ring" width="40" height="40" viewBox="0 0 40 40" aria-hidden="true">
                <circle class="kiber-toast__ring-bg" cx="20" cy="20" r="17"></circle>
                <circle class="kiber-toast__ring-fg" id="kiberToastRing" cx="20" cy="20" r="17"></circle>
            </svg>
            <span class="kiber-toast__queue" id="kiberToastQueue" hidden></span>
        </button>

        <div class="kiber-toast__text">
            <div class="kiber-toast__title" id="kiberToastTitle"></div>
            <div class="kiber-toast__message" id="kiberToastMessage"></div>
        </div>

        <button type="button" class="kiber-toast__close" id="kiberToastClose" aria-label="Close notification">
            &times;
        </button>
    </div>
</div>

<script>
    (function() {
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

        if (!queue.length) {
            anchor.remove();
            return;
        }

        var toast = document.getElementById('kiberToast');
        var timerBtn = document.getElementById('kiberToastTimer');
        var closeBtn = document.getElementById('kiberToastClose');
        var ring = document.getElementById('kiberToastRing');
        var queueBadge = document.getElementById('kiberToastQueue');
        var titleEl = document.getElementById('kiberToastTitle');
        var messageEl = document.getElementById('kiberToastMessage');
        if (!toast || !timerBtn || !closeBtn || !ring || !titleEl || !messageEl) return;

        var durationFromStorage = Number(localStorage.getItem('kiberone-admin-notification-duration') || '');
        var durationFromDataset = Number(anchor.getAttribute('data-toast-duration') || '');
        var baseDuration = Number.isFinite(durationFromStorage) && durationFromStorage > 0 ?
            durationFromStorage :
            (Number.isFinite(durationFromDataset) && durationFromDataset > 0 ? durationFromDataset : 5000);

        var CIRC = 106;
        var frameId = null;
        var startAt = 0;
        var leaveTimeout = null;
        var current = null;

        ring.style.strokeDasharray = String(CIRC);
        ring.style.strokeDashoffset = '0';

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
                        className: 'is-warning', title: 'Warning'
                    };
                case 'info':
                default:
                    return {
                        className: 'is-info', title: 'Info'
                    };
            }
        };

        var cleanupToastClass = function() {
            toast.classList.remove('is-success', 'is-error', 'is-warning', 'is-info', 'is-enter', 'is-leave');
        };

        var updateQueueBadge = function() {
            if (!queue.length) {
                queueBadge.hidden = true;
                queueBadge.textContent = '';
                return;
            }
            queueBadge.hidden = false;
            queueBadge.textContent = String(queue.length);
        };

        var closeCurrent = function() {
            if (frameId) {
                cancelAnimationFrame(frameId);
                frameId = null;
            }
            if (!current) return;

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
            if (!current) return;
            var elapsed = Date.now() - startAt;
            var progress = Math.max(0, 100 - (elapsed / baseDuration) * 100);
            ring.style.strokeDashoffset = String((CIRC * (100 - progress)) / 100);

            if (progress > 0) {
                frameId = requestAnimationFrame(tick);
            } else {
                closeCurrent();
            }
        };

        var showNext = function() {
            if (!queue.length) {
                anchor.remove();
                return;
            }

            current = queue.shift();
            updateQueueBadge();

            var meta = getMeta(current.type);
            cleanupToastClass();
            toast.classList.add(meta.className);
            toast.hidden = false;
            toast.classList.add('is-enter');

            titleEl.textContent = meta.title;
            messageEl.innerHTML = String(current.message || '');

            ring.style.strokeDashoffset = '0';
            startAt = Date.now();
            frameId = requestAnimationFrame(tick);
        };

        timerBtn.addEventListener('click', closeCurrent);
        closeBtn.addEventListener('click', closeCurrent);

        showNext();
    })();
</script>
<?php endif; ?>
