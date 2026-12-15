<script setup>
import { computed, ref, watch } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'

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
    inlineEditField: {
        type: String,
        default: null
    },
    inlineEditValue: {
        type: String,
        default: ''
    },
    isHeadersControls: {
        type: Boolean,
        default: false
    },
    isMenuOpenRight: {
        type: Boolean,
        default: false
    },
    showNameFields: {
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
    showPassword: {
        type: Boolean,
        default: true
    },
    showSessions: {
        type: Boolean,
        default: true
    },
    showLogout: {
        type: Boolean,
        default: true
    },
    headingPrefix: {
        type: String,
        default: 'Добро пожаловать'
    },
    userInfoClass: {
        type: [String, Array, Object],
        default: ''
    },
    avatarHoverClass: {
        type: [String, Array, Object],
        default: ''
    },
    logoutClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits([
    'edit-field',
    'start-inline-edit',
    'save-inline-edit',
    'cancel-inline-edit',
    'update:inlineEditValue',
    'open-sessions',
    'open-group',
    'logout'
])

const { getAvatarUrl } = useAvatarUrl()
const hasAvatarError = ref(false)

watch(
    () => props.avatar,
    () => {
        hasAvatarError.value = false
    }
)

const fullName = computed(
    () => `${props.firstName} ${props.lastName}`.trim() || props.email || 'Профиль'
)
const hasAvatar = computed(() => Boolean(props.avatar) && !hasAvatarError.value)
const initials = computed(() => {
    const value = [props.firstName, props.lastName]
        .filter(Boolean)
        .map((part) => String(part).trim().charAt(0).toUpperCase())
        .join('')
    return value || 'KO'
})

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

const saveInlineEdit = (field) => {
    emit('save-inline-edit', field)
}

const startOrSaveInlineEdit = (field, value) => {
    if (!props.canEdit) return
    if (props.inlineEditField === field) {
        saveInlineEdit(field)
        return
    }
    emit('start-inline-edit', field, value)
}
</script>

<template>
    <div class="lk scrollbar" :class="{ height__on__time: isHeadersControls }">
        <div class="profile-page f fdc g12">
            <header class="profile-header profile-card f faic fjcsb g12">
                <div class="profile-header__identity f faic g12">
                    <div class="profile-avatar f fjcc faic relative avatar__hover"
                        :class="[avatarHoverClass, { no__avatar: !avatar || hasAvatarError }]">
                        <AppButton v-if="canEdit" class="avatar__change f faic fjcc pointer"
                            :class="{ 'selected-field': selectedField === 'avatar' }" @click="editField('avatar', avatar)">
                            <AppIcon name="edit" color="var(--white)" />
                        </AppButton>
                        <div class="profile-avatar-media">
                            <template v-if="hasAvatar">
                                <img :src="getAvatarUrl(avatar)" alt="Аватар профиля" class="avatar"
                                    @error="hasAvatarError = true" />
                                <img :src="getAvatarUrl(avatar)" alt="Аватар профиля" class="avatar__blur"
                                    @error="hasAvatarError = true" />
                            </template>
                            <template v-else>
                                <span class="profile-avatar-initials f faic fjcc">{{ initials }}</span>
                            </template>
                        </div>
                    </div>
                    <div class="profile-header__info f fdc g6">
                        <h2>{{ fullName }}</h2>
                        <div class="profile-badges f faic g6">
                            <span class="profile-badge profile-badge--status f faic g6"
                                :class="{ 'is-online': isOnline }">
                                <span class="profile-badge__dot" />
                                {{ lastVisitLabel }}
                            </span>
                            <span v-if="roleLabel" class="profile-badge">{{ roleLabel }}</span>
                            <span v-if="showSessions && activeSessionsCount > 0" class="profile-badge">
                                Сессий: {{ activeSessionsCount }}
                            </span>
                        </div>
                    </div>
                </div>

                <aside v-if="showLogout" :class="[
                    'profile-logout-panel f fdc',
                    logoutClass
                ]">
                    <AppButton variant="danger" icon="logout" icon-position="right" class="profile-logout-button"
                        aria-label="Выйти из аккаунта" title="Выйти из аккаунта" @click="$emit('logout')">
                        Выйти из аккаунта
                    </AppButton>
                </aside>
            </header>

            <section class="profile-card profile-fields-card f fdc g12">
                <header class="profile-section-header f faic fjcsb g12">
                    <h3>Личные данные</h3>
                </header>

                <div class="profile-fields-grid g12">
                    <div v-if="showNameFields" class="user__info__item f fdc firstname-tile"
                        :class="{ 'selected-field': inlineEditField === 'first_name' }">
                        <div class="f fjcsb w-100 u__title" :class="{ pointer: canEdit }"
                            @click="startOrSaveInlineEdit('first_name', firstName)">
                            <strong>Имя</strong>
                            <AppIcon v-if="canEdit" :name="inlineEditField === 'first_name' ? 'check' : 'edit'"
                                class="edit-action-icon" color="var(--blue__white)" />
                        </div>
                        <div class="u__cont w-100 f faic" @click="
                            canEdit &&
                            inlineEditField !== 'first_name' &&
                            $emit('start-inline-edit', 'first_name', firstName)
                            ">
                            <AppInput v-if="inlineEditField === 'first_name'" id="inline-input-first_name"
                                :model-value="inlineEditValue"
                                @update:model-value="$emit('update:inlineEditValue', $event)"
                                name="inline_first_name" type="text" autocomplete="given-name"
                                placeholder="Введите имя" aria-label="Имя" input-class="inline-edit-input"
                                @keydown.enter="saveInlineEdit('first_name')" @keydown.esc="$emit('cancel-inline-edit')"
                                @blur="saveInlineEdit('first_name')" class="w-100" />
                            <span v-else class="pointer">{{ firstName }}</span>
                        </div>
                    </div>

                    <div v-if="showNameFields" class="user__info__item f fdc lastname-tile"
                        :class="{ 'selected-field': inlineEditField === 'last_name' }">
                        <div class="f fjcsb w-100 u__title" :class="{ pointer: canEdit }"
                            @click="startOrSaveInlineEdit('last_name', lastName)">
                            <strong>Фамилия</strong>
                            <AppIcon v-if="canEdit" :name="inlineEditField === 'last_name' ? 'check' : 'edit'"
                                class="edit-action-icon" color="var(--blue__white)" />
                        </div>
                        <div class="u__cont w-100 f faic" @click="
                            canEdit &&
                            inlineEditField !== 'last_name' &&
                            $emit('start-inline-edit', 'last_name', lastName)
                            ">
                            <AppInput v-if="inlineEditField === 'last_name'" id="inline-input-last_name"
                                :model-value="inlineEditValue"
                                @update:model-value="$emit('update:inlineEditValue', $event)"
                                name="inline_last_name" type="text" autocomplete="family-name"
                                placeholder="Введите фамилию" aria-label="Фамилия" input-class="inline-edit-input"
                                @keydown.enter="saveInlineEdit('last_name')" @keydown.esc="$emit('cancel-inline-edit')"
                                @blur="saveInlineEdit('last_name')" class="w-100" />
                            <span v-else class="pointer">{{ lastName }}</span>
                        </div>
                    </div>

                    <div class="user__info__item f fdc email-tile"
                        :class="{ 'selected-field': selectedField === 'email' }">
                        <div class="f fjcsb w-100 u__title" :class="{ pointer: canEdit }"
                            @click="editField('email', email)">
                            <strong>Эл. почта</strong>
                            <AppIcon v-if="canEdit" name="edit" class="edit-action-icon" color="var(--blue__white)" />
                        </div>
                        <span class="u__cont w-100 f faic">{{ email || 'Не указана' }}</span>
                    </div>

                    <div v-if="showPassword" class="user__info__item f fdc password-tile"
                        :class="{ 'selected-field': selectedField === 'password' }">
                        <div class="f fjcsb w-100 u__title" :class="{ pointer: canEdit }"
                            @click="editField('password', '')">
                            <strong>Пароль</strong>
                            <AppIcon v-if="canEdit" name="edit" class="edit-action-icon" color="var(--blue__white)" />
                        </div>
                        <span class="u__cont w-100 f faic">••••••••••••</span>
                    </div>

                    <div v-if="showBirthdate" class="user__info__item f fdc birthdate-tile"
                        :class="{ 'selected-field': selectedField === 'birthdate' }">
                        <div class="f fjcsb w-100 u__title" :class="{ pointer: canEdit }"
                            @click="editField('birthdate', formattedBirthdate)">
                            <strong>Дата рождения</strong>
                            <AppIcon v-if="canEdit" name="edit" class="edit-action-icon" color="var(--blue__white)" />
                        </div>
                        <span class="u__cont w-100 f faic">{{
                            formattedBirthdate || 'Выберите дату'
                            }}</span>
                    </div>

                </div>
            </section>

            <section v-if="showGroups" class="profile-groups-panel profile-card f fdc g12 groups groups-tile"
                :class="{ 'selected-field': selectedField === 'groups' }">
                <header class="profile-groups-header f fjcsb faic g12">
                    <div class="f fdc g4">
                        <strong>Группы</strong>
                        <span>Нажмите на группу, чтобы открыть список учеников</span>
                    </div>
                    <AppButton v-if="canEditGroups" class="profile-groups-edit f faic fjcc pointer"
                        title="Изменить группы" @click="editField('groups', userGroups)">
                        <AppIcon name="edit" color="var(--blue__white)" />
                    </AppButton>
                </header>

                <div v-if="userGroups.length" class="profile-groups-grid">
                    <AppButton v-for="group in userGroups" :key="groupKey(group)"
                        class="profile-group-card f faic g12 pointer" @click="$emit('open-group', group)">
                        <span class="profile-group-initials f faic fjcc">{{
                            groupLabel(group).slice(0, 2).toUpperCase()
                            }}</span>
                        <span class="profile-group-card-main f fdc g4 min-w-0">
                            <strong class="text-truncate">{{ groupLabel(group) }}</strong>
                            <small class="text-truncate">{{ groupStudentsLabel(group) }}</small>
                        </span>
                        <AppIcon name="arrow-down" class="profile-group-arrow f-sh rotate-minus-90"
                            color="var(--blue__white)" />
                    </AppButton>
                </div>
                <AppEmptyState v-else title="Групп пока нет" class="profile-groups-empty" />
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
    color: var(--blue__white);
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

