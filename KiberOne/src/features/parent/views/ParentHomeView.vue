<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { computed, onMounted, ref } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { ProfileAccountForm, ProfileIdentityCard } from '@/features/profile/public/profileView.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { ActiveSessionsPanel } from '@/features/profile/public/sessions.js'

const children = ref([])
const isLoading = ref(true)
const loadError = ref('')
const parentStore = useParentStore()
const authStore = useAuthStore()
const modalStore = useModalStore()
const parent = computed(() => authStore.account || {})
const editProfile = () => modalStore.openModal('Редактирование профиля', ProfileAccountForm, { modalClass: 'profile-modal' })

const load = async () => {
    isLoading.value = true
    loadError.value = ''
    try {
        children.value = await parentStore.fetchChildren({ suppressErrorModal: true })
    } catch {
        loadError.value = 'Ошибка загрузки данных родителя'
    } finally {
        isLoading.value = false
    }
}

onMounted(load)

usePageActions({
    id: 'profile-edit',
    label: 'Редактировать профиль',
    icon: 'edit',
    action: editProfile
})
</script>

<template>
    <div class="parent-scope parent-page parent-home-page">
        <section class="section section-p">
            <div>
                <div class="f faic fjcsb section__head parent-page-head">
                    <div class="f fdc g6">
                        <h2
                            class="title__section title__section-two"
                            data-aos="fade-up"
                            data-aos-duration="1000"
                        >
                            Кабинет родителя
                        </h2>
                        <p v-if="children.length && !loadError" class="parent-page-subtitle">
                            Выберите ребёнка, чтобы посмотреть успеваемость и домашние задания
                        </p>
                    </div>
                </div>

                <ProfileIdentityCard
                    :first-name="parent.first_name"
                    :last-name="parent.last_name"
                    :avatar="parent.avatar || ''"
                    :email="parent.email || ''"
                    class="parent-account-card"
                    @edit="editProfile"
                />
                <ActiveSessionsPanel class="parent-sessions-panel" />

                <AppLoading
                    v-if="isLoading"
                    class="parent-loading"
                    spinner-class="parent-spinner"
                />

                <AppEmptyState
                    v-else-if="loadError"
                    :title="loadError"
                    action-text="Повторить"
                    @action-click="load"
                />
                <AppEmptyState
                    v-else-if="children.length === 0"
                    icon="user-add"
                    title="Дети не привязаны"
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
                            >
                                Выбрать ребенка
                            </AppButton>
                            <div v-else class="parent-active-actions f fdc g12">
                                <AppButton to="/progress" variant="primary" class="g12">
                                    <AppIcon name="module" />
                                    <span>Успеваемость</span>
                                </AppButton>
                                <AppButton
                                    to="/homework-parent"
                                    variant="primary"
                                    class="g12"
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
<style src="../styles/parent.css"></style>

<style scoped>
.parent-account-card { margin-bottom: var(--padding-12); }

.parent-page-head {
    margin-bottom: var(--padding-24);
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
    margin-top: var(--padding-24);
}

.parent-loading {
    padding: var(--padding-60) 0;
}

.parent-spinner {
    width: 40px;
    height: 40px;
    border-radius: 100%;
    box-shadow:
        inset 0 4px 0 var(--parent-on-accent),
        0 0 0 4px var(--parent-surface-soft) inset;
    animation: k-spin var(--motion-duration-long) var(--motion-ease-in-out) infinite;
}

.parent-empty-state {
    background: var(--parent-surface);
    color: var(--parent-text);
    box-shadow: 0 12px 28px var(--black-mutted-1);
    min-height: 220px;
    padding: var(--padding-24);
    margin-top: var(--padding-30);
    border-radius: var(--ui-radius);
    text-align: center;
}

.parent-empty-state h3 {
    color: var(--parent-text);
    font-size: var(--font-size-22);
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
    margin-top: var(--padding-30);
}

.parent-child-card {
    min-height: 100%;
    padding: var(--padding-24);
    position: relative;
    overflow: hidden;
    border-radius: var(--ui-radius);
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
    border-radius: 100%;
    background-color: var(--parent-danger);
    animation: k-pulse-ring var(--motion-duration-linger) var(--motion-ease-in-out) infinite;
}

.parent-child-card__header {
    margin-bottom: var(--padding-24);
    padding-right: var(--padding-96);
}

.parent-avatar-box {
    width: 64px;
    height: 64px;
    flex: 0 0 64px;
    overflow: hidden;
    border-radius: 100%;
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
    margin-bottom: var(--padding-24);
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

@container page (max-width: 768px) {
    .parent-home-page .parent-children-grid {
        grid-template-columns: 1fr;
    }

    .parent-home-page .parent-child-card__header {
        padding-right: 0;
    }

    .parent-home-page .parent-child-badge {
        position: static;
        align-self: flex-start;
        margin-bottom: var(--padding-16);
    }
}
</style>
