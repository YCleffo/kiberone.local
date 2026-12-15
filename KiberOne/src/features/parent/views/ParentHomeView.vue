<script setup>
import { onMounted, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import ActiveSessionsPanel from '@/features/profile/components/ActiveSessionsPanel.vue'

const children = ref([])
const isLoading = ref(true)
const loadError = ref('')
const parentStore = useParentStore()

onMounted(async () => {
    try {
        const res = await api.get(apiConfig.parentChildData)
        const payload = res.data?.data || res.data
        if (res.data.success) {
            children.value = payload.children || []
            parentStore.children = children.value
            // If selectedChild is not set, set it to the first child by default
            if (!parentStore.selectedChild && children.value.length > 0) {
                parentStore.setSelectedChild(children.value[0])
            }
        } else {
            loadError.value =
                payload.message || res.data.error?.message || 'Не удалось загрузить детей'
        }
    } catch {
        loadError.value = 'Ошибка загрузки данных родителя'
    } finally {
        isLoading.value = false
    }
})
</script>

<template>
    <div class="parent-scope parent-page parent-home-page site-wrapper pb">
        <section class="section section-p">
            <div class="container__big">
                <div class="f faic fjcsb section__head parent-page-head">
                    <div class="f fdc g6">
                        <h2
                            class="title__section title__section-two"
                            data-aos="fade-up"
                            data-aos-duration="1000"
                        >
                            Кабинет Родителя
                        </h2>
                        <p class="parent-page-subtitle">
                            Выберите ребёнка, чтобы посмотреть успеваемость и домашние задания
                        </p>
                    </div>
                </div>

                <ActiveSessionsPanel class="parent-sessions-panel" />

                <AppLoading
                    v-if="isLoading"
                    class="parent-loading"
                    spinner-class="parent-spinner"
                />

                <AppEmptyState
                    v-else-if="loadError || children.length === 0"
                    icon="user-add"
                    :title="loadError || 'Дети не привязаны'"
                    description="Обратитесь к администратору, чтобы привязать ребенка к родительскому аккаунту."
                    class="parent-empty-state"
                />

                <div v-else class="parent-children-grid">
                    <div
                        v-for="child in children"
                        :key="child.id"
                        class="parent-child-card f fdc fjcsb"
                        :class="{
                            'parent-child-card--active': parentStore.selectedChild?.id === child.id
                        }"
                    >
                        <AppBadge
                            v-if="parentStore.selectedChild?.id === child.id"
                            variant="success"
                            dot
                            class="parent-child-badge f faic g6"
                        >
                            <template #dot>
                                <span class="parent-pulse-dot" />
                            </template>
                            Активен
                        </AppBadge>

                        <div class="parent-child-card__header f faic g12">
                            <div class="parent-avatar-box f faic fjcc">
                                <AppAvatar
                                    :src="child.avatar"
                                    :name="
                                        `${child.first_name || ''} ${child.last_name || ''}`.trim()
                                    "
                                    alt="Аватар ребёнка"
                                    class="parent-child-avatar"
                                />
                            </div>
                            <div class="parent-child-info f fdc g4">
                                <h3 class="parent-child-name">
                                    {{ child.first_name }} {{ child.last_name }}
                                </h3>
                                <AppBadge variant="secondary" class="parent-relation-badge">
                                    {{ child.relation || 'Ребенок' }}
                                </AppBadge>
                            </div>
                        </div>

                        <div class="parent-child-card__body f fdc g12">
                            <div class="parent-info-row f fjcsb faic g12">
                                <span class="parent-info-label">Группа:</span>
                                <span class="parent-info-value">{{
                                    child.group?.name || '—'
                                }}</span>
                            </div>
                            <div class="parent-info-row f fjcsb faic g12">
                                <span class="parent-info-label">Кибероны:</span>
                                <span class="parent-info-value parent-cyberons-value">
                                    {{ child.balance !== undefined ? child.balance : 0 }}
                                </span>
                            </div>
                        </div>

                        <div class="parent-child-card__actions">
                            <AppButton
                                v-if="parentStore.selectedChild?.id !== child.id"
                                @click="parentStore.setSelectedChild(child)"
                                class="parent-select-btn"
                            >
                                Выбрать ребенка
                            </AppButton>
                            <div v-else class="parent-active-actions f fdc g12">
                                <AppButton
                                    to="/progress"
                                    class="parent-action-btn parent-action-btn--progress f faic fjcc g12"
                                >
                                    <AppIcon name="module" />
                                    <span>Успеваемость</span>
                                </AppButton>
                                <AppButton
                                    to="/homework-parent"
                                    class="parent-action-btn parent-action-btn--homework f faic fjcc g12"
                                >
                                    <AppIcon name="homework" />
                                    <span>Домашние задания</span>
                                </AppButton>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