.profile-header {
    flex-wrap: wrap;
}

.profile-header__identity {
    flex: 1 1 260px;
    min-width: 0;
}

.profile-header__info {
    min-width: 0;
}

.profile-header__info h2 {
    max-width: 100%;
    color: var(--blue__white);
    font-size: var(--font-size-20);
    font-weight: 700;
    line-height: 1.2;
    overflow-wrap: anywhere;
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

.profile-avatar {
    width: 96px;
    height: 96px;
    flex: 0 0 96px;
    border-radius: 100%;
    background: var(--main-color-mutted-1);
    overflow: visible;
}

.profile-avatar-media {
    width: 100%;
    height: 100%;
    overflow: hidden;
    border-radius: 100%;
}

.profile-avatar .avatar,
.profile-avatar .avatar__blur {
    width: 100%;
    height: 100%;
    border-radius: inherit;
    object-fit: cover;
    pointer-events: none;
    user-select: none;
}

.profile-avatar .avatar {
    z-index: 1;
}

.profile-avatar .avatar__blur,
.profile-avatar .avatar__hover::after {
    display: none;
}

.profile-avatar-initials {
    width: 100%;
    height: 100%;
    border-radius: 100%;
    background: var(--main-color);
    color: var(--text-on-accent);
    font-size: var(--font-size-28);
    font-weight: 700;
}

.avatar__change {
    position: absolute;
    right: -4px;
    bottom: -4px;
    top: auto;
    width: var(--control-height-small);
    height: var(--control-height-small);
    border-radius: 100%;
    background: var(--main-color);
    box-shadow: 0 0 0 2px var(--surface-primary);
    z-index: 3;
}

.profile-logout-panel {
    flex: 0 0 auto;
}

.profile-logout-button {
    min-width: 200px;
}

.profile-section-header h3,
.profile-groups-header strong {
    color: var(--blue__white);
    font-size: var(--font-size-16);
    font-weight: 700;
}

.profile-groups-header span {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
}

.profile-fields-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    grid-auto-rows: auto;
    width: 100%;
    gap: var(--gap-12);
}

