<script setup>
import ProfileIdentityCard from './ProfileIdentityCard.vue'
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    firstName: {
        type: String,
        default: ''
    },
    lastName: {
        type: String,
        default: ''
    },
    avatar: {
        type: String,
        default: ''
    },
    email: {
        type: String,
        default: ''
    },
    formattedBirthdate: {
        type: String,
        default: ''
    },
    roleLabel: {
        type: String,
        default: ''
    },
    userGroups: {
        type: Array,
        default: () => []
    },
    activeSessionsCount: {
        type: Number,
        default: 0
    },
    lastVisit: {
        type: [String, Number],
        default: null
    },
    isOnline: {
        type: Boolean,
        default: false
    },
    selectedField: {
        type: String,
        default: null
    },
    isHeadersControls: {
        type: Boolean,
        default: false
    },
    showBirthdate: {
        type: Boolean,
        default: false
    },
    showGroups: {
        type: Boolean,
        default: false
    },
    canEdit: {
        type: Boolean,
        default: true
    },
    canEditGroups: {
        type: Boolean,
        default: false
    },
    showSessions: {
        type: Boolean,
        default: true
    },
    showLogout: {
        type: Boolean,
        default: true
    },
    logoutClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits(['edit-field', 'open-sessions', 'open-group', 'logout'])