<style scoped>
.student-item {
    padding: var(--padding-12);
    background: var(--bg, var(--surface-primary));
    border-radius: 8px;
    box-shadow: 0 0 2px 0 var(--main-color);
    transition: all var(--motion-duration-standard);
}

.student-item:hover {
    background: var(--bg-hover, var(--surface-hover));
}

.student-item.active {
    background: var(--main-color-mutted-1);
}

.parent-scope {
    --parent-surface: var(--white__gray);
    --parent-surface-soft: var(--white-mutted-1);
    --parent-surface-muted: var(--white-mutted-2);
    --parent-text: var(--blue__white);
    --parent-text-muted: var(--white-mutted-3);
    --parent-accent: var(--main-color);
    --parent-danger: var(--red);
    --parent-on-accent: var(--white);
    color: var(--parent-text);
}

.parent-page-head {
    margin-bottom: 24px;
}

.parent-page-subtitle {
    max-width: 720px;
    margin: 0;
    color: var(--parent-text-muted);
    font-size: 16px;
    line-height: 1.35;
}

.parent-page-subtitle strong {
    color: var(--parent-text);
}

.parent-sessions-panel {
    margin-top: 24px;
}

.parent-loading {
    padding: 60px 0;
}

.parent-spinner {
    width: 40px;
    height: 40px;
    border-radius: var(--border-radius-50, 50%);
    box-shadow:
        inset 0 4px 0 var(--parent-on-accent),
        0 0 0 4px var(--parent-surface-soft) inset;
    animation: parent-spin var(--motion-duration-long) var(--motion-ease-in-out) infinite;
}

@keyframes parent-spin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

.parent-empty-state {
    background: var(--parent-surface);
    color: var(--parent-text);
    box-shadow: 0 12px 28px var(--black-mutted-1);
    min-height: 220px;
    padding: var(--padding-24);
    margin-top: 30px;
    border-radius: var(--border-radius-20, 20px);
    text-align: center;
}

.parent-empty-state h3 {
    color: var(--parent-text);
    font-size: 22px;
}

.parent-empty-state p {
    max-width: 520px;
    margin: 0;
    color: var(--parent-text-muted);
}

.parent-children-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
    gap: var(--gap-24);
    margin-top: 30px;
}