.user__info__item {
    width: 100%;
    min-width: 0;
    min-height: 88px;
    overflow: hidden;
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--blue__white);
    box-shadow: inset 0 0 0 1px var(--divider-color);
    transition:
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard);
}

.user__info__item:hover {
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-3);
}

.user__info__item.selected-field {
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.user__info__item .u__title {
    padding: var(--padding-12) var(--padding-14) var(--padding-4);
    box-shadow: none;
}

.user__info__item .u__title strong {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
    font-weight: 600;
}

.user__info__item .u__cont {
    min-width: 0;
    padding: var(--padding-4) var(--padding-14) var(--padding-12);
    color: var(--blue__white);
    font-size: var(--font-size-15);
    font-weight: 600;
    text-align: left;
    overflow-wrap: anywhere;
    justify-content: flex-start;
    align-items: center;
}

.edit-action-icon {
    opacity: 0;
    transition: opacity var(--app-transition-speed) var(--motion-ease-standard);
}

.user__info__item:hover .edit-action-icon,
.user__info__item:focus-within .edit-action-icon,
.user__info__item.selected-field .edit-action-icon {
    opacity: 1;
}

.inline-edit-input {
    width: 100%;
    height: var(--control-height-small);
    padding: 0 var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--blue__white);
    font-family: inherit;
    font-size: var(--font-size-14);
    text-align: left;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-3);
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
    color: var(--blue__white);
    text-align: left;
    box-shadow: inset 0 0 0 1px var(--divider-color);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.profile-group-card:hover {
    background: var(--surface-hover);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-3);
}