const groupStudentsLabel = (group) => {
    const count = Number(group?.student_count ?? group?.students_count)
    if (
        Number.isFinite(count) &&
        (group?.student_count !== undefined || group?.students_count !== undefined)
    ) {
        const mod10 = count % 10
        const mod100 = count % 100
        const word =
            mod10 === 1 && mod100 !== 11
                ? 'ученик'
                : mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)
                  ? 'ученика'
                  : 'учеников'
        return `${count} ${word}`
    }
    return 'Открыть учеников'
}
const lastVisitLabel = computed(() => {
    if (props.isOnline) return 'Онлайн'
    if (!props.lastVisit) return 'Нет данных'
    const date = new Date(String(props.lastVisit).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return 'Нет данных'
    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
})

const groupLabel = (group) =>
    group.group_name || group.name || `Группа ${group.group_id || group.id}`
const groupKey = (group) => group.group_id || group.id || groupLabel(group)

const editField = (field, value) => {
    if (!props.canEdit) return
    emit('edit-field', field, value)
}
</script>

<template>
    <div class="lk scrollbar" :class="{ height__on__time: isHeadersControls }">
        <div class="profile-page f fdc g12">
            <ProfileIdentityCard
                :first-name="firstName"
                :last-name="lastName"
                :avatar="avatar"
                :email="email"
                :birthdate="formattedBirthdate"
                :show-birthdate="showBirthdate"
                :can-edit="canEdit"
                @edit="editField('profile', null)"
            >
                <template #meta>
                    <div class="profile-badges f faic g6">
                        <span
                            class="profile-badge profile-badge--status f faic g6"
                            :class="{ 'is-online': isOnline }"
                        >
                            <span class="profile-badge__dot" />
                            {{ lastVisitLabel }}
                        </span>
                        <span v-if="roleLabel" class="profile-badge">{{ roleLabel }}</span>
                        <span v-if="showSessions && activeSessionsCount > 0" class="profile-badge">
                            Сессий: {{ activeSessionsCount }}
                        </span>
                    </div>
                </template>
                <template v-if="showLogout" #actions>
                    <AppButton
                        variant="danger"
                        icon="logout"
                        icon-position="right"
                        :class="['profile-logout-button', logoutClass]"
                        @click="$emit('logout')"
                        >Выйти из аккаунта</AppButton
                    >
                </template>
            </ProfileIdentityCard>

            <section
                v-if="showGroups"
                class="profile-groups-panel profile-card f fdc g12 groups groups-tile"
                :class="{ 'selected-field': selectedField === 'groups' }"
            >
                <header class="profile-groups-header f fjcsb faic g12">
                    <div class="f fdc g4">
                        <strong>Группы</strong>
                        <span v-if="userGroups.length"
                            >Нажмите на группу, чтобы открыть список учеников</span
                        >
                    </div>
                    <AppButton
                        v-if="canEdit && canEditGroups && userGroups.length"
                        class="profile-groups-edit f faic fjcc pointer"
                        title="Изменить группы"
                        @click="editField('groups', userGroups)"
                    >
                        <AppIcon name="edit" color="var(--interactive-color)" />
                    </AppButton>
                </header>

                <div v-if="userGroups.length" class="profile-groups-grid">
                    <AppButton
                        v-for="group in userGroups"
                        :key="groupKey(group)"
                        class="profile-group-card f faic g12 pointer"
                        @click="$emit('open-group', group)"
                    >
                        <span class="profile-group-initials f faic fjcc">{{
                            groupLabel(group).slice(0, 2).toUpperCase()
                        }}</span>
                        <span class="profile-group-card-main f fdc g4 min-w-0">
                            <strong class="text-truncate">{{ groupLabel(group) }}</strong>
                            <small class="text-truncate">{{ groupStudentsLabel(group) }}</small>
                        </span>
                        <AppIcon
                            name="arrow-down"
                            class="profile-group-arrow f-sh rotate-minus-90"
                            color="var(--interactive-color)"
                        />
                    </AppButton>
                </div>
                <AppEmptyState
                    v-else
                    title="Групп пока нет"
                    :description="
                        canEdit && canEditGroups
                            ? 'Выберите группы для этого профиля.'
                            : 'Группы появятся после назначения.'
                    "
                    :action-text="canEdit && canEditGroups ? 'Изменить группы' : ''"
                    class="profile-groups-empty"
                    @action-click="editField('groups', userGroups)"
                />
            </section>

            <template v-if="showSessions">
                <slot name="sessions" />
            </template>
        </div>
    </div>
</template>
<style scoped>
.lk {
    height: 100%;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    color: var(--interactive-color);
    padding: 0;
}

.profile-page {
    width: 100%;
    padding: var(--padding-24);
}

.profile-card {
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    padding: var(--padding-20);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.profile-badges {
    flex-wrap: wrap;
}

.profile-badge {
    display: inline-flex;
    align-items: center;
    min-height: 28px;
    padding: 0 var(--padding-10);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
    font-weight: 600;
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.profile-badge__dot {
    width: 8px;
    height: 8px;
    flex: 0 0 8px;
    border-radius: 100%;
    background: var(--blue__white-mutted-4);
}

.profile-badge--status.is-online {
    color: var(--status-success-text);
}

.profile-badge--status.is-online .profile-badge__dot {
    background: var(--status-success);
}

.profile-groups-header strong {
    color: var(--interactive-color);
    font-size: var(--font-size-16);
    font-weight: 700;
}

.profile-groups-header span {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
}

.profile-groups-panel {
    width: 100%;
    min-height: 0;
}

.profile-groups-edit {
    width: var(--control-height-small);
    height: var(--control-height-small);
    flex: 0 0 var(--control-height-small);
    border-radius: 100%;
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.profile-groups-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    align-items: stretch;
    width: 100%;
    gap: var(--gap-12);
}

.profile-group-card {
    width: 100% !important;
    min-width: 0;
    min-height: 64px;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--interactive-color);
    text-align: left;
    box-shadow: inset 0 0 0 1px var(--divider-color);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.profile-group-initials {
    width: var(--control-height-small);
    height: var(--control-height-small);
    flex: 0 0 var(--control-height-small);
    border-radius: 100%;
    background: var(--main-color-mutted-1);
    color: var(--interactive-color);
    font-size: var(--font-size-11);
    font-weight: 700;
}

.profile-group-card-main {
    flex: 1;
    min-width: 0;
}

.profile-group-card-main strong {
    color: var(--interactive-color);
    font-size: var(--font-size-14);
    font-weight: 700;
}

.profile-group-card-main small {
    display: block;
    max-width: 100%;
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-11);
}

.profile-group-arrow {
    flex-shrink: 0;
    opacity: 0.7;
    color: var(--blue__white-mutted-7);
}

.profile-groups-empty {
    min-height: 72px;
    color: var(--blue__white-mutted-7);
}

@media (max-width: 768px) {
    .profile-card {
        padding: var(--padding-14);
    }
}

@media (max-width: 540px) {
    .profile-groups-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
