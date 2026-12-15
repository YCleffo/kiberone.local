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
const profileCaption = computed(() =>
    props.roleLabel ? `Профиль: ${props.roleLabel}` : 'Личный профиль'
)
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
                <span class="profile-caption">{{ profileCaption }}</span>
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
                <div class="profile-fields-grid f fwrap g12 h-100">
                    <div
                        v-if="showNameFields"
                        class="user__info__item f fdc firstname-tile"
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
                        class="user__info__item f fdc lastname-tile"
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
                        class="user__info__item f fdc email-tile"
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
                        class="user__info__item f fdc password-tile"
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
                        class="user__info__item f fdc birthdate birthdate-tile"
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
                        class="user__info__item profile-sessions-tile f fdc sessions-tile"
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
                                <small>{{
                                    group.student_count ??
                                    group.students_count ??
                                    'Открыть учеников'
                                }}</small>
                            </span>
                            <AppIcon
                                name="arrow-down"
                                class="profile-group-arrow profile-logout-button"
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
                <div class="f fdc g6">
                    <h3>Выход</h3>
                    <p>Завершить текущую сессию на этом устройстве.</p>
                </div>
                <div class="f fjcc faic g12">
                    <AppButton
                        variant="secondary"
                        class="profile-logout-button g6 w-100 f faic fjcc"
                        @click="$emit('logout')"
                    >
                        Выйти из аккаунта
                    </AppButton>
                    <AppIcon
                        name="logout"
                        class="profile-logout-icon"
                        size="28"
                        color="var(--white)"
                    />
                </div>
            </aside>
        </div>
    </div>
</template>
<style>
.lk.open .user__info .c__span__2__1440 {
    grid-column: span 2;
}

.lk.open .user__info.student {
    grid-template-columns: 1fr 1fr;
    grid-template-rows: 188px 188px 124px;
    grid-template-areas: 'img .' 'img .' 'sessions log__out';
}

.lk.open .user__info {
    grid-template-columns: 1fr 1fr 1fr;
    grid-template-rows: 144px 144px 144px 144px;
    grid-template-areas:
        'img firstname lastname'
        'img email password'
        'birthdate sessions log__out'
        'groups groups groups';
}

.groups__lk__height {
    height: 100%;
    min-height: 0;
}

.user__info__change__container .select-dropdown .select-option:hover {
    box-shadow: 0 0 0 2px var(--blue__white) inset;
}

.user__info__change__container .select-dropdown {
    position: static;
    background: var(--surface-raised);
    box-shadow:
        0 0 0 2px var(--white) inset,
        0 0 10px 0 var(--black-mutted-2) !important;
}

.user__info__change__container .select-header {
    background: var(--surface-raised);
    box-shadow:
        0 0 0 2px var(--white) inset,
        0 0 10px 0 var(--black-mutted-2) !important;
}

.user__info.student {
    height: 100%;
    grid-template-columns: 1fr 1fr 1fr;
    grid-template-rows: 188px 188px;
    grid-template-areas: 'img . .' 'img sessions log__out';
}

.user__info {
    gap: var(--gap-24);
    display: grid;
    grid-template-columns: 1fr 1fr 1fr 1fr;
    grid-template-rows: 144px 144px 144px;
    grid-template-areas: 'img . . .' 'img . birthdate role' 'groups groups sessions log__out';
    overflow: auto;
    border-radius: var(--border-radius-30);
}

.user__info__item .u__title {
    padding: var(--padding-12) var(--padding-24);
    box-shadow: 0 1px 0 0 var(--white);
    transition: box-shadow var(--app-transition-speed);
}

.user__info__item .u__cont {
    padding: var(--padding-12) var(--padding-24);
    text-align: center;
}

.edit-pen {
    transition: transform var(--app-transition-speed) var(--motion-ease-swift);
    transform-origin: 4px 19px;
}

.u__title:hover .edit-pen,
.avatar__change:hover .edit-pen {
    transform: rotate(-15deg) translate(0px, -3px);
}

.user__info__item .edit-action-icon {
    opacity: 0;
    transition: opacity var(--app-transition-speed);
}

.user__info__item:hover .edit-action-icon {
    opacity: 1;
}

.user__info__item {
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
    width: 100%;
    overflow: hidden;
    background-color: var(--interactive-color);
    border-radius: var(--border-radius-30);
    color: var(--white);
    flex-shrink: 0;
}

.avatar__change {
    position: absolute;
    background-color: var(--interactive-color);
    border-radius: var(--border-radius-100);
    transform: translate(-20px, 20px);
    width: 44px;
    height: 44px;
    top: 0;
    right: 0;
    opacity: 0;
    transition: all var(--app-transition-speed);
    z-index: 2;
}

.birthdate {
    grid-area: birthdate;
}