.profile-group-initials {
    width: var(--control-height-small);
    height: var(--control-height-small);
    flex: 0 0 var(--control-height-small);
    border-radius: 100%;
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: var(--font-size-11);
    font-weight: 700;
}

.profile-group-card-main {
    flex: 1;
    min-width: 0;
}

.profile-group-card-main strong {
    color: var(--blue__white);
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

@media (hover: hover) and (pointer: fine) {
    .profile-groups-edit,
    .avatar__change {
        opacity: 0;
        pointer-events: none;
        transform: scale(0.9);
        transition:
            opacity var(--app-transition-speed) var(--motion-ease-standard),
            transform var(--app-transition-speed) var(--motion-ease-standard);
    }

    .profile-groups-panel:hover .profile-groups-edit,
    .profile-groups-panel:focus-within .profile-groups-edit,
    .avatar__hover:hover .avatar__change,
    .avatar__hover:focus-within .avatar__change,
    .avatar__change.selected-field {
        opacity: 1;
        pointer-events: auto;
        transform: none;
    }
}

@media (max-width: 768px) {
    .profile-card {
        padding: var(--padding-14);
    }

    .profile-header {
        align-items: stretch;
    }

    .profile-header__identity {
        flex-direction: column;
        align-items: center;
        text-align: center;
        width: 100%;
    }

    .profile-header__info {
        align-items: center;
    }

    .profile-badges {
        justify-content: center;
    }

    .profile-avatar {
        width: 80px;
        height: 80px;
        flex-basis: 80px;
    }

    .profile-avatar-initials {
        font-size: var(--font-size-24);
    }

    .profile-logout-panel,
    .profile-logout-button {
        width: 100%;
    }
}

@media (max-width: 540px) {
    .profile-fields-grid,
    .profile-groups-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
