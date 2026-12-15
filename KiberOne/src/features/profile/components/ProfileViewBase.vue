<script setup>
import { computed, ref, watch } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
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
const visibleGroups = computed(() => props.userGroups.slice(0, 3))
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
    <div class="lk f fdc g24 relative">
        <div
            :class="[
                'profile-dashboard user__info relative g12 scrollbar',
                { 'profile-dashboard--without-logout': !showLogout },
                userInfoClass,
                { height__on__time: isHeadersControls },
                { open__left: isMenuOpenRight }
            ]"
        >
            <aside class="profile-identity-panel f fdc faic avatar__container avatar-tile">
                <div
                    class="f fjcc faic avatar__hover relative"
                    :class="[avatarHoverClass, { no__avatar: !avatar || hasAvatarError }]"
                >
                    <AppButton
                        v-if="canEdit"
                        class="avatar__change f faic fjcc pointer"
                        :class="{ 'selected-field': selectedField === 'avatar' }"
                        @click="editField('avatar', avatar)"
                    >
                        <AppIcon name="edit" color="var(--white)" />
                    </AppButton>
                    <div class="profile-avatar-media">
                        <template v-if="hasAvatar">
                            <img
                                :src="getAvatarUrl(avatar)"
                                alt="Аватар профиля"
                                class="avatar"
                                @error="hasAvatarError = true"
                            />
                            <img
                                :src="getAvatarUrl(avatar)"
                                alt="Аватар профиля"
                                class="avatar__blur"
                                @error="hasAvatarError = true"
                            />
                        </template>
                        <template v-else>
                            <span class="profile-avatar-initials f faic fjcc">{{ initials }}</span>
                        </template>
                    </div>
                </div>
                <h2>{{ fullName }}</h2>
                <div class="profile-identity-divider" />
                <dl class="profile-identity-meta w-100 f fdc g12">
                    <div class="f fdc g4">
                        <dt>Последний вход</dt>
                        <dd :class="{ 'is-online': isOnline }">{{ lastVisitLabel }}</dd>
                    </div>
                    <div v-if="roleLabel" class="f fdc g4">
                        <dt>Основная роль</dt>
                        <dd>{{ roleLabel }}</dd>
                    </div>
                </dl>
            </aside>

            <section class="profile-main f fdc g12">
                <div class="profile-fields-grid g12">
                    <div
                        v-if="showNameFields"
                        class="user__info__item f fdc firstname-tile c__span__1"
                        :class="{ 'selected-field': inlineEditField === 'first_name' }"
                    >
                        <div
                            class="f fjcsb w-100 u__title"
                            :class="{ pointer: canEdit }"
                            @click="startOrSaveInlineEdit('first_name', firstName)"
                        >
                            <strong>Имя</strong>
                            <AppIcon
                                v-if="canEdit"
                                :name="inlineEditField === 'first_name' ? 'check' : 'edit'"
                                class="edit-action-icon"
                                color="var(--blue__white)"
                            />
                        </div>
                        <div
                            class="u__cont w-100 h-100 f faic"
                            @click="
                                canEdit &&
                                inlineEditField !== 'first_name' &&
                                $emit('start-inline-edit', 'first_name', firstName)
                            "
                        >
                            <input
                                v-if="inlineEditField === 'first_name'"
                                id="inline-input-first_name"
                                :value="inlineEditValue"
                                name="inline_first_name"
                                type="text"
                                autocomplete="given-name"
                                placeholder="Введите имя"
                                aria-label="Имя"
                                class="inline-edit-input"
                                @input="$emit('update:inlineEditValue', $event.target.value)"
                                @keydown.enter="saveInlineEdit('first_name')"
                                @keydown.esc="$emit('cancel-inline-edit')"
                                @blur="saveInlineEdit('first_name')"
                            />
                            <span v-else class="pointer">{{ firstName }}</span>
                        </div>
                    </div>

                    <div
                        v-if="showNameFields"
                        class="user__info__item f fdc lastname-tile c__span__1"
                        :class="{ 'selected-field': inlineEditField === 'last_name' }"
                    >
                        <div
                            class="f fjcsb w-100 u__title"
                            :class="{ pointer: canEdit }"
                            @click="startOrSaveInlineEdit('last_name', lastName)"
                        >
                            <strong>Фамилия</strong>
                            <AppIcon
                                v-if="canEdit"
                                :name="inlineEditField === 'last_name' ? 'check' : 'edit'"
                                class="edit-action-icon"
                                color="var(--blue__white)"
                            />
                        </div>
                        <div
                            class="u__cont w-100 h-100 f faic"
                            @click="
                                canEdit &&
                                inlineEditField !== 'last_name' &&
                                $emit('start-inline-edit', 'last_name', lastName)
                            "
                        >
                            <input
                                v-if="inlineEditField === 'last_name'"
                                id="inline-input-last_name"
                                :value="inlineEditValue"
                                name="inline_last_name"
                                type="text"
                                autocomplete="family-name"
                                placeholder="Введите фамилию"
                                aria-label="Фамилия"
                                class="inline-edit-input"
                                @input="$emit('update:inlineEditValue', $event.target.value)"
                                @keydown.enter="saveInlineEdit('last_name')"
                                @keydown.esc="$emit('cancel-inline-edit')"
                                @blur="saveInlineEdit('last_name')"
                            />
                            <span v-else class="pointer">{{ lastName }}</span>
                        </div>
                    </div>

                    <div
                        class="user__info__item f fdc email-tile c__span__1"
                        :class="{ 'selected-field': selectedField === 'email' }"
                    >
                        <div
                            class="f fjcsb w-100 u__title"
                            :class="{ pointer: canEdit }"
                            @click="editField('email', email)"
                        >
                            <strong>Эл. почта</strong>
                            <AppIcon
                                v-if="canEdit"
                                name="edit"
                                class="edit-action-icon"
                                color="var(--blue__white)"
                            />
                        </div>
                        <span class="u__cont w-100 h-100 f faic">{{ email || 'Не указана' }}</span>
                    </div>

                    <div
                        v-if="showPassword"
                        class="user__info__item f fdc password-tile c__span__1"
                        :class="{ 'selected-field': selectedField === 'password' }"
                    >
                        <div
                            class="f fjcsb w-100 u__title pointer"
                            @click="editField('password', '')"
                        >
                            <strong>Пароль</strong>
                            <AppIcon
                                v-if="canEdit"
                                name="edit"
                                class="edit-action-icon"
                                color="var(--blue__white)"
                            />
                        </div>
                        <span class="u__cont w-100 h-100 f faic">••••••••••••</span>
                    </div>

                    <div
                        v-if="showBirthdate"
                        class="user__info__item f fdc birthdate birthdate-tile c__span__1"
                        :class="{ 'selected-field': selectedField === 'birthdate' }"
                    >
                        <div
                            class="f fjcsb w-100 u__title"
                            :class="{ pointer: canEdit }"
                            @click="editField('birthdate', formattedBirthdate)"
                        >
                            <strong>Дата рождения</strong>
                            <AppIcon
                                v-if="canEdit"
                                name="edit"
                                class="edit-action-icon"
                                color="var(--blue__white)"
                            />
                        </div>
                        <span class="u__cont w-100 h-100 f faic">{{
                            formattedBirthdate || 'Выберите дату'
                        }}</span>
                    </div>

                    <div
                        v-if="showSessions"
                        class="user__info__item profile-sessions-tile f fdc sessions-tile c__span__1"
                    >
                        <div class="f fjcsb w-100 u__title pointer" @click="$emit('open-sessions')">
                            <strong>Активные сессии</strong>
                            <AppIcon
                                name="edit"
                                class="edit-action-icon"
                                color="var(--blue__white)"
                            />
                        </div>
                        <AppButton
                            class="u__cont profile-session-summary w-100 h-100 f faic fjcsb pointer"
                            @click="$emit('open-sessions')"
                        >
                            <strong>{{ activeSessionsCount }}</strong>
                            <span>Управлять</span>
                        </AppButton>
                    </div>
                </div>

                <section
                    v-if="showGroups"
                    class="profile-groups-panel f-sh f fdc g12 groups groups-tile"
                    :class="{ 'selected-field': selectedField === 'groups' }"
                >
                    <header class="profile-groups-header f fjcsb faic g12">
                        <div class="f fdc g4">
                            <strong>Группы</strong>
                            <span>Нажмите на группу, чтобы открыть список учеников</span>
                        </div>
                        <AppButton
                            v-if="canEditGroups"
                            class="profile-groups-edit f faic fjcc pointer"
                            title="Изменить группы"
                            @click="editField('groups', userGroups)"
                        >
                            <AppIcon name="edit" color="var(--blue__white)" />
                        </AppButton>
                    </header>

                    <div v-if="userGroups.length" class="profile-groups-grid">
                        <AppButton
                            v-for="group in visibleGroups"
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
                                color="var(--blue__white)"
                            />
                        </AppButton>
                        <AppButton
                            class="profile-group-card profile-group-card--all f faic fjcc pointer"
                            @click="$emit('open-group', null)"
                        >
                            {{
                                userGroups.length > visibleGroups.length
                                    ? `+ Ещё ${userGroups.length - visibleGroups.length}`
                                    : 'Открыть все группы'
                            }}
                        </AppButton>
                    </div>
                    <AppEmptyState v-else title="Групп пока нет" class="profile-groups-empty" />
                </section>
            </section>

            <aside
                v-if="showLogout"
                :class="[
                    'profile-logout-panel f fdc g12 fjcsb log__out log__out__area',
                    logoutClass
                ]"
            >
                <AppButton
                    variant="danger"
                    block
                    icon="logout"
                    icon-position="right"
                    class="profile-logout-button"
                    aria-label="Выйти из аккаунта"
                    title="Выйти из аккаунта"
                    @click="$emit('logout')"
                >
                    Выйти из аккаунта
                </AppButton>
            </aside>
        </div>
    </div>