.role {
    grid-area: role;
}

.groups {
    grid-area: groups;
}

.sessions-tile {
    grid-area: sessions;
}

.log__out__area {
    grid-area: log__out;
}

.avatar__container {
    grid-area: img;
}

.avatar__hover.no__avatar .avatar {
    width: 150px;
    height: 150px;
}

.avatar__hover.no__avatar::after {
    background-color: var(--interactive-color);
    opacity: 1;
}

.avatar__hover__user {
    height: 400px !important;
}

.avatar__hover {
    overflow: hidden;
    height: 350px;
    width: 350px;
    border-radius: 12px !important;
}

.avatar__hover:hover .avatar__change {
    opacity: 1;
    transform: translate(-10px, 10px);
}

.avatar__hover::after {
    position: absolute;
    width: 100%;
    height: 100%;
    background-color: var(--text-primary);
    opacity: 0.4;
    content: '';
    top: 0;
    left: 0;
    display: block;
}

.avatar__blur {
    position: absolute;
    width: 100%;
    height: 100%;
    filter: blur(2px);
    border-radius: var(--border-radius-30);
    transition: all var(--app-transition-speed);
    overflow: hidden;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    pointer-events: none;
}

.avatar__circle {
    width: 33px;
    height: 33px;
    border-radius: var(--border-radius-100);
    overflow: hidden;
}

.avatar {
    z-index: 1;
    width: 350px;
    height: 350px;
    border-radius: 12px !important;
    transition: all var(--app-transition-speed);
    overflow: hidden;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    pointer-events: none;
}

.avatar-preview {
    width: 300px;
    height: 300px;
    border-radius: var(--border-radius-30);
    overflow: hidden;
}

.user__change__title {
    color: var(--white);
}

.lk {
    height: 100%;
    min-height: 0;
    overflow: hidden;
    color: var(--blue__white);
}

.profile-dashboard.user__info,
.profile-dashboard.user__info.student,
.lk.open .profile-dashboard.user__info {
    display: grid !important;
    grid-template-columns: minmax(230px, 0.82fr) minmax(0, 2.35fr) minmax(190px, 0.72fr) !important;
    grid-template-rows: minmax(0, 1fr) !important;
    grid-template-areas: 'img profile-main profile-main' 'img log__out log__out' !important;
    gap: var(--gap-12);
    min-height: 0;

    flex: 1;
    overflow: auto;
    border-radius: var(--border-radius-20);
}

.profile-dashboard.user__info.profile-dashboard--without-logout {
    grid-template-columns: minmax(260px, 0.86fr) minmax(0, 3fr) !important;
    grid-template-areas: 'img profile-main' !important;
}

.profile-identity-panel {
    grid-area: img;
    min-width: 0;
    padding: var(--padding-24);
    border-radius: var(--border-radius-20);
    background: var(--main-color);
    color: var(--white);
}

.profile-identity-panel .avatar__hover,
.profile-identity-panel .avatar__hover__user {
    width: clamp(180px, 16vw, 230px);
    height: clamp(180px, 16vw, 230px) !important;
    flex: 0 0 auto;
    margin: 10px 0 22px;
    overflow: visible;
    border-radius: var(--border-radius-20) !important;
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
    font-size: clamp(24px, 2.3vw, 38px);
    font-weight: 700;
}

.profile-identity-panel .avatar__change {
    top: -2px;
    right: -2px;
    width: 44px;
    height: 44px;
    transform: none;
    opacity: 1;
    border-radius: var(--border-radius-100);
    background: var(--main-color);
    box-shadow: 0 0 0 2px var(--white);
    z-index: 3;
}

.profile-identity-panel h2 {
    max-width: 100%;
    color: var(--white);
    font-size: 19px;
    font-weight: 700;
    text-align: center;
    overflow-wrap: anywhere;
}

.profile-caption {
    margin-top: 5px;
    color: var(--text-secondary);
    font-size: 12px;
    text-align: center;
}

.profile-identity-divider {
    width: 100%;
    height: 1px;
    margin: 28px 0;
    background: var(--white-mutted-2);
}

.profile-identity-meta {
    margin-top: auto;
}

.profile-identity-meta dt {
    color: var(--text-secondary);
    font-size: 12px;
}

.profile-identity-meta dd {
    margin: 0;
    color: var(--white);
    font-size: 16px;
    font-weight: 600;
}

.profile-identity-meta dd.is-online {
    color: var(--status-success);
}

.profile-main {
    grid-area: profile-main;
    min-width: 0;
    min-height: 0;
}

.profile-fields-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    grid-auto-rows: minmax(116px, auto);
    gap: var(--gap-12);
}

.firstname-tile,
.lastname-tile,
.password-tile,
.birthdate-tile {
    grid-column: span 1;
}

