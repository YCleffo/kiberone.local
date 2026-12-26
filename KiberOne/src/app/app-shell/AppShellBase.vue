<script setup>
import { computed } from 'vue'
import { useAppShell } from './useAppShell.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import AppNavigation from '@/app/app-shell/AppNavigation.vue'
import AppQuickActions from './AppQuickActions.vue'
import { useRoute } from 'vue-router'
import NotificationsDropdown from '@/features/notifications/components/NotificationsDropdown.vue'

import AppSearchSpotlight from '@/features/search/components/AppSearchSpotlight.vue'
import AppRightMenu from './AppRightMenu.vue'
import AppMenuToggle from './AppMenuToggle.vue'

const props = defineProps({
    role: {
        type: String,
        default: 'tutor'
    }
})

const {
    parentStore, groupAllStudentCounts, isParent, isTutor, isFullscreen, isMenuOpenRight,
    isMenuOpenLeft, isMobileHeadMenuOpen, isOnLoginPage, hasSettings,
    avatars, userName, isStaffAdmin, backendURL, absentCount, usesShellHeader,
    getAvatarUrl, hasUserAvatarError, failedChildAvatars, handleChildAvatarError, handleLogout,
    selectChild, openLeftMenu, openRightMenu, closeRightMenu, toggleMobileHeadMenu,
    closeMenusBeforeNavigation,
    isAuthenticated, isGuestLayout,
    isSearchOpen, toggleSearch, notificationsStore, isNotificationsOpen, notificationsContainer,
    toggleNotifications, markAllAsRead, handleNotificationClick, openNotificationsHistory
} = useAppShell({
    props
})

const route = useRoute()
const preferences = useUiPreferencesStore()
const { width } = useWindowSize()
const isMobile = computed(() => width.value <= 768)
const usesCompactRightMenu = computed(() =>
    preferences.isCompactRightMenuEnabled &&
    !isMobile.value &&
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
    <AppMenuToggle
        v-if="isMobile && isAuthenticated && !isOnLoginPage && !isFullscreen"
        mobile
        :open="isMobileHeadMenuOpen"
        :label="isMobileHeadMenuOpen ? 'Закрыть меню' : 'Открыть меню'"
        @click="toggleMobileHeadMenu"
    />

    <div
        :class="[
            'f fdc app',
            { open__left: isMenuOpenLeft && isAuthenticated && !isOnLoginPage },
            { login__page: isOnLoginPage },
            { guest__page: isGuestLayout }
        ]"
    >
        <header
            id="header__app"
            v-if="isAuthenticated && !isOnLoginPage"
            :class="{ d__none__important: isFullscreen }"
        >
            <nav class="nav f fjcsb u__s">
                <template v-if="isTutor">
                    <div
                        :class="[
                            'nav__left__box nav__left__box--notifications relative f faic g12 fjcsb',
                            { open__left: isMenuOpenLeft }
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

                <AppNavigation :role="role" />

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
                    <AppMenuToggle
                        :open="isMenuOpenRight"
                        :label="`${userName}: ${rightMenuAction}`"
                        @click="openRightMenu"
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
                    </AppMenuToggle>
                </div>
            </nav>
        </header>

        <div
            :class="[
                'app__container__menu f g24 h-100',
                { open__left: isMenuOpenLeft && isAuthenticated && !isOnLoginPage },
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
                                :inert="isMobileHeadMenuOpen"
                                @click="isMenuOpenRight && closeRightMenu()"
                                :class="[
                                    'main app-page-shell f fdc g24',
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout }
                                ]"
                            >
                                <component :is="Component" class="app-page-content" />
                            </main>
                            <component
                                v-else
                                :is="Component"
                                :inert="isMobileHeadMenuOpen"
                                @click="isMenuOpenRight && closeRightMenu()"
                                :class="[
                                    'main',
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout }
                                ]"
                            />
                        </template>
                        <template #fallback>
                            <main
                                :class="[
                                    'main skeleton-main f faic fjcc',
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout }
                                ]"
                            >
                                <AppSpinner />
                            </main>
                        </template>
                    </Suspense>
                </template>
            </RouterView>

            <AppQuickActions
                v-if="isAuthenticated && !isOnLoginPage && !route.path.startsWith('/chat')"
                in-shell
                :staff="isTutor"
            />
            <AppRightMenu
                v-if="isAuthenticated && !isOnLoginPage && !isFullscreen"
                :mobile="isMobile"
                :is-menu-open-right="isMobile ? isMobileHeadMenuOpen : isMenuOpenRight"
                :user-name="userName"
                :absent-count="absentCount"
                :is-compact-right-menu-visible="isCompactRightMenuVisible"
                :role="role"
                :is-staff-admin="isStaffAdmin"
                :group-all-student-counts="groupAllStudentCounts"
                :backend-url="backendURL"
                :parent-store="parentStore"
                :notifications-store="notificationsStore"
                :failed-child-avatars="failedChildAvatars"
                :get-avatar-url="getAvatarUrl"
                @close="toggleMobileHeadMenu"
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