</template>
<style scoped>
.lk {
    height: 100%;
    min-height: 0;
    overflow: hidden;
    color: var(--blue__white);
}

.profile-dashboard.user__info {
    display: grid;
    grid-template-columns: minmax(250px, 0.72fr) minmax(0, 2.4fr);
    grid-template-rows: auto 1fr;
    grid-template-areas:
        'img profile-main'
        'log__out profile-main';
    align-items: start;
    gap: var(--gap-12);
    min-height: 0;
    flex: 1;
    overflow: auto;
    border-radius: var(--border-radius-20);
}

.profile-dashboard.user__info.profile-dashboard--without-logout {
    grid-template-areas: 'img profile-main';
}

.profile-dashboard.open__left.user__info {
    display: flex;
    flex-direction: column;
    gap: var(--gap-12);
}

.profile-main {
    grid-area: profile-main;
    min-width: 0;
    min-height: 0;
}

.profile-fields-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    grid-auto-rows: auto;
    width: 100%;
    gap: var(--gap-12);
}

.profile-dashboard.open__left .profile-fields-grid {
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
}

.profile-identity-panel {
    grid-area: img;
    min-width: 0;
    padding: var(--padding-24);
    border-radius: var(--border-radius-20);
    background: var(--main-color);
    color: var(--text-on-accent);
}

