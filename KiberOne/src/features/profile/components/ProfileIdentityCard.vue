<script setup>
import { computed } from 'vue'
import { maskProfileEmail } from '@/shared/lib/email.js'

const props = defineProps({
    firstName: { type: String, default: '' },
    lastName: { type: String, default: '' },
    avatar: { type: String, default: '' },
    email: { type: String, default: '' },
    birthdate: { type: String, default: '' },
    showBirthdate: Boolean,
    canEdit: { type: Boolean, default: true }
})

const emit = defineEmits(['edit'])
const fullName = computed(
    () => [props.firstName, props.lastName].filter(Boolean).join(' ').trim() || 'Профиль'
)
const maskedEmail = computed(() => maskProfileEmail(props.email))
</script>

<template>
    <header class="profile-identity-card">
        <AppAvatar
            :src="avatar"
            :name="fullName"
            :size="84"
            class="profile-identity-avatar"
            alt="Фото профиля"
        />
        <div class="profile-identity-info">
            <h2>{{ fullName }}</h2>
            <div class="profile-identity-details">
                <span class="profile-identity-detail">{{ maskedEmail }}</span>
                <span v-if="showBirthdate" class="profile-identity-detail">
                    <AppIcon name="calendar" size="16" />{{
                        birthdate || 'Дата рождения не указана'
                    }}
                </span>
            </div>
            <div v-if="$slots.meta" class="profile-identity-meta"><slot name="meta" /></div>
        </div>
        <div v-if="canEdit || $slots.actions" class="profile-identity-actions">
            <AppButton v-if="canEdit" variant="secondary" icon="edit" @click="emit('edit')"
                >Редактировать</AppButton
            >
            <slot name="actions" />
        </div>
    </header>
</template>

<style scoped>
.profile-identity-card {
    display: flex;
    align-items: center;
    gap: var(--gap-16);
    padding: var(--padding-24);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}
.profile-identity-avatar {
    flex-shrink: 0;
}
.profile-identity-info {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-width: 0;
    gap: var(--gap-8);
}
.profile-identity-info h2 {
    margin: 0;
    font-size: var(--font-size-22);
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.profile-identity-details,
.profile-identity-meta,
.profile-identity-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--gap-8) var(--gap-16);
}
.profile-identity-detail {
    display: flex;
    align-items: center;
    gap: var(--gap-6);
    font-size: var(--font-size-13);
    color: var(--text-secondary);
    overflow-wrap: anywhere;
    min-width: 0;
}
.profile-identity-detail :deep(svg) {
    flex-shrink: 0;
}
.profile-identity-actions {
    flex-shrink: 0;
    justify-content: flex-end;
    gap: var(--gap-8);
}
@media (max-width: 768px) {
    .profile-identity-card {
        padding: var(--padding-16);
        flex-wrap: wrap;
        gap: var(--gap-12);
    }
    .profile-identity-info {
        flex: 1 1 180px;
    }
    .profile-identity-actions {
        width: 100%;
        justify-content: flex-start;
    }
    .profile-identity-actions :deep(button) {
        flex: 1 1 auto;
    }
}
</style>
