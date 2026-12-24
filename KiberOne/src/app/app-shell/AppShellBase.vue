<script setup>
import { computed } from 'vue'
import { useAppShell } from './useAppShell.js'
import { useUiPreferencesStore } from '@/app/stores/interface/uiPreferencesStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import AppNavigation from '@/app/app-shell/AppNavigation.vue'
import AppGameMenuLinks from './AppGameMenuLinks.vue'

// В dev-сборке игры доступны всем ролям для тестирования.
const isDevBuild = import.meta.env.DEV
import { studentMenuLinks } from './studentNavigation.js'

import NotificationsDropdown from '@/features/notifications/components/NotificationsDropdown.vue'

import AppSearchSpotlight from '@/features/search/components/AppSearchSpotlight.vue'
import AppRightMenu from './AppRightMenu.vue'

const props = defineProps({
    role: {
        type: String,
        default: 'tutor'
    }
})

const {
    parentStore, groupAllStudentCounts, isParent, isTutor, isFullscreen, isMenuOpenRight,
    isMenuOpenLeft, isMobileHeadMenuOpen, areBothMenusOpen, isOnLoginPage, hasSettings,
    isOnLkPage, avatars, userName, isStaffAdmin, backendURL, absentCount, usesShellHeader,
    getAvatarUrl, hasUserAvatarError, failedChildAvatars, handleChildAvatarError, handleLogout,
    selectChild, openLeftMenu, openRightMenu, closeRightMenu, toggleMobileHeadMenu,
    closeMenusBeforeNavigation,
    isAuthenticated, isGuestLayout, isOpenTwo, isOpen, toggleDropdownTwo, toggleDropdown,
    isSearchOpen, toggleSearch, notificationsStore, isNotificationsOpen, notificationsContainer,
    toggleNotifications, markAllAsRead, handleNotificationClick, openNotificationsHistory
} = useAppShell({
    props
})

const preferences = useUiPreferencesStore()
const { width } = useWindowSize()
const usesCompactRightMenu = computed(() =>
    preferences.isCompactRightMenuEnabled &&
    width.value > 768 &&
    !isFullscreen.value &&
    !isMobileHeadMenuOpen.value &&
    isAuthenticated.value &&
    !isOnLoginPage.value
)
const isCompactRightMenuVisible = computed(() => usesCompactRightMenu.value && !isMenuOpenRight.value)
const rightMenuAction = computed(() => {
    if (usesCompactRightMenu.value) {
        return isMenuOpenRight.value ? 'Свернуть меню' : 'Развернуть меню'
    }
    return isMenuOpenRight.value ? 'Закрыть меню' : 'Открыть меню'
})

</script>

