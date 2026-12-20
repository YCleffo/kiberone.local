<script setup>
import { useAppShell } from './useAppShell.js'
import AppNavigation from '@/app/app-shell/AppNavigation.vue'
import AppGameMenuLinks from './AppGameMenuLinks.vue'
import { studentMenuLinks } from './studentNavigation.js'

import NotificationsDropdown from '@/features/notifications/components/NotificationsDropdown.vue'

import AppSearchSpotlight from '@/features/search/components/AppSearchSpotlight.vue'
import LegalLinks from '@/features/legal/components/LegalLinks.vue'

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
    selectChild, openLeftMenu, openRightMenu, closeRightMenu, closeMenusBeforeNavigation,
    isAuthenticated, isGuestLayout, isOpenTwo, isOpen, toggleDropdownTwo, toggleDropdown,
    isSearchOpen, toggleSearch, notificationsStore, isNotificationsOpen, notificationsContainer,
    toggleNotifications, markAllAsRead, handleNotificationClick, openNotificationsHistory
} = useAppShell({
    props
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
                            <AppGameMenuLinks v-if="isTutor" mobile @navigate="closeMenusBeforeNavigation" />
                        </div>
                    </div>
                    <AppButton
                        @click="toggleDropdown"
                        class="dropdown__button f w-100 h-60 faic fjcsb"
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
                        @click="toggleDropdownTwo"
                        class="dropdown__button f w-100 h-60 faic fjcsb"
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
                                    color="var(--white)"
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
                            'nav__left__box nav__left__box--notifications relative',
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
                            'nav__left__box relative',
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
                        :class="[
                            'nav__right__box relative pointer pointer',
                            { open: isMenuOpenRight },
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
                        <div class="pointer">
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

            <div
                :class="[
                    'right__menu f fdc fjcsb g24',
                    { open: isMenuOpenRight },
                    { 'on-lk-page': isOnLkPage }
                ]"
                v-if="isAuthenticated && !isOnLoginPage"
            >
                <div class="f fdc g12">
                    <template v-if="isTutor">
                        <AppButton
                            to="/lk"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Личный кабинет
                            <AppIcon name="lk" />
                        </AppButton>
                        <AppButton
                            to="/students"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Ученики — {{ groupAllStudentCounts }}
                            <AppIcon name="students" />
                        </AppButton>
                        <AppButton
                            to="/group"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Группы
                            <AppIcon name="group" />
                        </AppButton>
                        <AppButton
                            to="/module"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Модули
                            <AppIcon name="module" />
                        </AppButton>
                        <AppButton
                            to="/chat"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Чаты
                            <AppIcon name="chat" />
                        </AppButton>
                        <AppButton
                            to="/homework-tutor"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Домашние задания
                            <AppIcon name="homework" />
                        </AppButton>
                        <AppGameMenuLinks @navigate="closeMenusBeforeNavigation" />

                        <AppButton
                            to="/settings"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Настройки
                            <AppIcon name="settings" />
                        </AppButton>
                        <AppButton
                            v-if="isStaffAdmin"
                            to="/administration"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Администрирование
                            <AppIcon name="admin-panel" />
                        </AppButton>
                        <AppButton
                            v-if="isStaffAdmin"
                            to="/administration/parents"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Родители
                            <AppIcon name="group" />
                        </AppButton>
                        <AppButton
                            v-if="isStaffAdmin"
                            :href="backendURL"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Админ панель
                            <AppIcon name="admin-panel" />
                        </AppButton>
                    </template>
                    <template v-else>
                        <AppButton
                            :to="isParent ? '/parent-home' : '/lk-student'"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Личный кабинет
                            <AppIcon name="lk" />
                        </AppButton>
                        <AppButton
                            v-if="isParent"
                            to="/progress"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Успеваемость
                            <AppIcon name="module" />
                        </AppButton>
                        <AppButton
                            v-if="isParent"
                            to="/notifications"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Уведомления
                            <AppIcon name="notification" />
                        </AppButton>
                        <template v-if="!isParent">
                            <AppButton
                                v-for="item in studentMenuLinks"
                                :key="item.to"
                                :to="item.to"
                                variant="outline"
                                @click="closeMenusBeforeNavigation"
                                class="w-100 h-55 f faic fjcsb g12"
                            >
                                <span>
                                    {{ item.text }}
                                    <template v-if="item.to === '/notifications' && notificationsStore.unreadCount">
                                        — {{ notificationsStore.unreadCount }}
                                    </template>
                                </span>
                                <AppIcon :name="item.icon" />
                            </AppButton>
                        </template>

                        <div
                            v-if="isParent && parentStore.children.length > 0"
                            class="f fdc g6 child-selector-right mt-3"
                        >
                            <span class="child-selector-title">Выбор ребенка:</span>
                            <AppButton
                                v-for="child in parentStore.children"
                                :key="child.id"
                                variant="outline"
                                @click="selectChild(child)"
                                class="w-100 h-50 f faic fjcsb g12 child-selector-btn"
                                :class="{
                                    'child-selector-btn--active':
                                        parentStore.selectedChild?.id === child.id
                                }"
                            >
                                <div class="f faic g6">
                                    <template
                                        v-if="child.avatar && !failedChildAvatars.has(child.id)"
                                    >
                                        <img
                                            :src="getAvatarUrl(child.avatar)"
                                            @error="handleChildAvatarError(child.id)"
                                            class="avatar-mini"
                                        />
                                    </template>
                                    <template v-else>
                                        <AppIcon
                                            name="lk"
                                            class="avatar-mini"
                                            size="100%"
                                            color="var(--white)"
                                            stroke-width="1.5"
                                        />
                                    </template>
                                    <span>{{ child.first_name }}</span>
                                </div>
                                <span
                                    v-if="parentStore.selectedChild?.id === child.id"
                                    class="check-dot"
                                />
                            </AppButton>
                        </div>
                    </template>
                </div>

                <div class="f fdc g12 w-100">
                    <LegalLinks @click="closeMenusBeforeNavigation" />
                    <AppButton
                        variant="primary"
                        @click="handleLogout"
                        class="w-100 f h-55 g12 faic fjcsb log__out log__out__area"
                    >
                        Выход

                        <AppIcon name="logout" />
                    </AppButton>
                </div>
            </div>
        </div>
        <AppSearchSpotlight :is-open="isSearchOpen" @close="isSearchOpen = false" />
    </div>
</template>
<style scoped src="./AppShellBase-scoped.css"></style>

<style scoped src="./AppShellBase-scoped-2.css"></style>
