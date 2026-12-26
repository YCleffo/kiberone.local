<?php

namespace backend\components;

use Yii;
use yii\base\Widget;
use app\models\Users;
use app\models\Admins;
use yii\helpers\Html;

class UserHint extends Widget
{

    /**
     * @var int|null
     */
    public $userId;


    /**
     * @var Users|object{id: int, first_name: string, last_name: string, email: string}|null
     */
    public $user;


    public array $linkOptions = [];


    public bool $asLink = true;

    /**
     * @return string
     */
    public function run()
    {
        if ($this->user === null && $this->userId !== null) {
            if ($this->userId >= 1000000000) {
                $adminId = $this->userId - 1000000000;
                $admin = Admins::findOne($adminId);
                if ($admin) {
                    $this->user = (object)[
                        'id' => $this->userId,
                        'first_name' => $admin->first_name,
                        'last_name' => $admin->last_name . ' (Админ)',
                        'email' => $admin->email,
                    ];
                }
            } else {
                $this->user = Users::findOne($this->userId);
            }
        }

        if ($this->user === null) {
            return Html::encode($this->userId ?? '(не задан)');
        }

        $fullName = trim($this->user->first_name . ' ' . $this->user->last_name);
        if (empty($fullName)) {
            $fullName = $this->user->email ?? ('ID ' . $this->user->id);
        }

        // Register asset (styling & JS)
        $this->registerAssets();

        $content = Html::tag('span', Html::encode($fullName), [
            'class' => 'user-hint-trigger',
            'data-user-id' => $this->user->id,
        ]);

        if ($this->asLink) {
            if ($this->userId >= 1000000000) {
                $adminId = $this->userId - 1000000000;
                return Html::a($content, ['/admins/view', 'id' => $adminId], $this->linkOptions);
            }
            return Html::a($content, ['/users/view', 'id' => $this->user->id], $this->linkOptions);
        }

        return $content;
    }

