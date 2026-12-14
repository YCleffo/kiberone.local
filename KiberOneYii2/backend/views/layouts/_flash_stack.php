<?php

$session = Yii::$app->session;
$rawFlashes = $session->getAllFlashes();
if (empty($rawFlashes)) {
    return;
}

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

if (empty($queue)) {
    return;
}

$queueJson = json_encode(
    $queue,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>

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