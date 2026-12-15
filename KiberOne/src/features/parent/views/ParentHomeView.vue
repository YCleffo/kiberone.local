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
                            size="lg"
                            pill
                            dot
                            class="parent-child-badge"
                        >
                            <template #dot>
                                <span class="parent-pulse-dot" />
                            </template>
                            Активен
                        </AppBadge>

                        <div class="parent-child-card__header f faic g12 min-w-0">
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
                            <div class="parent-child-info f fdc g4 min-w-0">
                                <h3 class="parent-child-name">
                                    {{ child.first_name }} {{ child.last_name }}
                                </h3>
                                <AppBadge
                                    variant="secondary"
                                    size="sm"
                                    pill
                                    class="parent-relation-badge"
                                >
                                    {{ child.relation || 'Ребенок' }}
                                </AppBadge>
                            </div>
                        </div>

                        <div class="parent-child-card__body f fdc g12">
                            <div class="parent-info-row f fjcsb faic g12 min-w-0">
                                <span class="parent-info-label">Группа:</span>
                                <span class="parent-info-value min-w-0">{{
                                    child.group?.name || '—'
                                }}</span>
                            </div>
                            <div class="parent-info-row f fjcsb faic g12 min-w-0">
                                <span class="parent-info-label">Кибероны:</span>
                                <span class="parent-info-value parent-cyberons-value min-w-0">
                                    {{ child.balance !== undefined ? child.balance : 0 }}
                                </span>
                            </div>
                        </div>

                        <div class="parent-child-card__actions">
                            <AppButton
                                v-if="parentStore.selectedChild?.id !== child.id"
                                variant="primary"
                                block
                                @click="parentStore.setSelectedChild(child)"
                                class="parent-select-btn"
                            >
                                Выбрать ребенка
                            </AppButton>
                            <div v-else class="parent-active-actions f fdc g12">
                                <AppButton
                                    to="/progress"
                                    variant="primary"
                                    class="parent-action-btn parent-action-btn--progress g12"
                                >
                                    <AppIcon name="module" />
                                    <span>Успеваемость</span>
                                </AppButton>
                                <AppButton
                                    to="/homework-parent"
                                    variant="primary"
                                    class="parent-action-btn parent-action-btn--homework g12"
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
    font-size: var(--font-size-16);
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
    border-radius: var(--border-radius-50);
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
    border-radius: var(--border-radius-20);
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
}

.parent-pulse-dot {
    width: 6px;
    height: 6px;
    border-radius: var(--border-radius-50);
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
    margin-bottom: 20px;
    padding-right: 96px;
}

.parent-avatar-box {
    width: 64px;
    height: 64px;
    flex: 0 0 64px;
    overflow: hidden;
    border-radius: var(--border-radius-50);
    background-color: var(--parent-surface-muted);
    box-shadow: 0 0 0 2px var(--parent-surface-soft) inset;
}

.parent-child-avatar {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.parent-child-name {
    margin: 0;
    color: var(--parent-text);
    font-size: var(--font-size-20);
    font-weight: 700;
    line-height: 1.15;
}

.parent-relation-badge {
    align-self: flex-start;
}

.parent-child-card__body {
    padding: var(--padding-12) 0;
    margin-bottom: 20px;
}

.parent-info-label {
    color: var(--parent-text-muted);
    font-size: var(--font-size-14);
    font-weight: 500;
}

.parent-info-value {
    color: var(--parent-text);
    font-size: var(--font-size-15);
    font-weight: 600;
    text-align: right;
}

.parent-cyberons-value {
    color: var(--parent-accent);
}

.parent-child-card__actions {
    margin-top: auto;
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