.parent-child-card {
    min-height: 100%;
    padding: var(--padding-24);
    position: relative;
    overflow: hidden;
    border-radius: var(--border-radius-30);
    background: var(--parent-surface);
    color: var(--parent-text);
    box-shadow: 0 12px 28px var(--black-mutted-1);
    transition:
        transform var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.parent-child-card:hover {
    box-shadow: 0 16px 36px var(--black-mutted-2);
}

.parent-child-card--active {
    box-shadow:
        0 0 0 2px var(--parent-accent) inset,
        0 16px 36px var(--black-mutted-2);
}

.parent-child-badge {
    position: absolute;
    top: 20px;
    right: 20px;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-20, 20px);
    background: var(--main-color-mutted-1);
    color: var(--parent-danger);
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.parent-pulse-dot {
    width: 6px;
    height: 6px;
    border-radius: var(--border-radius-50, 50%);
    background-color: var(--parent-danger);
    animation: parent-pulse var(--motion-duration-linger) var(--motion-ease-in-out) infinite;
}

@keyframes parent-pulse {
    0%,
    100% {
        opacity: 1;
        transform: scale(1);
    }
    50% {
        opacity: 0.4;
        transform: scale(0.7);
    }
}

.parent-child-card__header {
    min-width: 0;
    margin-bottom: 20px;
    padding-right: 96px;
}

.parent-avatar-box {
    width: 64px;
    height: 64px;
    flex: 0 0 64px;
    overflow: hidden;
    border-radius: var(--border-radius-50, 50%);
    background-color: var(--parent-surface-muted);
    box-shadow: 0 0 0 2px var(--parent-surface-soft) inset;
}

.parent-child-avatar {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.parent-child-info {
    min-width: 0;
}

.parent-child-name {
    margin: 0;
    color: var(--parent-text);
    font-size: 20px;
    font-weight: 700;
    line-height: 1.15;
}

.parent-relation-badge {
    align-self: flex-start;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-20, 20px);
    background: var(--surface-raised);
    color: var(--parent-text);
    box-shadow: 0 2px 6px var(--black-mutted-1);
    font-size: 12px;
    font-weight: 600;
}

.parent-child-card__body {
    padding: var(--padding-12) 0;
    margin-bottom: 20px;
}

.parent-info-row {
    min-width: 0;
}

.parent-info-label {
    color: var(--parent-text-muted);
    font-size: 14px;
    font-weight: 500;
}

.parent-info-value {
    min-width: 0;
    color: var(--parent-text);
    font-size: 15px;
    font-weight: 600;
    text-align: right;
}

.parent-cyberons-value {
    color: var(--parent-accent);
}

.parent-child-card__actions {
    margin-top: auto;
}

.parent-select-btn {
    text-decoration: none;
    width: 100%;
    min-height: 48px;
    border-radius: var(--border-radius-30);
    background: var(--parent-accent);
    color: var(--parent-on-accent);
}

.parent-action-btn {
    text-decoration: none;
    min-height: 48px;
    border-radius: var(--border-radius-30);
    background: var(--parent-accent);
    color: var(--parent-on-accent);
}

.parent-back-btn {
    text-decoration: none;
    min-height: 48px;
    padding: 0 var(--padding-24);
    border-radius: var(--border-radius-30);
    background: var(--parent-surface);
    color: var(--parent-text);
    box-shadow: 0 0 0 1px var(--parent-surface-soft) inset;
    font-weight: 600;
    transition: background var(--app-transition-speed) var(--motion-ease-standard);
}

.parent-back-btn:hover {
    background: var(--parent-surface-soft);
}

.parent-icon-rotate-90 {
    transform: rotate(90deg);
}

.parent-homework-wrap {
    min-width: 0;
}

.parent-hw-card {
    color: var(--parent-text);
}

.parent-status-badge {
    flex: 0 0 auto;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-30);
    font-size: 13px;
    font-weight: 700;
}

.parent-status-badge.badge-secondary {
    background: var(--parent-surface-muted);
    color: var(--parent-text);
}

.parent-status-badge.badge-warning {
    background: var(--main-color-mutted-2);
    color: var(--parent-text);
}

.parent-status-badge.badge-success {
    background: var(--parent-accent);
    color: var(--parent-on-accent);
}

.parent-status-badge.badge-danger {
    background: var(--parent-danger);
    color: var(--parent-on-accent);
}

.parent-hw-divider {
    width: 100%;
}

.parent-submission-feedback {
    border-radius: var(--border-radius-12, 12px);
    background: var(--main-color-mutted-1);
    color: var(--parent-text);
    font-size: 14px;
    box-shadow: inset 4px 0 0 var(--parent-accent);
}

.parent-submission-content {
    border-radius: var(--border-radius-12, 12px);
    background: var(--parent-surface-soft);
    color: var(--parent-text);
    font-size: 14px;
}

.parent-solution-text {
    color: var(--parent-text);
    word-break: break-word;
}

.parent-empty-inline {
    color: var(--parent-text-muted);
    font-size: 16px;
    text-align: center;
}

@media (max-width: 900px) {
    .parent-page-head--homework {
        align-items: stretch;
        flex-direction: column;
        gap: var(--gap-12);
    }

    .parent-back-btn {
        width: 100%;
    }
}

@media (max-width: 768px) {
    .parent-home-page .parent-children-grid {
        grid-template-columns: 1fr;
    }

    .parent-home-page .parent-child-card__header {
        padding-right: 0;
    }

    .parent-home-page .parent-child-badge {
        position: static;
        align-self: flex-start;
        margin-bottom: 14px;
    }
}
</style>