<template>
    <Transition name="k-fade">
        <div
            class="nav__mobile__head menu__open u__s scrollbar"
            v-if="isAuthenticated && !isOnLoginPage && isMobileHeadMenuOpen"
            :class="{ d__none__important: isFullscreen }"
        >
            <div class="nav__mobile__head__links f fdc fjce g6 relative scrollbar">
                <div :class="['dropdown', isOpen ? 'dropdown__open' : 'dropdown__close']">
                    <div v-if="isOpen" class="dropdown__menu scrollbar">
                        <div class="dropdown__menu__cont f fdc g6">
                            <template v-if="isTutor">
                                <RouterLink
                                    to="/home"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Календарь</span>
                                    <AppIcon name="calendar" />
                                </RouterLink>
                                <RouterLink
                                    to="/attendance"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Посещаемость</span>
                                    <AppIcon name="attendance" />
                                </RouterLink>
                                <RouterLink
                                    to="/restorative"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Восстановительные — {{ absentCount }}</span>
                                    <AppIcon name="restorative" />
                                </RouterLink>
                                <RouterLink
                                    to="/students"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Ученики — {{ groupAllStudentCounts }}</span>
                                    <AppIcon name="students" />
                                </RouterLink>
                                <RouterLink
                                    to="/group"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Группы</span>
                                    <AppIcon name="group" />
                                </RouterLink>
                                <RouterLink
                                    to="/module"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Модули</span>
                                    <AppIcon name="module" />
                                </RouterLink>

                                <RouterLink
                                    to="/homework-tutor"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>ДЗ</span>
                                    <AppIcon name="homework" />
                                </RouterLink>

                                <RouterLink
                                    to="/chat"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Чат</span>
                                    <AppIcon name="chat" />
                                </RouterLink>
                                <RouterLink
                                    v-if="isStaffAdmin"
                                    to="/administration/reports"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Отчёты</span>
                                    <AppIcon name="module" />
                                </RouterLink>
                                <RouterLink
                                    v-if="isStaffAdmin"
                                    to="/administration/bulk"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Массовые операции</span>
                                    <AppIcon name="students" />
                                </RouterLink>
                                <RouterLink
                                    v-if="isStaffAdmin"
                                    to="/administration/parents"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Родители</span>
                                    <AppIcon name="group" />
                                </RouterLink>
                                <RouterLink
                                    to="/notifications"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Уведомления</span>
                                    <AppIcon name="notification" />
                                </RouterLink>
                                <RouterLink
                                    to="/settings"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Настройки</span>
                                    <AppIcon name="settings" />
                                </RouterLink>
                            </template>

                            <template v-else-if="isParent">
                                <RouterLink
                                    to="/parent-home"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Кабинет</span>
                                    <AppIcon name="calendar" />
                                </RouterLink>
                                <RouterLink
                                    to="/progress"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Успеваемость</span>
                                    <AppIcon name="module" />
                                </RouterLink>
                                <RouterLink
                                    to="/homework-parent"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>ДЗ</span>
                                    <AppIcon name="homework" />
                                </RouterLink>
                                <RouterLink
                                    to="/notifications"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Уведомления</span>
                                    <AppIcon name="notification" />
                                </RouterLink>
                                <RouterLink
                                    to="/settings"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Настройки</span>
                                    <AppIcon name="settings" />
                                </RouterLink>
                            </template>
                            <template v-else>
                                <RouterLink
                                    v-for="item in studentMenuLinks"
                                    :key="item.to"
                                    :to="item.to"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>
                                        {{ item.text }}
                                        <template v-if="item.to === '/notifications' && notificationsStore.unreadCount">
                                            — {{ notificationsStore.unreadCount }}
                                        </template>
                                    </span>
                                    <AppIcon :name="item.icon" />
                                </RouterLink>
                            </template>
                            <AppGameMenuLinks v-if="isTutor || isDevBuild" mobile @navigate="closeMenusBeforeNavigation" />
                        </div>
                    </div>
                    <AppButton
                        size="lg"
                        @click="toggleDropdown"
                        class="dropdown__button f w-100 faic fjcsb"
                    >
                        <span>Меню</span>
                        <AppIcon name="arrow-down" />
                    </AppButton>
                </div>

                <div :class="['dropdown', isOpenTwo ? 'dropdown__open' : 'dropdown__close']">
                    <div v-if="isOpenTwo" class="dropdown__menu scrollbar">
                        <div class="dropdown__menu__cont f fdc g6">
                            <template v-if="isTutor">
                                <a
                                    v-if="isStaffAdmin"
                                    :href="backendURL"
                                    @click="closeMenusBeforeNavigation"
                                    class="nav__link f faic fjcc pointer"
                                >
                                    <span>Админ панель</span>
                                    <AppIcon name="admin-panel" />
                                </a>
                                <RouterLink
                                    to="/lk"
                                    class="nav__link f faic fjcc pointer"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Личный кабинет</span>
                                    <AppIcon name="lk" />
                                </RouterLink>
                            </template>
                            <template v-else>
                                <RouterLink
                                    :to="isParent ? '/parent-home' : '/lk-student'"
                                    class="nav__link f faic fjcc pointer"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Личный кабинет</span>
                                    <AppIcon name="lk" />
                                </RouterLink>
                            </template>
                            <AppButton @click="handleLogout" class="nav__link f faic fjcc pointer">
                                <span>Выход</span>
                                <AppIcon name="logout" />
                            </AppButton>
                        </div>
                    </div>
                    <AppButton
                        size="lg"
                        @click="toggleDropdownTwo"
                        class="dropdown__button f w-100 faic fjcsb"
                    >
                        <div class="f g6 faic">
                            <template v-if="avatars && !hasUserAvatarError">
                                <img
                                    :src="getAvatarUrl(avatars)"
                                    alt="Аватар профиля"
                                    class="avatar__circle pointer"
                                    @error="hasUserAvatarError = true"
                                />
                            </template>
                            <template v-else>
                                <AppIcon
                                    name="lk"
                                    class="avatar__circle pointer"
                                    size="100%"
                                    color="var(--interactive-color)"
                                    stroke-width="1.5"
                                />
                            </template>
                            <span class="nav-user-name f fdc">
                                <span>{{ userName }}</span>
                            </span>
                        </div>
                        <AppIcon name="arrow-down" />
                    </AppButton>
                </div>
            </div>
        </div>
    </Transition>

    <AppNavigation type="mobile" :role="role" v-if="isAuthenticated && !isOnLoginPage" />

    <button
        v-if="isAuthenticated && !isOnLoginPage"
        type="button"
        class="mobile-menu-toggle u__s"
        :aria-expanded="isMobileHeadMenuOpen"
        :aria-label="isMobileHeadMenuOpen ? 'Закрыть меню' : 'Открыть меню'"
        :title="isMobileHeadMenuOpen ? 'Закрыть меню' : 'Открыть меню'"
        @click="toggleMobileHeadMenu"
    >
        <AppIcon v-if="isMobileHeadMenuOpen" name="menu-close" size="24" />
        <svg v-else viewBox="0 0 24 24" width="22" height="22" aria-hidden="true">
            <circle cx="9" cy="9" r="2" fill="currentColor" />
            <circle cx="15" cy="9" r="2" fill="currentColor" />
            <circle cx="9" cy="15" r="2" fill="currentColor" />
            <circle cx="15" cy="15" r="2" fill="currentColor" />
        </svg>
    </button>

    <div
        :class="[
            'f fdc app',
            { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
            { open__left: isMenuOpenLeft && isAuthenticated && !isOnLoginPage },
            { open__both: areBothMenusOpen && isAuthenticated && !isOnLoginPage },
            { login__page: isOnLoginPage },
            { guest__page: isGuestLayout }
        ]"
    >
        <header
            id="header__app"
            v-if="isAuthenticated && !isOnLoginPage"
            :class="[
                { open: isMenuOpenRight },
                { open__left: isMenuOpenLeft },
                { open__both: areBothMenusOpen },
                { d__none__important: isFullscreen }
            ]"
        >
            <nav class="nav f fjcsb u__s">
                <template v-if="isTutor">
                    <div
                        :class="[
                            'nav__left__box nav__left__box--notifications relative f faic g12 fjcsb',
                            { open__left: isMenuOpenLeft },
                            { open__mob__menu: isMobileHeadMenuOpen }
                        ]"
                        class="interactive-text"
                    >
                        <div
                            class="nav-left-brand f faic g12"
                            :class="{ pointer: hasSettings }"
                            @click="hasSettings && openLeftMenu()"
                        >
                            <span class="logo">KiberOne</span>
                            <AppIcon v-if="hasSettings" name="settings" size="24" />
                        </div>

                        <div
                            ref="notificationsContainer"
                            class="notifications-container notifications-container--left relative f faic g12"
                            @click.stop
                        >
                            <AppButton
                                aria-label="Поиск"
                                @click="toggleSearch"
                                class="notifications-bell f faic fjcc relative pointer"
                            >
                                <AppIcon name="search" size="24" />
                            </AppButton>
                            <AppButton
                                aria-label="Уведомления"
                                @click="toggleNotifications"
                                class="notifications-bell f faic fjcc relative pointer"
                                :class="{
                                    'has-unread': notificationsStore.unreadCount > 0
                                }"
                            >
                                <AppIcon name="notification" size="24" />

                                <span
                                    v-if="notificationsStore.unreadCount > 0"
                                    class="notifications-badge f faic fjcc"
                                >
                                    {{ notificationsStore.unreadCount }}
                                </span>
                            </AppButton>
                            <Transition name="k-scale">
                                <NotificationsDropdown
                                    v-if="isNotificationsOpen"
                                    align="left"
                                    :notifications="notificationsStore.notifications"
                                    :unread-count="notificationsStore.unreadCount"
                                    @mark-all="markAllAsRead"
                                    @select="handleNotificationClick"
                                    @view-all="openNotificationsHistory"
                                />
                            </Transition>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div
                        @click="hasSettings && openLeftMenu()"
                        :class="[
                            'nav__left__box relative f faic g12 fjcc',
                            { open__left: isMenuOpenLeft },
                            { pointer: hasSettings }
                        ]"
                    >
                        <span class="logo"> {{ isParent ? 'KiberParent' : 'KiberStudent' }} </span>
                        <AppIcon v-if="hasSettings" name="settings" size="20" />
                    </div>
                </template>

                <AppNavigation type="pc" :role="role" />

                <div class="f faic g12 header-right-section">
                    <div
                        v-if="isParent"
                        ref="notificationsContainer"
                        class="notifications-container relative f faic g12"
                        @click.stop
                    >
                        <AppButton
                            aria-label="Уведомления"
                            @click="toggleNotifications"
                            class="notifications-bell f faic fjcc relative pointer"
                            :class="{
                                'has-unread': notificationsStore.unreadCount > 0
                            }"
                        >
                            <AppIcon name="notification" size="24" />
                            <span
                                v-if="notificationsStore.unreadCount > 0"
                                class="notifications-badge f faic fjcc"
                            >
                                {{ notificationsStore.unreadCount }}
                            </span>
                        </AppButton>
                        <Transition name="k-scale">
                            <NotificationsDropdown
                                v-if="isNotificationsOpen"
                                align="right"
                                :notifications="notificationsStore.notifications"
                                :unread-count="notificationsStore.unreadCount"
                                @mark-all="markAllAsRead"
                                @select="handleNotificationClick"
                                @view-all="openNotificationsHistory"
                            />
                        </Transition>
                    </div>
                    <div
                        @click="openRightMenu"
                        @keydown.enter.prevent="openRightMenu"
                        @keydown.space.prevent="openRightMenu"
                        role="button"
                        tabindex="0"
                        :aria-expanded="isMenuOpenRight"
                        :aria-label="`${userName}: ${rightMenuAction}`"
                        :class="[
                            'nav__right__box relative pointer f faic g12 fjcc',
                            { open: isMenuOpenRight, 'compact-menu': usesCompactRightMenu },
                            isTutor ? { open__mob__menu: isMobileHeadMenuOpen } : {}
                        ]"
                        class="interactive-text"
                    >
                        <template v-if="avatars && !hasUserAvatarError">
                            <img
                                :src="getAvatarUrl(avatars)"
                                alt="Аватар профиля"
                                class="avatar__circle pointer"
                                @error="hasUserAvatarError = true"
                            />
                        </template>
                        <template v-else>
                            <AppIcon
                                name="lk"
                                class="avatar__circle pointer"
                                size="100%"
                                stroke-width="1.5"
                            />
                        </template>
                        <span class="nav-user-name pointer f fdc">
                            <span>{{ userName }}</span>
                        </span>
                        <div class="pointer f f-sh" :title="rightMenuAction">
                            <AppIcon name="arrow-down" />
                        </div>
                    </div>
                </div>
            </nav>
        </header>

        <div
            :class="[
                'app__container__menu f g24 h-100',
                { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                { open__left: isMenuOpenLeft && isAuthenticated && !isOnLoginPage },
                { open__both: areBothMenusOpen && isAuthenticated && !isOnLoginPage },
                {
                    'has-right-menu': width > 768 && !isFullscreen && isAuthenticated && !isOnLoginPage &&
                        (isCompactRightMenuVisible || isMenuOpenRight)
                },
                { guest__page: isGuestLayout }
            ]"
        >
            <div
                :class="['left__menu f fdc fjcsb g24', { open__left: isMenuOpenLeft }]"
                v-if="isAuthenticated && !isOnLoginPage"
            >
                <div id="left-menu-content" class="f fdc g12" />
            </div>

            <RouterView v-slot="{ Component }">
                <template v-if="Component">
                    <Suspense>
                        <template #default>
                            <main
                                v-if="usesShellHeader"
                                @click="isMenuOpenRight && closeRightMenu()"
                                :class="[
                                    'main app-page-shell f fdc g24',
                                    { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    {
                                        open__both:
                                            areBothMenusOpen && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout },
                                    isTutor
                                        ? {
                                              open__mob__menu:
                                                  isMobileHeadMenuOpen &&
                                                  isAuthenticated &&
                                                  !isOnLoginPage
                                          }
                                        : {}
                                ]"
                            >
                                <component :is="Component" class="app-page-content" />
                            </main>
                            <component
                                v-else
                                :is="Component"
                                @click="isMenuOpenRight && closeRightMenu()"
                                :class="[
                                    'main',
                                    { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    {
                                        open__both:
                                            areBothMenusOpen && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout },
                                    isTutor
                                        ? {
                                              open__mob__menu:
                                                  isMobileHeadMenuOpen &&
                                                  isAuthenticated &&
                                                  !isOnLoginPage
                                          }
                                        : {}
                                ]"
                            />
                        </template>
                        <template #fallback>
                            <main
                                :class="[
                                    'main skeleton-main f faic fjcc',
                                    { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    {
                                        open__both:
                                            areBothMenusOpen && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout },
                                    isTutor
                                        ? {
                                              open__mob__menu:
                                                  isMobileHeadMenuOpen &&
                                                  isAuthenticated &&
                                                  !isOnLoginPage
                                          }
                                        : {}
                                ]"
                            >
                                <AppSpinner />
                            </main>
                        </template>
                    </Suspense>
                </template>
            </RouterView>

            <AppRightMenu
                v-if="isAuthenticated && !isOnLoginPage"
                :is-menu-open-right="isMenuOpenRight"
                :is-compact-right-menu-visible="isCompactRightMenuVisible"
                :is-on-lk-page="isOnLkPage"
                :is-tutor="isTutor"
                :is-parent="isParent"
                :is-staff-admin="isStaffAdmin"
                :group-all-student-counts="groupAllStudentCounts"
                :backend-url="backendURL"
                :parent-store="parentStore"
                :notifications-store="notificationsStore"
                :failed-child-avatars="failedChildAvatars"
                :get-avatar-url="getAvatarUrl"
                @navigate="closeMenusBeforeNavigation"
                @select-child="selectChild"
                @child-avatar-error="handleChildAvatarError"
                @logout="handleLogout"
            />
        </div>
        <AppSearchSpotlight :is-open="isSearchOpen" @close="isSearchOpen = false" />
    </div>
</template>
<style scoped src="./AppShellBase-scoped.css"></style>

<style scoped src="./AppShellBase-scoped-2.css"></style>