.profile-identity-panel .avatar__hover,
.profile-identity-panel .avatar__hover__user {
    width: clamp(180px, 16vw, 230px);
    height: clamp(180px, 16vw, 230px);
    flex: 0 0 auto;
    margin: var(--padding-12) 0 var(--padding-24);
    overflow: visible;
    border-radius: var(--border-radius-20);
    background: var(--white-mutted-1);
}

.profile-avatar-media {
    width: 100%;
    height: 100%;
    overflow: hidden;
    border-radius: inherit;
}

.profile-identity-panel .avatar,
.profile-identity-panel .avatar__blur {
    width: 100%;
    height: 100%;
    border-radius: inherit;
    object-fit: cover;
    pointer-events: none;
    user-select: none;
}

.profile-identity-panel .avatar {
    z-index: 1;
}

.profile-identity-panel .avatar__blur,
.profile-identity-panel .avatar__hover::after {
    display: none;
}

.profile-avatar-initials {
    width: 100%;
    height: 100%;
    background: var(--surface-raised);
    color: var(--interactive-color);
    font-size: clamp(var(--font-size-24), 2.3vw, var(--avatar-size-md));
    font-weight: 700;
}

.profile-identity-panel .avatar__change {
    position: absolute;
    top: -2px;
    right: -2px;
    width: var(--control-height-medium);
    height: var(--control-height-medium);
    border-radius: var(--border-radius-100);
    background: var(--main-color);
    opacity: 1;
    transform: none;
    box-shadow: 0 0 0 2px var(--white);
    transition:
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    z-index: 3;
}

.profile-identity-panel h2 {
    max-width: 100%;
    color: var(--text-on-accent);
    font-size: var(--font-size-18);
    font-weight: 700;
    text-align: center;
    overflow-wrap: anywhere;
}

.profile-identity-divider {
    width: 100%;
    height: 1px;
    margin: calc(var(--padding-24) + var(--padding-4)) 0;
    background: var(--white-mutted-2);
}

.profile-identity-meta {
    margin-top: auto;
}

.profile-identity-meta dt {
    color: color-mix(in srgb, var(--text-on-accent) 68%, var(--transparent));
    font-size: var(--font-size-12);
}

.profile-identity-meta dd {
    margin: 0;
    color: var(--text-on-accent);
    font-size: var(--font-size-16);
    font-weight: 600;
}

.profile-identity-meta dd.is-online {
    color: var(--status-on-accent);
}