    /**
     * @return void
     */
    protected function registerAssets()
    {
        $view = $this->getView();

        // CSS rules for user hint tooltip (beautiful glassmorphism style)
        $view->registerCss(
            <<<CSS
.user-hint-tooltip {
    max-width: min(320px, calc(100vw - 16px));
    padding: var(--space-12);
    font-size: 14px;
}
.user-hint-tooltip img {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    object-fit: cover;
    margin-right: 12px;
    border: 2px solid var(--accent-color);
}
.user-hint-avatar-fallback {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: var(--field-bg);
    color: var(--text-on-panel);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 12px;
    font-weight: 700;
}
.user-hint-row {
    display: flex;
    gap: 4px;
    align-items: center;
}
.user-hint-details {
    min-width: 0;
    display: flex;
    flex-direction: column;
}
.user-hint-name {
    font-weight: 600;
    color: var(--text-on-panel);
    font-size: 15px;
    margin-bottom: 2px;
}
.user-hint-email {
    color: var(--file-muted-color);
    font-size: 13px;
    margin-bottom: 1px;
}
.user-hint-phone {
    color: var(--accent-color);
    font-size: 13px;
    font-weight: 500;
}
.user-hint-trigger {
    cursor: help;
    color: inherit;
    transition: border-color var(--app-transition-speed) var(--app-transition-ease);
    display: inline-block;
}
CSS
        );

        $view->registerJs(
            <<<JS
(() => {
    if (window.userHintInitialized) return;
    window.userHintInitialized = true;

    let tooltipEl = null;
    let hoverTimer = null;
    let activeTarget = null;

    function removeTooltip() {
        clearTimeout(hoverTimer);
        activeTarget = null;
        if (tooltipEl && tooltipEl.parentNode) {
            tooltipEl.parentNode.removeChild(tooltipEl);
        }
        tooltipEl = null;
    }

    function isSafeUrl(url) {
        if (!url) return false;
        const clean = url.trim().toLowerCase();
        if (clean.startsWith('javascript:') || clean.startsWith('data:') || clean.startsWith('vbscript:')) {
            return false;
        }
        const colonIndex = clean.indexOf(':');
        const slashIndex = clean.indexOf('/');
        if (colonIndex !== -1 && (slashIndex === -1 || colonIndex < slashIndex)) {
            return clean.startsWith('http://') || clean.startsWith('https://');
        }
        return true;
    }

    function showTooltip(target, data) {
        if (target !== activeTarget || !target.isConnected) return;
        tooltipEl?.remove();
        tooltipEl = document.createElement('div');
        tooltipEl.className = 'admin-tooltip user-hint-tooltip';
        tooltipEl.setAttribute('role', 'tooltip');

        const row = document.createElement('div');
        row.className = 'user-hint-row';

        let avatarContainer;
        if (data.avatar && isSafeUrl(data.avatar)) {
            const img = document.createElement('img');
            img.className = 'user-hint-avatar-img';
            img.src = data.avatar;
            img.alt = 'avatar';
            img.addEventListener('error', function() {
                this.src = "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%2394a3b8' style='background-color:%23f1f5f9;width:100%;height:100%;'><path fill-rule='evenodd' d='M7.5 6a4.5 4.5 0 119 0 4.5 4.5 0 01-9 0zM3.751 20.105a8.25 8.25 0 0116.498 0 .75.75 0 01-.437.695A18.683 18.683 0 0112 22.5c-2.786 0-5.433-.608-7.812-1.7a.75.75 0 01-.437-.695z' clip-rule='evenodd'/></svg>";
            });
            avatarContainer = img;
        } else {
            const div = document.createElement('div');
            div.className = 'user-hint-avatar-fallback';
            div.textContent = (data.first_name ? data.first_name.charAt(0) : 'U').toUpperCase();
            avatarContainer = div;
        }
        row.appendChild(avatarContainer);

        const details = document.createElement('div');
        details.className = 'user-hint-details';

        const nameEl = document.createElement('div');
        nameEl.className = 'user-hint-name';
        nameEl.textContent = ((data.first_name || '') + ' ' + (data.last_name || '')).trim() || 'No Name';
        details.appendChild(nameEl);

        if (data.email) {
            const emailEl = document.createElement('div');
            emailEl.className = 'user-hint-email';
            emailEl.textContent = data.email;
            details.appendChild(emailEl);
        }

        if (data.phone) {
            const phoneEl = document.createElement('div');
            phoneEl.className = 'user-hint-phone';
            phoneEl.textContent = data.phone;
            details.appendChild(phoneEl);
        }

        row.appendChild(details);
        tooltipEl.appendChild(row);
        document.body.appendChild(tooltipEl);

        const rect = target.getBoundingClientRect();
        const { width, height } = tooltipEl.getBoundingClientRect();
        const top = rect.bottom + height + 8 <= window.innerHeight ? rect.bottom + 8 : rect.top - height - 8;
        tooltipEl.style.top = Math.max(8, top) + 'px';
        tooltipEl.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
    }

    function onEnter(e) {
        if (e.pointerType === 'touch') return;
        const el = e.target.closest('.user-hint-trigger') ||
            (e.type === 'focusin' ? e.target.querySelector('.user-hint-trigger') : null);
        if (!el || el === activeTarget) return;
        const userId = el.getAttribute('data-user-id');
        if (!userId) return;

        removeTooltip();
        activeTarget = el;
        hoverTimer = setTimeout(() => {
            const cached = el.getAttribute('data-user-cached');
            if (cached) {
                try {
                    const data = JSON.parse(cached);
                    showTooltip(el, data);
                    return;
                } catch (err) {}
            }

            fetch('/users/ajax-info?id=' + encodeURIComponent(userId), { credentials: 'same-origin' })
                .then(r => {
                    if (!r.ok) throw new Error('HTTP error ' + r.status);
                    return r.json();
                })
                .then(resp => {
                    if (resp && resp.success && resp.user) {
                        const data = resp.user;
                        el.setAttribute('data-user-cached', JSON.stringify(data));
                        showTooltip(el, data);
                    }
                }).catch(err => {
                    console.error(err);
                    if (el === activeTarget) removeTooltip();
                });
        }, 180);
    }

    document.addEventListener('pointerover', onEnter);
    document.addEventListener('pointerout', e => {
        if (activeTarget?.contains(e.target) && !activeTarget.contains(e.relatedTarget)) removeTooltip();
    });
    document.addEventListener('focusin', e => {
        if (e.target.matches(':focus-visible')) onEnter(e);
    });
    document.addEventListener('focusout', removeTooltip);
    document.addEventListener('pointerdown', removeTooltip);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') removeTooltip();
    });
    document.addEventListener('pjax:beforeReplace', removeTooltip);
    window.addEventListener('scroll', removeTooltip, true);
    window.addEventListener('resize', removeTooltip);

    window.addEventListener('beforeunload', removeTooltip);
    window.addEventListener('popstate', removeTooltip);
    window.addEventListener('hashchange', removeTooltip);
})();
JS
        );
    }
}