.email-tile,
.sessions-tile {
    grid-column: span 2;
}

.profile-dashboard .user__info__item {
    min-width: 0;
    overflow: hidden;
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    transition:
        border-color var(--app-transition-speed),
        background-color var(--app-transition-speed);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-dashboard .user__info__item.selected-field {
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.profile-dashboard .user__info__item .u__title {
    min-height: 44px;
    padding: var(--padding-12) var(--padding-12) var(--padding-6);
    box-shadow: none;
}

.profile-dashboard .user__info__item .u__title strong {
    color: var(--blue__white);
    font-size: 18px;
    font-weight: 700;
}

.profile-dashboard .user__info__item .u__cont {
    min-width: 0;
    padding: var(--padding-6) var(--padding-12) var(--padding-12);
    color: var(--blue__white);
    font-size: 14px;
    font-weight: 600;
    text-align: left;
    overflow-wrap: anywhere;
}

.inline-edit-input {
    width: 100%;
    height: 38px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-10);
    background: var(--surface-primary);
    color: var(--blue__white);
    font-family: inherit;
    font-size: 14px;
    text-align: left;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-3);
}

.profile-session-summary {
    background: var(--transparent);
}

.profile-session-summary strong {
    color: var(--blue__white);
    font-size: 30px;
    font-weight: 700;
}

.profile-session-summary span {
    min-height: 38px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: 0 0 0 1px var(--main-color-mutted-2) inset;
    display: inline-flex;
    align-items: center;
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
    font-size: 18px;
    font-weight: 700;
}

.profile-groups-header span,
.profile-group-summary span,
.active-sessions-heading span {
    color: var(--blue__white-mutted-7);
    font-size: 11px;
}

.profile-groups-edit {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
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
    padding: var(--padding-12) var(--padding-12);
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

.profile-group-initials,
.profile-group-avatar {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border-radius: var(--border-radius-100);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: 11px;
    font-weight: 700;
}

.profile-group-card-main {
    flex: 1;
}

.profile-group-card-main strong {
    color: var(--blue__white);
    font-size: 13px;
    font-weight: 700;
}

.profile-group-card-main small {
    color: var(--blue__white-mutted-7);
    font-size: 10px;
}

.profile-group-arrow {
    flex: 0 0 auto;
    transform: rotate(-90deg);
}

.profile-groups-empty {
    min-height: 72px;
    color: var(--blue__white-mutted-7);
}

.profile-logout-panel {
    grid-area: log__out;
    min-width: 0;
    padding: var(--padding-24);
    border-radius: var(--border-radius-20);
    background: var(--red);
    color: var(--white);
}

.profile-logout-panel h3 {
    color: var(--white);
    font-size: 20px;
    font-weight: 700;
}

.profile-logout-panel p {
    color: var(--text-secondary);
    font-size: 12px;
    line-height: 1.5;
}

.profile-logout-icon {
    width: 48px;
    height: 48px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-100);
    background: var(--white-mutted-1);
}

.profile-logout-button {
    min-height: 46px;
    border-radius: var(--border-radius-20);
    background: var(--white-mutted-2);
    color: var(--white);
    font-size: 12px;
}

.modal-content.profile-modal {
    width: min(920px, 100%);
    max-width: 920px;
    max-height: min(820px, 100%);
}

.profile-group-members {
    width: 100%;
    min-height: 0;
    color: var(--blue__white);
}

.profile-group-switcher {
    max-width: 100%;
    overflow-x: auto;
    padding-bottom: var(--padding-6);
}

.profile-group-switch-btn {
    min-height: 38px;
    flex: 0 0 auto;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
}

.profile-group-switch-btn.active {
    background: var(--main-color);
    color: var(--white);
}

.profile-group-summary strong {
    color: var(--blue__white);
    font-size: 18px;
    font-weight: 700;
}

.profile-group-search {
    width: 100%;
    min-height: 46px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-group-search input {
    min-width: 0;
    flex: 1;
    background: var(--transparent);
    color: var(--blue__white);
}

.profile-group-count {
    min-width: 34px;
    min-height: 30px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color);
    color: var(--white);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
}

.profile-group-list {
    max-height: min(520px, 58dvh);
    overflow: auto;
}

.profile-group-student {
    min-width: 0;
    min-height: 68px;
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-group-student-main {
    flex: 1;
}

.profile-group-student-main strong {
    color: var(--blue__white);
    font-size: 13px;
    font-weight: 700;
}

.profile-group-student-main small {
    color: var(--blue__white-mutted-7);
}

.profile-group-profile-btn {
    min-height: 38px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    font-size: 11px;
}

.profile-group-empty {
    min-height: 120px;
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white-mutted-7);
}

