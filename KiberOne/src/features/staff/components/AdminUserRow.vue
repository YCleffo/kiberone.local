<template>
    
    <div v-if="mode === 'desktop'" class="admin-user-row">
        <div class="admin-user-main f faic g12">
            <AppAvatar
                :src="hasAvatar ? avatarUrl : ''"
                :name="computedFullName"
                :initials="computedInitials"
                @error="emit('avatar-error', user)"
            />
            <div class="f fdc min-w-0">
                <AppButton class="user-name-text admin-profile-link pointer"
                    @click="emit('open-profile', user)">
                    {{ computedFullName }}
                </AppButton>
                <span class="user-id-text">ID: {{ user.id }}</span>
            </div>
        </div>

        <div class="admin-email-cell text-truncate">
            {{ user.email || 'Эл. почта не указана' }}
        </div>

        <div>
            <AppBadge :variant="computedRoleVariant" class="role-badge" :class="computedRoleDbClass">
                {{ computedRoleLabel }}
            </AppBadge>
        </div>

        <div class="f fw g6 group-badges-list">
            <template v-if="groups.length > 0">
                <AppBadge v-for="g in groups" :key="g.id" class="group-badge">
                    {{ g.name }}
                </AppBadge>
            </template>
            <span v-else class="no-groups-text">Групп нет</span>
        </div>

        <div class="admin-last-visit-cell f faic g6">
            <AppBadge v-if="isUserOnline" variant="success" dot class="online-dot-badge f faic g6" title="Сейчас в сети">
                В сети
            </AppBadge>
            <span v-else class="last-visit-text" :class="{ 'text-muted': !userLastVisit }">
                {{ formattedLastVisit }}
            </span>
        </div>

        <div class="admin-actions f faic fjcc g6">
            <template v-if="canManage">
                <AppButton class="action-btn edit-btn f faic fjcc" title="Редактировать"
                    aria-label="Редактировать" @click="emit('edit', user)">
                    <AppIcon name="edit" size="18" color="var(--white)" />
                </AppButton>
                <AppButton class="action-btn reset-btn f faic fjcc" title="Сбросить пароль"
                    aria-label="Сбросить пароль" @click="emit('reset-password', user)">
                    <AppIcon name="settings" size="18" color="var(--white)" />
                </AppButton>
            </template>
            <span v-else class="protected-staff-note">Защищён</span>
        </div>
    </div>

    
    <div v-else class="mobile-card f fdc g12">
        <div class="f faic fjcsb g12">
            <div class="f faic g12 min-w-0">
                <AppAvatar
                    size="sm"
                    :src="hasAvatar ? avatarUrl : ''"
                    :name="computedFullName"
                    :initials="computedInitials"
                    @error="emit('avatar-error', user)"
                />
                <div class="f fdc min-w-0">
                    <AppButton class="user-name-text admin-profile-link pointer"
                        @click="emit('open-profile', user)">
                        {{ computedFullName }}
                    </AppButton>
                    <span class="user-email-text text-truncate">{{
                        user.email || 'Эл. почта не указана'
                    }}</span>
                </div>
            </div>
            <AppBadge :variant="computedRoleVariant" class="role-badge" :class="computedRoleDbClass">
                {{ computedRoleLabel }}
            </AppBadge>
        </div>

        <div class="f fdc g6">
            <span class="label-heading">Группы</span>
            <div class="f fw g4">
                <template v-if="groups.length > 0">
                    <AppBadge v-for="g in groups" :key="g.id" class="group-badge">
                        {{ g.name }}
                    </AppBadge>
                </template>
                <span v-else class="no-groups-text">Групп нет</span>
            </div>
        </div>

        <div class="f faic fjcsb g6 admin-mobile-last-visit">
            <span class="label-heading">Последний визит</span>
            <AppBadge v-if="isUserOnline" variant="success" dot class="online-dot-badge f faic g6">
                В сети
            </AppBadge>
            <span v-else class="last-visit-text" :class="{ 'text-muted': !userLastVisit }">
                {{ formattedLastVisit }}
            </span>
        </div>

        <div class="f g12">
            <template v-if="canManage">
                <AppButton variant="primary" class="w-100 f faic fjcc g6 h-44"
                    @click="emit('edit', user)">
                    <AppIcon name="edit" size="16" />
                    <span>Изменить</span>
                </AppButton>
                <AppButton variant="danger" class="w-100 f faic fjcc g6 h-44"
                    @click="emit('reset-password', user)">
                    <AppIcon name="settings" size="16" />
                    <span>Пароль</span>
                </AppButton>
            </template>
            <span v-else class="protected-staff-note w-100">Защищён</span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getRoleLabel, roleMapToDb } from '@/features/auth/lib/roleLabels.js'
import { formatLastVisit } from '@/shared/lib/dateHelpers.js'

const props = defineProps({
    user: {
        type: Object,
        required: true
    },
    mode: {
        type: String,
        default: 'desktop',
        validator: (val) => ['desktop', 'mobile'].includes(val)
    },
    groups: {
        type: Array,
        default: () => []
    },
    canManage: {
        type: Boolean,
        default: true
    },
    avatarUrl: {
        type: String,
        default: ''
    },
    hasAvatar: {
        type: Boolean,
        default: false
    },
    initials: {
        type: String,
        default: ''
    },
    fullName: {
        type: String,
        default: ''
    },
    roleLabel: {
        type: String,
        default: ''
    },
    roleDbClass: {
        type: String,
        default: ''
    },
    isOnline: {
        type: Boolean,
        default: false
    },
    lastVisit: {
        type: [String, Number, Date],
        default: null
    }
})

const emit = defineEmits(['open-profile', 'edit', 'reset-password', 'avatar-error'])

const computedFullName = computed(() => {
    if (props.fullName) return props.fullName
    const name = `${props.user?.first_name || ''} ${props.user?.last_name || ''}`.trim()
    return name || props.user?.email || `Сотрудник № ${props.user?.id || ''}`
})

const computedInitials = computed(() => {
    if (props.initials) return props.initials
    const first = (props.user?.first_name || '')[0] || ''
    const last = (props.user?.last_name || '')[0] || ''
    return (first + last).toUpperCase() || 'U'
})

const computedRoleLabel = computed(() => {
    if (props.roleLabel) return props.roleLabel
    return props.user?.isSuperAdmin ? 'Суперадмин' : getRoleLabel(props.user?.role)
})

const computedRoleDbClass = computed(() => {
    if (props.roleDbClass) return props.roleDbClass
    return props.user?.isSuperAdmin ? 'superadmin' : roleMapToDb(props.user?.role)
})

const computedRoleVariant = computed(() => {
    const dbRole = roleMapToDb(props.user?.role)
    if (dbRole === 'admin') return 'danger'
    if (dbRole === 'tutor') return 'primary'
    return 'default'
})

const userLastVisit = computed(() => {
    return props.lastVisit ?? props.user?.last_visit ?? null
})

const isUserOnline = computed(() => {
    return Boolean(props.isOnline || props.user?.online)
})

const formattedLastVisit = computed(() => {
    return formatLastVisit(userLastVisit.value, isUserOnline.value, 'Никогда')
})
</script>