.profile-dashboard .user__info__item {
    width: 100%;
    min-width: 0;
    min-height: 112px;
    height: auto;
    overflow: hidden;
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
    transition:
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard);
}

.profile-dashboard .user__info__item.selected-field {
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.profile-dashboard .user__info__item .u__title {
    min-height: var(--control-height-medium);
    padding: var(--padding-12) var(--padding-12) var(--padding-6);
    box-shadow: none;
}

.profile-dashboard .user__info__item .u__title strong {
    color: var(--blue__white);
    font-size: var(--font-size-18);
    font-weight: 700;
}

.profile-dashboard .user__info__item .u__cont {
    min-width: 0;
    padding: var(--padding-6) var(--padding-12) var(--padding-12);
    color: var(--blue__white);
    font-size: var(--font-size-14);
    font-weight: 600;
    text-align: left;
    overflow-wrap: anywhere;
    justify-content: flex-start;
    align-items: center;
}

.user__info__item .edit-action-icon {
    opacity: 0;
    transition: opacity var(--app-transition-speed) var(--motion-ease-standard);
}

.user__info__item:hover .edit-action-icon {
    opacity: 1;
}

.inline-edit-input {
    width: 100%;
    height: var(--control-height-small);
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-10);
    background: var(--surface-primary);
    color: var(--blue__white);
    font-family: inherit;
    font-size: var(--font-size-14);
    text-align: left;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-3);
}

.profile-session-summary {
    background: var(--transparent);
}

.profile-session-summary strong {
    color: var(--blue__white);
    font-size: var(--font-size-28);
    font-weight: 700;
}

.profile-session-summary span {
    display: inline-flex;
    align-items: center;
    min-height: var(--control-height-small);
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--main-color-mutted-2) inset;
}

.profile-groups-panel {
    min-height: 0;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-groups-header strong {
    color: var(--blue__white);
    font-size: var(--font-size-18);
    font-weight: 700;
}

.profile-groups-header span {
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-11);
}

.profile-groups-edit {
    width: var(--control-height-small);
    height: var(--control-height-small);
    flex: 0 0 var(--control-height-small);
    border-radius: var(--border-radius-100);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--main-color-mutted-2) inset;
}

.profile-groups-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--gap-12);
}

.profile-group-card {
    width: 100%;
    min-width: 0;
    min-height: 72px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--surface-primary);
    color: var(--blue__white);
    text-align: left;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-group-card--all {
    background: var(--main-color);
    color: var(--white);
    text-align: center;
}

.profile-group-initials {
    width: var(--control-height-small);
    height: var(--control-height-small);
    flex: 0 0 var(--control-height-small);
    border-radius: var(--border-radius-100);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: var(--font-size-11);
    font-weight: 700;
}

.profile-group-card-main {
    flex: 1;
}

.profile-group-card-main strong {
    color: var(--blue__white);
    font-size: var(--font-size-13);
    font-weight: 700;
}

.profile-group-card-main small {
    display: block;
    max-width: 100%;
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-10);
}

.profile-groups-empty {
    min-height: 72px;
    color: var(--blue__white-mutted-7);
}

.profile-logout-panel {
    grid-area: log__out;
    align-self: start;
    min-width: 0;
}

@media (hover: hover) and (pointer: fine) {
    .profile-dashboard .edit-action-icon,
    .profile-dashboard .profile-groups-edit,
    .profile-identity-panel .avatar__change {
        opacity: 0;
        pointer-events: none;
        transform: scale(0.9);
        transition:
            opacity var(--app-transition-speed) var(--motion-ease-standard),
            transform var(--app-transition-speed) var(--motion-ease-standard);
    }

    .profile-dashboard .user__info__item:hover .edit-action-icon,
    .profile-dashboard .user__info__item:focus-within .edit-action-icon,
    .profile-dashboard .user__info__item.selected-field .edit-action-icon,
    .profile-dashboard .profile-groups-panel:hover .profile-groups-edit,
    .profile-dashboard .profile-groups-panel:focus-within .profile-groups-edit,
    .profile-identity-panel .avatar__hover:hover .avatar__change,
    .profile-identity-panel .avatar__hover:focus-within .avatar__change,
    .profile-identity-panel .avatar__change.selected-field {
        opacity: 1;
        pointer-events: auto;
        transform: none;
    }
}

@media (max-width: 1040px) {
    .profile-dashboard.user__info,
    .profile-dashboard.open__left.user__info {
        display: flex;
        flex-direction: column;
        gap: var(--gap-12);
    }
}

@media (max-width: 540px) {
    .profile-fields-grid,
    .profile-groups-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