@media (hover: hover) and (pointer: fine) {
    .profile-dashboard .edit-action-icon,
    .profile-dashboard .profile-groups-edit,
    .profile-identity-panel .avatar__change {
        opacity: 0;
        pointer-events: none;
        transform: scale(0.9);
        transition:
            opacity var(--app-transition-speed),
            transform var(--app-transition-speed);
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

@media (max-width: 1280px) {
    .profile-dashboard.user__info,
    .profile-dashboard.user__info.student,
    .lk.open .profile-dashboard.user__info {
        grid-template-columns: minmax(220px, 0.75fr) minmax(0, 2fr) !important;
        grid-template-rows: auto auto !important;
        grid-template-areas:
            'img profile-main'
            'log__out profile-main' !important;
    }

    .profile-dashboard.user__info.profile-dashboard--without-logout {
        grid-template-columns: minmax(230px, 0.8fr) minmax(0, 2.3fr) !important;
        grid-template-rows: minmax(0, 1fr) !important;
        grid-template-areas: 'img profile-main' !important;
    }

    .profile-logout-panel {
        min-height: 180px;
    }
}

@media (max-width: 900px) {
    .profile-dashboard.user__info,
    .profile-dashboard.user__info.student,
    .lk.open .profile-dashboard.user__info {
        grid-template-columns: minmax(0, 1fr) !important;
        grid-template-rows: auto !important;
        grid-template-areas:
            'img'
            'profile-main'
            'log__out' !important;
        overflow-y: auto;
    }

    .profile-dashboard.user__info.profile-dashboard--without-logout {
        grid-template-columns: minmax(0, 1fr) !important;
        grid-template-rows: auto !important;
        grid-template-areas:
            'img'
            'profile-main' !important;
    }

    .profile-fields-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .lk .page__title {
        align-items: flex-start;
        flex-direction: column-reverse;
    }

    .profile-fields-grid,
    .profile-groups-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .firstname-tile,
    .lastname-tile,
    .email-tile,
    .password-tile,
    .birthdate-tile,
    .sessions-tile {
        grid-column: span 1;
    }

    .profile-group-student {
        align-items: stretch;
        flex-direction: column;
    }

    .profile-group-profile-btn {
        width: 100%;
    }

    .modal-content.profile-modal {
        width: 100%;
        max-height: 100%;
    }
}

@media all and (max-width: 1580px) {
    .user__info {
        grid-template-columns: 1fr 1fr 1fr;
        grid-template-rows: 144px 144px 144px 144px;
        grid-template-areas: 'img . .' 'img . .' 'birthdate role sessions' 'groups groups log__out';
        gap: var(--gap-12);
    }

    .lk.open .user__info.student {
        grid-template-columns: 1fr 1fr;
        grid-template-rows: 194px 194px 124px;
        grid-template-areas: 'img .' 'img .' 'sessions log__out';
    }

    .user__info.student {
        height: 100%;
        grid-template-columns: 1fr 1fr 1fr;
        grid-template-rows: 194px 194px;
        grid-template-areas: 'img . .' 'img sessions log__out';
    }

    .lk.open .user__info .c__span__3 {
        grid-column: auto;
    }

    .lk.open .user__info {
        grid-template-columns: 1fr 1fr;
        grid-template-rows: 144px 144px 144px 144px 144px 100px;
        grid-template-areas:
            'img firstname'
            'img lastname'
            'email password'
            'birthdate sessions'
            'groups groups'
            'log__out log__out';
    }

    .c__span__2__1440 {
        grid-column: span 2;
    }

    .lk.open .user__info .c__span__2__1440 {
        grid-column: auto;
    }
}

@media (max-width: 1040px) {
    .lk.open .user__info.student {
        grid-template-columns: 1fr;
        grid-template-rows: 194px 194px 124px;
    }

    .user__info.student {
        grid-template-columns: 1fr 1fr;
        grid-template-rows: 194px 194px 124px;
        grid-template-areas: 'img .' 'img .' 'sessions log__out';
    }

    .user__info {
        grid-template-columns: 1fr 1fr;
        grid-template-rows: 144px 144px 144px 144px 144px 100px;
        grid-template-areas: 'img . ' 'img . ' '. .' 'birthdate role' 'groups sessions' 'log__out log__out';
        gap: var(--gap-12);
    }

    .user__info .c__span__3 {
        grid-column: auto;
    }

    .lk.open .user__info {
        display: flex;
        flex-direction: column;
    }
}

@media (max-width: 768px) {
    .user__info {
        display: flex;
        flex-direction: column;
        gap: var(--gap-6);
    }

    .avatar__change {
        opacity: 1;
    }

    .user__info__right__container {
        gap: var(--gap-6) !important;
    }

    .user__info__right {
        padding: var(--padding-6) !important;
    }
}
</style>
